<?php

declare(strict_types=1);

namespace App\Services\Ventas\FacturacionLocal;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Caja_Movimiento_Estado;
use App\Models\Caja\Cuentacaja;
use App\Models\Ventas\LocalVenta;
use App\Models\Ventas\RemitoInterno;
use App\Models\Ventas\RemitoInternoMedio;
use App\Repositories\Caja\Caja_Movimiento_CuentacajaRepositoryInterface;
use App\Repositories\Caja\Caja_Movimiento_EstadoRepositoryInterface;
use App\Repositories\Caja\Caja_MovimientoRepositoryInterface;
use App\Support\Caja\CotizacionTesoreriaConsultaSupport;
use App\Support\Caja\IngresoEgresoCajaMontoSignoSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoNumeracionSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Cobro de REX: caja_movimiento real sin venta, cobranza ni asiento contable.
 */
final class RemitoInternoCobroService
{
    private const MONEDA_PESOS_ID = 1;

    public function __construct(
        private readonly Caja_MovimientoRepositoryInterface $cajaMovimientoRepository,
        private readonly Caja_Movimiento_CuentacajaRepositoryInterface $cajaMovimientoCuentacajaRepository,
        private readonly Caja_Movimiento_EstadoRepositoryInterface $cajaMovimientoEstadoRepository,
    ) {
    }

    /**
     * @param  list<array<string, mixed>>  $medios
     */
    public function sincronizarMedios(RemitoInterno $remito, array $medios): void
    {
        $esRex = RemitoInternoTiposSupport::normalizar((string) $remito->tipo) === RemitoInternoTiposSupport::REX;
        if (! $esRex) {
            EloquentAuditDeleteSupport::each(
                RemitoInternoMedio::query()->where('remito_interno_id', $remito->id)
            );

            return;
        }

        $idsConservar = [];
        $orden = 0;
        foreach ($medios as $raw) {
            $cuentacajaId = (int) ($raw['cuentacaja_id'] ?? 0);
            $monto = round((float) ($raw['monto'] ?? 0), 2);
            if ($cuentacajaId <= 0 || $monto <= 0) {
                continue;
            }
            $orden++;
            $monedaId = (int) ($raw['moneda_id'] ?? self::MONEDA_PESOS_ID) ?: self::MONEDA_PESOS_ID;
            $cotizacion = (float) ($raw['cotizacion'] ?? 0);
            if ($cotizacion <= 0) {
                $cotizacion = $this->cotizacion(
                    $remito->fecha?->format('Y-m-d'),
                    $monedaId,
                    (int) ($remito->empresa_id ?: 0)
                );
            }
            $payload = [
                'orden' => $orden,
                'cuentacaja_id' => $cuentacajaId,
                'moneda_id' => $monedaId,
                'monto' => $monto,
                'cotizacion' => $cotizacion,
                'observacion' => trim((string) ($raw['observacion'] ?? '')) ?: null,
            ];

            $medioId = (int) ($raw['id'] ?? 0);
            if ($medioId > 0) {
                $medio = RemitoInternoMedio::query()
                    ->where('remito_interno_id', $remito->id)
                    ->whereKey($medioId)
                    ->first();
                if ($medio) {
                    $medio->update($payload);
                    $idsConservar[] = (int) $medio->id;
                    continue;
                }
            }

            $nuevo = $remito->medios()->create($payload);
            $idsConservar[] = (int) $nuevo->id;
        }

        $borrar = RemitoInternoMedio::query()->where('remito_interno_id', $remito->id);
        if ($idsConservar !== []) {
            $borrar->whereNotIn('id', $idsConservar);
        }
        EloquentAuditDeleteSupport::each($borrar);
    }

    /**
     * Valida que los medios del REX cierren con el total y genera el movimiento de caja.
     *
     * @return int caja_movimiento_id
     */
    public function materializarAlConfirmar(RemitoInterno $remito): int
    {
        if (RemitoInternoTiposSupport::normalizar((string) $remito->tipo) !== RemitoInternoTiposSupport::REX) {
            return 0;
        }

        if ((int) ($remito->caja_movimiento_id ?: 0) > 0) {
            return (int) $remito->caja_movimiento_id;
        }

        $remito->loadMissing(['medios', 'localVenta.puntoventa', 'localVenta.puntoventas']);
        $total = round((float) ($remito->total ?? 0), 2);
        if ($total < -0.009) {
            throw new InvalidArgumentException(
                'El REX no puede tener total negativo (devoluciones mayores a ventas). Ajustá las líneas.'
            );
        }
        // Cambio equivalente (neto ≈ 0): stock sí, cobro no.
        if ($total <= 0.009) {
            return 0;
        }

        $medios = $remito->medios;
        if ($medios->isEmpty()) {
            throw new InvalidArgumentException('Indique al menos un medio de pago para el REX.');
        }

        $suma = 0.0;
        foreach ($medios as $medio) {
            $empresaId = (int) ($remito->empresa_id ?: 0);
            if (! Cuentacaja::existeParaEmpresa((int) $medio->cuentacaja_id, $empresaId)) {
                throw new InvalidArgumentException(
                    'La cuenta de caja id '.$medio->cuentacaja_id.' no pertenece a la empresa del remito.'
                );
            }
            $cot = (float) ($medio->cotizacion ?: 1);
            $suma += (float) $medio->monto * ($cot > 0 ? $cot : 1);
        }
        $suma = round($suma, 2);
        if (abs($suma - $total) > 0.05) {
            throw new InvalidArgumentException(
                'La suma de medios ($'.number_format($suma, 2, ',', '.').') no coincide con el total del REX ($'
                .number_format($total, 2, ',', '.').').'
            );
        }

        $tipoCajaId = $this->tipoCajaRexId($remito->localVenta);
        $empresaId = (int) ($remito->empresa_id ?: ($remito->localVenta->empresa_id ?? 0));
        if ($empresaId <= 0) {
            throw new InvalidArgumentException('El remito no tiene empresa para registrar el cobro.');
        }

        $sucursal = RemitoInternoNumeracionSupport::sucursalDesdeLocal($remito->localVenta);
        $codigo = RemitoInternoNumeracionSupport::codigoComprobante(
            RemitoInternoTiposSupport::REX,
            $sucursal,
            (int) $remito->numero
        );
        $fecha = $remito->fecha?->format('Y-m-d') ?: now()->toDateString();

        $data = [
            'empresa_id' => $empresaId,
            'tipotransaccion_caja_id' => $tipoCajaId,
            'fecha' => $fecha,
            'caja_id' => null,
            'proveedor_id' => null,
            'cliente_id' => null,
            'conceptogasto_id' => null,
            'cobranza_id' => null,
            'venta_id' => null,
            'detalle' => 'Cobro REX '.$codigo.($remito->destinatario ? ' → '.$remito->destinatario : ''),
            'usuario_id' => Auth::id(),
            'cuentacaja_ids' => [],
            'moneda_ids' => [],
            'montos' => [],
            'cotizaciones' => [],
            'observaciones' => [],
        ];

        foreach ($medios as $medio) {
            $data['cuentacaja_ids'][] = (int) $medio->cuentacaja_id;
            $data['moneda_ids'][] = (int) ($medio->moneda_id ?: self::MONEDA_PESOS_ID);
            $data['montos'][] = (float) $medio->monto;
            $data['cotizaciones'][] = (float) ($medio->cotizacion ?: 1);
            $obs = trim((string) ($medio->observacion ?? ''));
            $data['observaciones'][] = $obs !== '' ? $obs : 'REX '.$codigo;
        }

        $movimiento = $this->cajaMovimientoRepository->create($data);
        if (! $movimiento || $movimiento === 'Error') {
            throw new InvalidArgumentException('No se pudo generar el movimiento de caja del REX.');
        }

        $this->cajaMovimientoCuentacajaRepository->create($data, (int) $movimiento->id);

        $estadoData = [
            'fechas' => [Carbon::now()],
            'estados' => [Caja_Movimiento_Estado::$enumEstado[0]['valor'] ?? 'A'],
            'observacionestados' => ['Alta cobro REX '.$codigo],
        ];
        $this->cajaMovimientoEstadoRepository->create($estadoData, (int) $movimiento->id);

        return (int) $movimiento->id;
    }

    /**
     * Compensa el caja_movimiento del REX al anular (sin asiento ni Anita).
     */
    public function revertirAlAnular(RemitoInterno $remito): void
    {
        $movId = (int) ($remito->caja_movimiento_id ?: 0);
        if ($movId <= 0) {
            return;
        }

        $movimiento = Caja_Movimiento::query()
            ->with('caja_movimiento_cuentacajas')
            ->find($movId);
        if (! $movimiento) {
            return;
        }
        if ((int) ($movimiento->caja_movimiento_revertido_por_id ?? 0) > 0) {
            return;
        }

        $fechaOp = now()->toDateString();
        $leyenda = 'ANULA REX '.$movimiento->numerotransaccion;

        $payload = [
            'empresa_id' => (int) $movimiento->empresa_id,
            'tipotransaccion_caja_id' => (int) $movimiento->tipotransaccion_caja_id,
            'fecha' => $fechaOp,
            'caja_id' => $movimiento->caja_id,
            'detalle' => $leyenda.': '.trim((string) ($movimiento->detalle ?? '')),
            'usuario_id' => Auth::id(),
            'caja_movimiento_origen_id' => (int) $movimiento->id,
            'cobranza_id' => null,
            'venta_id' => null,
        ];

        $reverso = $this->cajaMovimientoRepository->create($payload);
        if (! $reverso || $reverso === 'Error') {
            throw new InvalidArgumentException('No se pudo revertir el cobro del REX.');
        }

        $lineasCaja = [
            'tipotransaccion_caja_id' => (int) $movimiento->tipotransaccion_caja_id,
            'fecha' => $fechaOp,
            'observaciones' => [],
            'cuentacaja_ids' => [],
            'montos' => [],
            'moneda_ids' => [],
            'cotizaciones' => [],
            'montos_firmados' => true,
        ];
        foreach ($movimiento->caja_movimiento_cuentacajas as $linea) {
            $lineasCaja['cuentacaja_ids'][] = (int) $linea->cuentacaja_id;
            $lineasCaja['montos'][] = IngresoEgresoCajaMontoSignoSupport::montoAnulacion((float) $linea->monto);
            $lineasCaja['moneda_ids'][] = (int) ($linea->moneda_id ?: self::MONEDA_PESOS_ID);
            $lineasCaja['cotizaciones'][] = (float) ($linea->cotizacion ?: 1);
            $lineasCaja['observaciones'][] = $leyenda;
        }
        if ($lineasCaja['cuentacaja_ids'] !== []) {
            $this->cajaMovimientoCuentacajaRepository->create($lineasCaja, (int) $reverso->id);
        }

        $this->cajaMovimientoEstadoRepository->create([
            'fechas' => [$fechaOp],
            'estados' => [Caja_Movimiento_Estado::$enumEstado[0]['valor'] ?? 'A'],
            'observacionestados' => [$leyenda],
        ], (int) $reverso->id);

        $movimiento->caja_movimiento_revertido_por_id = (int) $reverso->id;
        $movimiento->save();

        $this->cajaMovimientoEstadoRepository->create([
            'fechas' => [$fechaOp],
            'estados' => ['R'],
            'observacionestados' => [$leyenda.' (compensatorio '.$reverso->id.')'],
        ], (int) $movimiento->id);
    }

    private function tipoCajaRexId(?LocalVenta $local): int
    {
        $configured = (int) config('facturacion_local.tipotransaccion_caja_rex_id', 0);
        if ($configured > 0) {
            return $configured;
        }
        $fallback = (int) ($local?->tipoCajaId() ?: config('facturacion_local.tipotransaccion_caja_id', 0));
        if ($fallback <= 0) {
            throw new InvalidArgumentException(
                'Configure FACTURACION_LOCAL_TIPO_CAJA_REX_ID (tipo de caja para cobro REX).'
            );
        }

        return $fallback;
    }

    private function cotizacion(?string $fechaYmd, int $monedaId, int $empresaId): float
    {
        if ($monedaId <= 1) {
            return 1.0;
        }
        $ymd = $fechaYmd && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaYmd) === 1
            ? $fechaYmd
            : date('Y-m-d');

        return (float) (CotizacionTesoreriaConsultaSupport::ventaPorMonedaId($ymd, $monedaId, $empresaId) ?: 1.0);
    }
}
