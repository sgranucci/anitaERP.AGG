<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Conceptogasto;
use App\Models\Contable\Cuentacontable;
use App\Models\Caja\Tipotransaccion_Caja;
use App\Support\Caja\IngresoEgresoCotizacionMonedaSupport;
use App\Support\Contable\AsientoBalanceSupport;
use App\Support\Contable\CuentaCentrocostoAsignadosSupport;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

/**
 * Alta de cheques propios por conceptos varios desde el programa de cheques.
 *
 * No inserta un cheque suelto: arma una operación de Ingresos/Egresos (tipo EGR) con el cheque
 * emitido y el asiento del concepto de gasto, y la graba con el mismo servicio que usa I/E
 * (movimiento de caja, asiento, cheque vinculado y tesmov/cpromae de Anita).
 */
class ChequeEmitidoIngresoEgresoService
{
    public const ABREVIATURA_EGRESO = 'EGR';

    public function __construct(private IngresoEgresoService $ingresoEgresoService)
    {
    }

    public function tipoEgreso(): Tipotransaccion_Caja
    {
        $tipo = Tipotransaccion_Caja::query()
            ->where('abreviatura', self::ABREVIATURA_EGRESO)
            ->first();

        if (! $tipo) {
            throw new RuntimeException(
                'No existe el tipo de transacción de caja «'.self::ABREVIATURA_EGRESO.'». Cárguelo en la configuración de caja.'
            );
        }

        return $tipo;
    }

    /**
     * Borrador del asiento: cheque al Haber (y la cuenta del concepto al Debe si el concepto la tiene para la empresa). Lo completa el usuario.
     *
     * @param  array<string, mixed>  $in
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException
     */
    public function generarAsiento(array $in, bool $exigirNumero = false): array
    {
        $cheques = $this->filasCheque($in, $exigirNumero);
        $empresaId = (int) ($in['empresa_id'] ?? 0);
        $conceptoId = (int) ($in['conceptogasto_id'] ?? 0);

        if ($empresaId <= 0) {
            throw new InvalidArgumentException('Debe ingresar empresa.');
        }

        // El concepto es opcional: si trae cuenta para la empresa se propone al Debe; si no, el usuario completa el asiento.
        $cuentaConcepto = $conceptoId > 0 ? $this->cuentaDelConcepto($conceptoId, $empresaId) : null;

        $respuesta = $this->ingresoEgresoService->generaAsientoContable([
            'tipotransaccion_caja_id' => (string) $this->tipoEgreso()->id,
            'detalle' => (string) ($in['detalle'] ?? ''),
            'conceptogasto_id' => '0',
            'empresa_id' => (string) $empresaId,
            'fecha' => (string) ($in['fecha'] ?? ''),
            'datoscaja' => '[]',
            'datoscontables' => '[]',
            'datoscheques_emitidos' => json_encode($cheques),
            'datoscheques_recibidos' => '[]',
            'datoscheques_reemplazo' => '[]',
        ]);

        if (($respuesta['mensaje'] ?? '') !== 'ok' || empty($respuesta['asiento'])) {
            $detalle = $respuesta['errores'] ?? $respuesta['mensaje'] ?? '';
            throw new InvalidArgumentException(
                is_string($detalle) && $detalle !== '' && $detalle !== 'ok'
                    ? $detalle
                    : 'No se pudo armar el asiento con el cheque.'
            );
        }

        $asiento = (array) $respuesta['asiento'];
        if ($cuentaConcepto !== null) {
            $asiento = $this->agregarLineaConcepto($asiento, $cuentaConcepto);
        }

        // Borrador: puede quedar sin balancear (solo el cheque al Haber); lo completa el usuario y se valida al guardar.
        return $this->aplicarCentroCosto($asiento, (int) ($in['centrocosto_id'] ?? 0));
    }

    /**
     * Graba la operación I/E (EGR) con el cheque emitido.
     *
     * @return array<string, mixed> respuesta de IngresoEgresoService más datos del movimiento
     *
     * @throws InvalidArgumentException
     */
    public function grabar(Request $request): array
    {
        $in = $request->all();
        // Valida los cheques (cuenta, número y monto) aunque el asiento venga de la grilla.
        $this->filasCheque($in, true);

        // Si la pantalla mandó el asiento (editado a mano) se graba tal cual; si no, se arma acá.
        $asiento = $this->lineasDesdeGrilla($in);
        if ($asiento === []) {
            $asiento = $this->generarAsiento($in, true);
        }
        $this->assertAsientoBalanceado($asiento);
        $tipo = $this->tipoEgreso();

        $detalle = trim((string) ($in['detalle'] ?? ''));
        if ($detalle === '') {
            $detalle = trim((string) ($in['nombreconceptogasto'] ?? '')) ?: 'Cheque por conceptos varios';
        }

        $request->merge(array_merge($this->camposAsiento($asiento), [
            'tipotransaccion_caja_id' => $tipo->id,
            'tipo_abreviatura' => $tipo->abreviatura,
            'detalle' => $detalle,
            'origen' => 'cheque',
        ]));

        IngresoEgresoCotizacionMonedaSupport::assertCotizacionEnMonedaExtranjera($request->all());

        $resultado = $this->ingresoEgresoService->guardaIngresoEgreso($request);
        $resultado = is_array($resultado) ? $resultado : [];

        $movimientoId = (int) ($resultado['caja_movimiento_id'] ?? 0);
        if ($movimientoId > 0) {
            $movimiento = Caja_Movimiento::query()->find($movimientoId);
            $resultado['numerotransaccion'] = $movimiento->numerotransaccion ?? null;
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $in
     * @return list<array<string, mixed>>
     */
    private function filasCheque(array $in, bool $exigirNumero): array
    {
        $cuentas = array_values((array) ($in['cuentacaja_emitido_ids'] ?? []));
        $numeros = array_values((array) ($in['numerocheque_emitidos'] ?? []));
        $monedas = array_values((array) ($in['moneda_emitido_ids'] ?? []));
        $montos = array_values((array) ($in['montocheque_emitidos'] ?? []));
        $cotizaciones = array_values((array) ($in['cotizacioncheque_emitidos'] ?? []));
        $fechas = array_values((array) ($in['fechapago_emitidos'] ?? []));

        $filas = [];
        foreach ($montos as $i => $montoRaw) {
            $monto = NumeroDecimalLocalSupport::aFloat($montoRaw);
            $cuentaId = (int) ($cuentas[$i] ?? 0);
            $numero = trim((string) ($numeros[$i] ?? ''));
            if ($monto <= 0 && $cuentaId <= 0 && $numero === '') {
                continue;
            }
            $renglon = $i + 1;
            if ($cuentaId <= 0) {
                throw new InvalidArgumentException('Elija la cuenta de caja del cheque (renglón '.$renglon.').');
            }
            if ($monto <= 0) {
                throw new InvalidArgumentException('Ingrese el monto del cheque (renglón '.$renglon.').');
            }
            if ($exigirNumero && $numero === '') {
                throw new InvalidArgumentException('Ingrese el número de cheque (renglón '.$renglon.').');
            }

            $filas[] = (object) [
                'cuentacaja_ids' => $cuentaId,
                'moneda_ids' => (int) ($monedas[$i] ?? 1) ?: 1,
                'montos' => $monto,
                'cotizaciones' => NumeroDecimalLocalSupport::aFloat($cotizaciones[$i] ?? 1, 1.0),
                'fechapagos' => (string) ($fechas[$i] ?? ''),
                'numerocheques' => $numero,
            ];
        }

        if ($filas === []) {
            throw new InvalidArgumentException('Cargue al menos un cheque con cuenta, número y monto.');
        }

        return $filas;
    }

    /**
     * Líneas del asiento tal como las dejó el operador en la grilla de la pantalla.
     *
     * @param  array<string, mixed>  $in
     * @return list<array<string, mixed>>
     */
    private function lineasDesdeGrilla(array $in): array
    {
        $cuentas = array_values((array) ($in['cuentacontable_ids'] ?? []));
        $centros = array_values((array) ($in['centrocostoasiento_ids'] ?? []));
        $monedas = array_values((array) ($in['monedaasiento_ids'] ?? []));
        $debes = array_values((array) ($in['debeasientos'] ?? []));
        $haberes = array_values((array) ($in['haberasientos'] ?? []));
        $cotizaciones = array_values((array) ($in['cotizacionasientos'] ?? []));
        $observaciones = array_values((array) ($in['observacionasientos'] ?? []));
        $manuales = array_values((array) ($in['carga_cuentacontable_manuales'] ?? []));

        $lineas = [];
        foreach ($cuentas as $i => $cuentaId) {
            if ((int) $cuentaId <= 0) {
                continue;
            }
            $debe = NumeroDecimalLocalSupport::aFloat($debes[$i] ?? 0);
            $haber = NumeroDecimalLocalSupport::aFloat($haberes[$i] ?? 0);
            if ($debe <= 0.0001 && $haber <= 0.0001) {
                continue;
            }
            if ($debe > 0.0001 && $haber > 0.0001) {
                throw new InvalidArgumentException('La línea '.($i + 1).' del asiento tiene importe en Debe y en Haber. Deje solo un lado.');
            }
            $lineas[] = [
                'cuentacontable_id' => (int) $cuentaId,
                'centrocosto_id' => (int) ($centros[$i] ?? 0),
                'moneda_id' => (int) ($monedas[$i] ?? 1) ?: 1,
                'debe' => $debe > 0.0001 ? $debe : '',
                'haber' => $haber > 0.0001 ? $haber : '',
                'cotizacion' => NumeroDecimalLocalSupport::aFloat($cotizaciones[$i] ?? 1, 1.0),
                'observacion' => (string) ($observaciones[$i] ?? ''),
                'carga_cuentacontable_manual' => (string) ($manuales[$i] ?? 'S'),
            ];
        }

        return $lineas;
    }

    /**
     * @param  list<array<string, mixed>>  $asiento
     *
     * @throws InvalidArgumentException
     */
    private function assertAsientoBalanceado(array $asiento): void
    {
        $totales = AsientoBalanceSupport::totalesEnMonedaPrimeraLinea(
            array_column($asiento, 'debe'),
            array_column($asiento, 'haber'),
            array_column($asiento, 'moneda_id'),
            array_column($asiento, 'cotizacion')
        );
        if (count($asiento) < 2 || ! $totales['balanceado']) {
            throw new InvalidArgumentException(
                'El asiento no balancea (Debe '.number_format((float) $totales['total_debe'], 2, ',', '.')
                .' / Haber '.number_format((float) $totales['total_haber'], 2, ',', '.').').'
            );
        }
    }

    /**
     * Cuenta contable del concepto para la empresa (la empresa la define la cuenta, no el vínculo).
     * Null si el concepto no tiene cuenta para esa empresa: el usuario la elige en el asiento.
     */
    private function cuentaDelConcepto(int $conceptoId, int $empresaId): ?Cuentacontable
    {
        $concepto = Conceptogasto::query()->with('conceptogasto_cuentacontables.cuentacontables')->find($conceptoId);
        if (! $concepto) {
            throw new InvalidArgumentException('El concepto de gasto '.$conceptoId.' no existe.');
        }

        foreach ($concepto->conceptogasto_cuentacontables as $vinculo) {
            $cuenta = $vinculo->cuentacontables;
            if ($cuenta && (int) $cuenta->empresa_id === $empresaId) {
                return $cuenta;
            }
        }

        return null;
    }

    /**
     * Al Debe de la cuenta del concepto va lo que el cheque deja al Haber.
     *
     * @param  list<array<string, mixed>>  $asiento
     * @return list<array<string, mixed>>
     */
    private function agregarLineaConcepto(array $asiento, Cuentacontable $cuenta): array
    {
        $monedaId = (int) ($asiento[0]['moneda_id'] ?? 1) ?: 1;
        $cotizacion = $asiento[0]['cotizacion'] ?? 1;

        $totalDebe = 0.0;
        $totalHaber = 0.0;
        foreach ($asiento as $linea) {
            $coef = calculaCoeficienteMoneda($monedaId, $linea['moneda_id'], $linea['cotizacion']);
            $totalDebe += NumeroDecimalLocalSupport::aFloat($linea['debe'] ?? 0) * $coef;
            $totalHaber += NumeroDecimalLocalSupport::aFloat($linea['haber'] ?? 0) * $coef;
        }

        $diferencia = round($totalHaber - $totalDebe, 2);
        if ($diferencia <= 0.05) {
            return $asiento;
        }

        $asiento[] = [
            'cuentacontable_id' => $cuenta->id,
            'codigo' => $cuenta->codigo,
            'nombre' => $cuenta->nombre,
            'moneda_id' => $monedaId,
            'cotizacion' => $cotizacion,
            'centrocosto_id' => 0,
            'debe' => $diferencia,
            'haber' => '',
            'observacion' => '',
            'carga_cuentacontable_manual' => 'N',
        ];

        return $asiento;
    }

    /**
     * Centro de costo elegido en las líneas cuya cuenta lo maneja y no lo traen.
     *
     * @param  list<array<string, mixed>>  $asiento
     * @return list<array<string, mixed>>
     */
    private function aplicarCentroCosto(array $asiento, int $centrocostoId): array
    {
        if ($centrocostoId <= 0) {
            return $asiento;
        }

        foreach ($asiento as $i => $linea) {
            if ((int) ($linea['centrocosto_id'] ?? 0) > 0) {
                continue;
            }
            $cuentaId = (int) ($linea['cuentacontable_id'] ?? 0);
            if (CuentaCentrocostoAsignadosSupport::maneja($cuentaId)) {
                $asiento[$i]['centrocosto_id'] = $centrocostoId;
            }
        }

        return $asiento;
    }

    /**
     * @param  list<array<string, mixed>>  $asiento
     * @return array<string, list<mixed>>
     */
    private function camposAsiento(array $asiento): array
    {
        $campos = [
            'cuentacontable_ids' => [],
            'centrocostoasiento_ids' => [],
            'monedaasiento_ids' => [],
            'debeasientos' => [],
            'haberasientos' => [],
            'cotizacionasientos' => [],
            'observacionasientos' => [],
            'cheque_ids' => [],
            'carga_cuentacontable_manuales' => [],
            'comprobante_refs' => [],
        ];

        foreach ($asiento as $linea) {
            $campos['cuentacontable_ids'][] = (int) ($linea['cuentacontable_id'] ?? 0);
            $campos['centrocostoasiento_ids'][] = (int) ($linea['centrocosto_id'] ?? 0);
            $campos['monedaasiento_ids'][] = (int) ($linea['moneda_id'] ?? 1) ?: 1;
            $campos['debeasientos'][] = NumeroDecimalLocalSupport::aFloat($linea['debe'] ?? 0);
            $campos['haberasientos'][] = NumeroDecimalLocalSupport::aFloat($linea['haber'] ?? 0);
            $campos['cotizacionasientos'][] = NumeroDecimalLocalSupport::aFloat($linea['cotizacion'] ?? 1, 1.0);
            $campos['observacionasientos'][] = (string) ($linea['observacion'] ?? '');
            $campos['cheque_ids'][] = (int) ($linea['cheque_id'] ?? 0) > 0 ? (int) $linea['cheque_id'] : null;
            $campos['carga_cuentacontable_manuales'][] = (string) ($linea['carga_cuentacontable_manual'] ?? 'N');
            $campos['comprobante_refs'][] = '';
        }

        return $campos;
    }
}
