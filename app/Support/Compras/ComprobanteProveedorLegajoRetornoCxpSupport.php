<?php

namespace App\Support\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Ordencompra;
use App\Services\Compras\OrdencompraGestionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Simétrico al envío automático a Pagos tras contabilizar la última factura:
 * si se borra o descontabiliza y el legajo quedó en Pagos sin factura lista para pagar,
 * vuelve a Cuentas a pagar.
 */
final class ComprobanteProveedorLegajoRetornoCxpSupport
{
    /**
     * @param  int|null  $comprobanteExcluidoId  CP que se está quitando (delete) o que ya no está CONTABILIZADO (descontabilizar)
     */
    public static function devolverSiCorresponde(
        int $ordencompraId,
        ?int $comprobanteExcluidoId,
        string $motivo,
    ): void {
        if ($ordencompraId <= 0) {
            return;
        }

        try {
            $oc = Ordencompra::query()->find($ordencompraId);
            if (! $oc || ! OrdencompraLegajoGastronomiaSupport::puedeDevolverACuentasAPagar($oc)) {
                return;
            }

            if (! self::debeDevolver($oc, $comprobanteExcluidoId)) {
                return;
            }

            if (! Auth::user()) {
                Log::warning('comprobante_proveedor.retorno_cxp_sin_usuario', [
                    'ordencompra_id' => $ordencompraId,
                    'comprobante_excluido_id' => $comprobanteExcluidoId,
                    'motivo' => $motivo,
                ]);

                return;
            }

            $obs = trim($motivo);
            if ($obs === '') {
                $obs = 'Devolución automática a Cuentas a pagar: el legajo ya no tiene la última factura contabilizada.';
            }

            /** @var OrdencompraGestionService $gestion */
            $gestion = app(OrdencompraGestionService::class);
            $ret = $gestion->devolverACuentasAPagar($ordencompraId, $obs, null);
            if (($ret['mensaje'] ?? '') !== 'ok' && ($ret['mensaje'] ?? '') !== 'success') {
                Log::info('comprobante_proveedor.retorno_cxp_tras_quitar_factura', [
                    'ordencompra_id' => $ordencompraId,
                    'comprobante_excluido_id' => $comprobanteExcluidoId,
                    'resultado' => $ret,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('comprobante_proveedor.retorno_cxp_tras_quitar_factura_fallo', [
                'ordencompra_id' => $ordencompraId,
                'comprobante_excluido_id' => $comprobanteExcluidoId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private static function debeDevolver(Ordencompra $oc, ?int $comprobanteExcluidoId): bool
    {
        if (OrdencompraEnvioCuentasAPagarGateSupport::documentosPendientesCarga($oc) !== []) {
            return true;
        }

        return ! self::tieneOtraFacturaContabilizada($oc, $comprobanteExcluidoId);
    }

    private static function tieneOtraFacturaContabilizada(Ordencompra $oc, ?int $comprobanteExcluidoId): bool
    {
        $query = Comprobante_Proveedor::query()
            ->where('ordencompra_id', (int) $oc->id)
            ->whereRaw('UPPER(TRIM(estado)) = ?', [ComprobanteProveedorEstados::CONTABILIZADO]);

        if ($comprobanteExcluidoId !== null && $comprobanteExcluidoId > 0) {
            $query->where('id', '!=', $comprobanteExcluidoId);
        }

        return $query->exists();
    }
}
