<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\Models\Caja\Compensacion;
use App\Models\Compras\Proveedor;
use App\Models\Contable\Cuentacontable;
use App\Models\Ventas\Cliente;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Support\Caja\CompensacionConfigSupport;
use App\Support\Compras\ProveedorCuentaContableMonedaSupport;
use App\Support\Contable\AsientoReversoSupport;
use App\Support\Contable\PeriodoContableCierreSupport;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Asiento COMP de compensación cliente↔proveedor (PUENTE o DIRECTO).
 */
final class CompensacionAsientoService
{
    public function __construct(
        private readonly AsientoRepositoryInterface $asientoRepository,
        private readonly Asiento_MovimientoRepositoryInterface $asientoMovimientoRepository,
        private readonly TipoasientoRepositoryInterface $tipoasientoRepository,
        private readonly AsientoReversoSupport $asientoReversoSupport,
    ) {
    }

    public function generar(Compensacion $cmp): int
    {
        $payload = $this->armarPayload($cmp);
        $asiento = $this->asientoRepository->create($payload);
        if ($asiento === 'Error' || ! $asiento) {
            throw new RuntimeException('No se pudo grabar el asiento COMP de la compensación.');
        }
        $asientoId = (int) $asiento->id;
        $this->asientoMovimientoRepository->create($payload, $asientoId);

        return $asientoId;
    }

    /**
     * @return array{asiento_id:int, numeroasiento:string}
     */
    public function revertir(Compensacion $cmp, string $fechaYmd): array
    {
        $asientoId = (int) ($cmp->asiento_id ?? 0);
        if ($asientoId <= 0) {
            throw new RuntimeException('La compensación no tiene asiento para revertir.');
        }
        $asiento = $cmp->asiento()->with('asiento_movimientos')->first();
        if ($asiento === null) {
            throw new RuntimeException('No se encontró el asiento original de la compensación.');
        }

        return $this->asientoReversoSupport->generarDesdeAsiento(
            $asiento,
            $fechaYmd,
            null,
            'Revierte '.$cmp->numeroFormateado(),
            false,
            null,
            null,
            PeriodoContableCierreSupport::ALCANCE_COMPENSACION,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function armarPayload(Compensacion $cmp): array
    {
        $cmp->loadMissing(['cliente.cuentascontables', 'proveedor', 'moneda']);
        $empresaId = (int) $cmp->empresa_id;
        $fecha = $cmp->fecha instanceof \DateTimeInterface
            ? $cmp->fecha->format('Y-m-d')
            : (string) $cmp->fecha;
        $importe = round(abs((float) $cmp->importe_compensado), 4);
        if ($importe <= 0) {
            throw new RuntimeException('El importe compensado debe ser mayor a cero.');
        }

        $cfg = CompensacionConfigSupport::configParaEmpresa($empresaId);
        $efectivo = CompensacionConfigSupport::resolverModoAsientoEfectivo(
            $empresaId,
            (string) ($cmp->modo_asiento ?: $cfg->modo_asiento_default)
        );
        $modo = $efectivo['modo'];
        $tipoAbr = strtoupper(trim((string) ($cfg->tipo_asiento_abreviatura ?: CompensacionConfigSupport::TIPO_ASIENTO_DEFAULT)));
        $tipo = $this->tipoasientoRepository->findPorAbreviatura($tipoAbr)
            ?? $this->tipoasientoRepository->findPorAbreviatura(CompensacionConfigSupport::TIPO_ASIENTO_DEFAULT);
        if ($tipo === null) {
            throw new RuntimeException('No existe el tipo de asiento '.$tipoAbr.' (COMP).');
        }

        $cuentaAr = $this->resolverCuentaAr($cmp->cliente, $empresaId);
        $cuentaAp = $this->resolverCuentaAp($cmp->proveedor, (int) $cmp->moneda_id, $empresaId);
        $monedaId = (int) $cmp->moneda_id;
        $cotizacion = (float) ($cmp->cotizacion ?: 1);
        $obs = $cmp->numeroFormateado().' compensación cliente-proveedor';
        if ($efectivo['fallback_directo']) {
            $obs .= ' (DIRECTO: sin cuenta puente)';
        }

        $payload = [
            'empresa_id' => $empresaId,
            'tipoasiento_id' => (int) $tipo->id,
            'fecha' => $fecha,
            'observacion' => $obs,
            'usuario_id' => Auth::id(),
            'alcance_cierre_contable' => PeriodoContableCierreSupport::ALCANCE_COMPENSACION,
            'anita_sistema' => 'T',
            'cuentacontable_ids' => [],
            'moneda_ids' => [],
            'centrocosto_ids' => [],
            'debes' => [],
            'haberes' => [],
            'cotizaciones' => [],
            'observaciones' => [],
        ];

        if ($modo === CompensacionConfigSupport::MODO_DIRECTO) {
            // Reduce AR (haber) y reduce AP (debe). También fallback si puente=null.
            $this->agregarLinea($payload, $cuentaAr, $monedaId, $cotizacion, 0.0, $importe, $obs);
            $this->agregarLinea($payload, $cuentaAp, $monedaId, $cotizacion, $importe, 0.0, $obs);
        } else {
            $cuentaPuente = (int) ($efectivo['cuenta_puente_id'] ?? 0);
            if ($cuentaPuente <= 0) {
                // Defensa: no debería llegar acá (resolverModoAsientoEfectivo ya cayó a DIRECTO).
                $this->agregarLinea($payload, $cuentaAr, $monedaId, $cotizacion, 0.0, $importe, $obs);
                $this->agregarLinea($payload, $cuentaAp, $monedaId, $cotizacion, $importe, 0.0, $obs);
            } else {
                $this->agregarLinea($payload, $cuentaAr, $monedaId, $cotizacion, 0.0, $importe, $obs);
                $this->agregarLinea($payload, $cuentaPuente, $monedaId, $cotizacion, $importe, 0.0, $obs);
                $this->agregarLinea($payload, $cuentaPuente, $monedaId, $cotizacion, 0.0, $importe, $obs);
                $this->agregarLinea($payload, $cuentaAp, $monedaId, $cotizacion, $importe, 0.0, $obs);
            }
        }

        return $payload;
    }

    private function resolverCuentaAr(?Cliente $cliente, int $empresaId): int
    {
        $cuentaId = (int) ($cliente?->cuentacontable_id ?? 0);
        if ($cuentaId <= 0) {
            throw new RuntimeException('El cliente no tiene cuenta contable de deudores.');
        }

        return $this->homologarEmpresa($cuentaId, $empresaId);
    }

    private function resolverCuentaAp(?Proveedor $proveedor, int $monedaId, int $empresaId): int
    {
        $cuentaId = ProveedorCuentaContableMonedaSupport::cuentaProveedorId($proveedor, $monedaId, $empresaId);
        if ($cuentaId <= 0) {
            throw new RuntimeException('El proveedor no tiene cuenta contable de proveedores.');
        }

        return $this->homologarEmpresa($cuentaId, $empresaId);
    }

    private function homologarEmpresa(int $cuentaId, int $empresaId): int
    {
        if ($cuentaId <= 0 || $empresaId <= 0) {
            return $cuentaId;
        }
        $cuenta = Cuentacontable::query()->find($cuentaId, ['id', 'empresa_id', 'codigo']);
        if ($cuenta === null || (int) $cuenta->empresa_id === $empresaId) {
            return $cuentaId;
        }
        $codigo = trim((string) $cuenta->codigo);
        if ($codigo === '') {
            return $cuentaId;
        }
        $idMisma = (int) (Cuentacontable::query()
            ->where('codigo', $codigo)
            ->where('empresa_id', $empresaId)
            ->value('id') ?? 0);

        return $idMisma > 0 ? $idMisma : $cuentaId;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function agregarLinea(
        array &$payload,
        int $cuentaId,
        int $monedaId,
        float $cotizacion,
        float $debe,
        float $haber,
        string $obs,
    ): void {
        $payload['cuentacontable_ids'][] = $cuentaId;
        $payload['moneda_ids'][] = $monedaId;
        $payload['centrocosto_ids'][] = null;
        $payload['debes'][] = round($debe, 4);
        $payload['haberes'][] = round($haber, 4);
        $payload['cotizaciones'][] = $cotizacion > 0 ? $cotizacion : 1;
        $payload['observaciones'][] = $obs;
    }
}
