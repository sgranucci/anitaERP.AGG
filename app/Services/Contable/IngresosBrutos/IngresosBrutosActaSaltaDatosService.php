<?php

declare(strict_types=1);

namespace App\Services\Contable\IngresosBrutos;

use App\Models\Configuracion\Provincia;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoActaSaltaSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoSircarSupport;
use Illuminate\Support\Facades\DB;

/**
 * Renglones de facturas con destino Salta para el archivo de pago a cuenta.
 *
 * Anita (procesa_actasalta) recorre stkmov de ventas con ven_zonamult = 22,
 * precio > 0 y descripción distinta de «Flete». Acá la zona queda en
 * venta.provincia_id (snapshot del comprobante, jurisdicción 917).
 */
final class IngresosBrutosActaSaltaDatosService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function generar(int $empresaId, string $fechaDesde, string $fechaHasta): array
    {
        if ($empresaId <= 0 || $fechaDesde === '' || $fechaHasta === '') {
            return [];
        }

        $provinciaIds = Provincia::query()
            ->where(function ($q): void {
                $q->where('jurisdiccion', (string) IngresosBrutosFormatoSircarSupport::JURISDICCION_SALTA)
                    ->orWhere('codigo', (string) IngresosBrutosFormatoSircarSupport::JURISDICCION_SALTA);
            })
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->values()
            ->all();
        if ($provinciaIds === []) {
            return [];
        }

        $filas = DB::table('venta as v')
            ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
            ->join('venta_emision as e', 'e.venta_id', '=', 'v.id')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
            ->leftJoin('articulo as a', 'a.id', '=', 'e.articulo_id')
            ->where('pv.empresa_id', $empresaId)
            ->whereBetween('v.fecha', [$fechaDesde, $fechaHasta])
            ->whereIn('v.provincia_id', $provinciaIds)
            ->orderBy('v.fecha')
            ->orderBy('v.codigo')
            ->orderBy('e.numeroitem')
            ->get([
                'v.fecha',
                'v.codigo',
                'e.detalle',
                'e.cantidad',
                'e.precio',
                'e.descuento',
                'a.descripcion as articulo',
                'tt.operacion',
            ]);

        $out = [];
        foreach ($filas as $fila) {
            $crudo = trim((string) (($fila->articulo ?? '') !== '' ? $fila->articulo : $fila->detalle));
            if ($crudo === '' || IngresosBrutosFormatoActaSaltaSupport::excluido($crudo)) {
                continue;
            }
            $precio = IngresosBrutosFormatoActaSaltaSupport::precioUnitario(
                (float) $fila->precio,
                (float) $fila->descuento,
            );
            if ($precio <= 0.0001) {
                continue;
            }
            $cantidad = abs((float) $fila->cantidad);
            if ($cantidad <= 0.0001) {
                continue;
            }
            if (strtoupper(trim((string) $fila->operacion)) === 'C') {
                $cantidad = -$cantidad;
            }

            $out[] = [
                'descripcion' => IngresosBrutosFormatoActaSaltaSupport::descripcion($crudo),
                'cantidad' => $cantidad,
                'unidad' => IngresosBrutosFormatoActaSaltaSupport::UNIDAD,
                'precio' => $precio,
                'importe' => round($cantidad * $precio, 2),
                'base_calculo' => $cantidad,
                'fecha_retencion' => substr((string) $fila->fecha, 0, 10),
                'referencia' => (string) $fila->codigo,
            ];
        }

        return $out;
    }
}
