<?php

namespace App\Services\Contable\LibroIvaDigital;

use App\Services\Contable\LibroIvaDigitalService;
use App\Services\Contable\PercepcionSufrida\PercepcionSufridaProcesoService;
use App\Services\Ventas\GastronomiaControlContableCigarrillosService;
use App\Services\Ventas\GastronomiaVentasArticulosReporteService;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalArchivosSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalBorradorAlertasSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalCacheSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaLiquidacionSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaMovimientosAnuladosSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalCreditoComputableSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalFormatoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalIvaSimpleSupport;
use App\Support\Contable\MayorPlanoCuenta\MayorPlanoCuentaSupport;
use App\Support\Contable\PercepcionSufrida\PercepcionSufridaCorteSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Solapa Borrador del Libro IVA Digital: datos del mes, crédito computable,
 * importes para ARCA, control del resultado y ZIP en el orden de carga.
 */
class LibroIvaDigitalBorradorService
{
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_CONFIRMADO = 'confirmado';

    public const ESTADO_PRESENTADO = 'presentado';

    /** @var list<string> */
    public const CAMPOS_CORREGIBLES = ['pct_prorrateo', 'invitaciones_total', 'reintegro_invitaciones', 'ajustes_sin_comprobante'];

    public function __construct(
        private readonly LibroIvaDigitalService $libroIvaDigitalService,
        private readonly GastronomiaVentasArticulosReporteService $ventasArticulosService,
        private readonly GastronomiaControlContableCigarrillosService $cigarrillosService,
        private readonly PercepcionSufridaProcesoService $percepcionService,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function config(int $empresaId): ?array
    {
        if (! Schema::hasTable('libro_iva_config')) {
            return null;
        }
        $fila = DB::table('libro_iva_config')->where('empresa_id', $empresaId)->first();
        if ($fila === null) {
            return null;
        }

        return [
            'empresa_id' => (int) $fila->empresa_id,
            'activo' => (bool) $fila->activo,
            'codigo_corto' => (string) $fila->codigo_corto,
            'prorrateo_global' => (bool) $fila->prorrateo_global,
            'parametros' => json_decode((string) ($fila->parametros ?? ''), true) ?: [],
        ];
    }

    public function borrador(int $empresaId, int $anio, int $mes): ?object
    {
        if (! Schema::hasTable('libro_iva_borrador_periodo')) {
            return null;
        }

        return DB::table('libro_iva_borrador_periodo')
            ->where('empresa_id', $empresaId)
            ->where('anio', $anio)
            ->where('mes', $mes)
            ->first();
    }

    public function obtenerOCrearBorrador(int $empresaId, int $anio, int $mes): object
    {
        $borrador = $this->borrador($empresaId, $anio, $mes);
        if ($borrador !== null) {
            return $borrador;
        }
        DB::table('libro_iva_borrador_periodo')->insert([
            'empresa_id' => $empresaId,
            'anio' => $anio,
            'mes' => $mes,
            'estado' => self::ESTADO_BORRADOR,
            'correcciones' => json_encode(new \stdClass()),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->borrador($empresaId, $anio, $mes);
    }

    /**
     * Con el período confirmado o presentado devuelve el cálculo guardado, sin recalcular.
     *
     * @param  array<string, mixed>  $opciones  Opciones de la pantalla (fecha de jornada, completar Anita).
     * @return array{calculo: array<string, mixed>, resultado: array<string, mixed>|null, archivos: array<string, string>}
     */
    public function obtener(int $empresaId, int $anio, int $mes, array $opciones): array
    {
        $borrador = $this->borrador($empresaId, $anio, $mes);
        if ($borrador !== null && $borrador->estado !== self::ESTADO_BORRADOR && ! empty($borrador->calculo)) {
            $calculo = json_decode((string) $borrador->calculo, true) ?: [];
            $calculo['estado'] = (string) $borrador->estado;
            $calculo['borrador'] = $this->datosBorrador($borrador);

            return ['calculo' => $calculo, 'resultado' => null, 'archivos' => []];
        }

        return $this->calcular($empresaId, $anio, $mes, $opciones);
    }

    /**
     * @param  array<string, mixed>  $opciones
     * @return array{calculo: array<string, mixed>, resultado: array<string, mixed>, archivos: array<string, string>}
     */
    public function calcular(int $empresaId, int $anio, int $mes, array $opciones): array
    {
        $t0 = microtime(true);
        $tiempos = [];
        $config = $this->config($empresaId);
        if ($config === null || ! $config['activo']) {
            throw new RuntimeException('La solapa Borrador no está activa para esta empresa.');
        }
        $parametros = $config['parametros'];
        $desde = sprintf('%04d-%02d-01', $anio, $mes);
        $hasta = date('Y-m-t', strtotime($desde));

        $opciones['prorrateo_cf_global'] = $config['prorrateo_global'];
        $resultado = $this->libroIvaDigitalService->generar($empresaId, $anio, $mes, $opciones);
        $tiempos['generar'] = round(microtime(true) - $t0, 2);

        $borrador = $this->borrador($empresaId, $anio, $mes);
        $correcciones = $borrador !== null ? (json_decode((string) ($borrador->correcciones ?? ''), true) ?: []) : [];

        $reglas = $this->reglas($empresaId);
        $liquidacion = $this->asientosLiquidacion($empresaId);
        // Los anulados dentro del mes se compensan: no van a percepciones ni a las validaciones de asientos.
        $sinInformar = array_values(array_unique(array_merge(
            $liquidacion,
            LibroIvaMovimientosAnuladosSupport::asientosDelPeriodo($empresaId, $desde, $hasta),
        )));

        $prorrateo = $this->calcularProrrateo($empresaId, $desde, $hasta, $resultado, $parametros, $liquidacion);
        $pct = $this->valorCorregido($correcciones, 'pct_prorrateo', $prorrateo['pct']);

        $registrosCompras = array_values(array_merge(
            $resultado['compras']['registros'] ?? [],
            $resultado['importaciones']['registros'] ?? [],
            $resultado['compras']['registros_importacion_servicios'] ?? [],
        ));
        $ivaPorComprobante = $this->ivaPorComprobante($registrosCompras, $reglas);
        $credito = LibroIvaDigitalCreditoComputableSupport::calcular($registrosCompras, $ivaPorComprobante, $reglas, $pct['valor'], $hasta);

        $invitaciones = $this->calcularInvitaciones(
            $empresaId, $desde, $hasta, $parametros, $liquidacion, $registrosCompras, $ivaPorComprobante, $reglas, $correcciones,
        );
        $reintegro = $this->valorCorregido($correcciones, 'reintegro_invitaciones', $invitaciones['reintegro']);
        $saldoInicialProrrateo = $this->saldoInicialProrrateo(
            $empresaId,
            $desde,
            $parametros['prorrateo']['saldo_inicial_cuentas'] ?? [],
            $pct['valor'],
        );
        $ajustesCalculados = round(
            $this->ajustesSinComprobante($empresaId, $desde, $hasta, $reglas, $pct['valor'], $liquidacion)
            + $saldoInicialProrrateo['ajuste'],
            2,
        );
        $ajustes = $this->valorCorregido($correcciones, 'ajustes_sin_comprobante', $ajustesCalculados);

        $alicuotaOtros = (float) ($parametros['debito_otros_conceptos']['alicuota'] ?? 0.21);
        $debitoOtros = round($reintegro['valor'] + $ajustes['valor'], 2);
        $netoOtros = $alicuotaOtros > 0 ? round($debitoOtros / $alicuotaOtros, 2) : 0.0;

        $percepciones = $this->percepciones($empresaId, $desde, $hasta, $parametros, $sinInformar);

        $debito = $this->ajustarDebitoCigarrillos(
            $resultado['iva_simple']['detalle_debito'] ?? [],
            $parametros['cigarrillos'] ?? [],
            $this->netoCigarrillos($empresaId, $desde, $hasta),
        );
        $debito['detalle'] = $this->ajustarDebitoBienesDeUso(
            $debito['detalle'],
            $parametros['bienes_de_uso_ventas'] ?? [],
            $empresaId,
            $desde,
            $hasta,
            $liquidacion,
        );
        $debitoVentas = round(array_sum(array_map(
            static fn (array $f): float => (float) ($f['iva'] ?? 0),
            $debito['detalle'],
        )), 2);
        $restitucionDebito = round(array_sum(array_map(
            static fn (array $f): float => (float) ($f['iva'] ?? 0),
            $resultado['iva_simple']['detalle_restitucion_debito'] ?? [],
        )), 2);

        $debitoTotal = round($debitoVentas + $debitoOtros + $credito['totales']['restituir'], 2);
        $creditoTotal = round($credito['totales']['computable'] + $restitucionDebito, 2);

        $tV = microtime(true);
        $validacionesAsientos = $this->validacionesAsientos(
            $empresaId, $desde, $hasta, $reglas, $registrosCompras, $ivaPorComprobante, $sinInformar,
            (float) ($parametros['topes']['v02_asiento'] ?? 1),
        );
        $tiempos['validaciones_asientos'] = round(microtime(true) - $tV, 2);
        $tV = microtime(true);
        try {
            $validacionesGrabacion = app(LibroIvaValidacionGrabacionService::class)->periodoCacheado($empresaId, $desde, $hasta);
        } catch (\Throwable $e) {
            Log::warning('libro_iva_digital.validaciones_grabacion_periodo', ['empresa_id' => $empresaId, 'error' => $e->getMessage()]);
            $validacionesGrabacion = [];
        }
        $tiempos['validaciones_grabacion'] = round(microtime(true) - $tV, 2);
        $tiempos['total'] = round(microtime(true) - $t0, 2);
        Log::info('libro_iva_digital.tiempos_recalculo', ['empresa_id' => $empresaId, 'anio' => $anio, 'mes' => $mes] + $tiempos);
        $asientosV08 = array_merge(
            array_column(array_filter($validacionesGrabacion, fn ($i) => $i['codigo'] === 'V08'), 'referencia'),
            DB::table('libro_iva_vinculo as v')->join('asiento as a', 'a.id', '=', 'v.asiento_id')
                ->where('v.empresa_id', $empresaId)->pluck('a.numeroasiento')->map(fn ($n) => 'asiento '.$n)->all(),
        );
        $validacionesAsientos = array_merge(
            array_values(array_filter($validacionesAsientos, fn ($i) => ! ($i['codigo'] === 'V16' && in_array($i['referencia'], $asientosV08, true)))),
            $validacionesGrabacion,
        );

        $archivos = $this->armarArchivos($resultado, $credito, $debito['detalle'], $percepciones['archivo']);
        $importes = $this->importesParaCopiar($credito['totales'], $netoOtros, $debitoOtros);
        $archivos['IMPORTES_PARA_COPIAR.txt'] = $this->textoImportes($importes);

        $alertas = LibroIvaDigitalBorradorAlertasSupport::armar(
            $resultado,
            $registrosCompras,
            $credito['errores'],
            array_merge($debito['alertas'], $validacionesAsientos),
            $percepciones,
            $this->fechasComprobantes($registrosCompras),
            $parametros['topes'] ?? [],
            $this->alertasAprobadas($empresaId, $anio, $mes),
        );

        $calculo = [
            'periodo' => ['anio' => $anio, 'mes' => $mes, 'etiqueta' => sprintf('%04d-%02d', $anio, $mes)],
            'estado' => $borrador->estado ?? self::ESTADO_BORRADOR,
            'borrador' => $borrador !== null ? $this->datosBorrador($borrador) : null,
            'codigo_corto' => $config['codigo_corto'],
            'datos' => [
                'pct_prorrateo' => $pct,
                'invitaciones_total' => $invitaciones['total'],
                'reintegro_invitaciones' => $reintegro,
                'ajustes_sin_comprobante' => $ajustes,
            ],
            'prorrateo' => $prorrateo,
            'saldo_inicial_prorrateo' => $saldoInicialProrrateo,
            'invitaciones' => $invitaciones,
            'credito' => $credito,
            'importes' => $importes,
            'control' => [
                'debito_ventas' => $debitoVentas,
                'debito_otros' => $debitoOtros,
                'restituir' => $credito['totales']['restituir'],
                'debito_total' => $debitoTotal,
                'computable' => $credito['totales']['computable'],
                'restitucion_debito' => $restitucionDebito,
                'credito_total' => $creditoTotal,
                'saldo_tecnico' => round($debitoTotal - $creditoTotal, 2),
                'percepciones' => $percepciones['total'],
            ],
            'alertas' => $alertas,
            'archivos' => $this->resumenArchivos($archivos),
        ];

        return [
            'calculo' => $calculo,
            'resultado' => LibroIvaDigitalCacheSupport::compactar($resultado),
            'archivos' => $archivos,
        ];
    }

    /**
     * @param  array<string, mixed>  $correcciones
     * @return array{valor: float, calculado: float, corregido: bool}
     */
    private function valorCorregido(array $correcciones, string $campo, float $calculado): array
    {
        $corregido = array_key_exists($campo, $correcciones) && $correcciones[$campo] !== null;

        return [
            'valor' => $corregido ? (float) $correcciones[$campo] : $calculado,
            'calculado' => $calculado,
            'corregido' => $corregido,
        ];
    }

    /**
     * @param  array<string, mixed>  $resultado
     * @param  array<string, mixed>  $parametros
     * @param  list<int>  $liquidacion
     * @return array<string, float>
     */
    private function calcularProrrateo(int $empresaId, string $desde, string $hasta, array $resultado, array $parametros, array $liquidacion): array
    {
        $cuentasVentasHaber = $parametros['prorrateo']['ventas_haber'] ?? [];
        if ($cuentasVentasHaber !== []) {
            $ventasGravadas = array_sum($this->haberCuentas($empresaId, $desde, $hasta, $cuentasVentasHaber, $liquidacion))
                + $this->netoCigarrillos($empresaId, $desde, $hasta);
        } else {
            $ventasGravadas = 0.0;
            foreach ($resultado['ventas']['registros'] ?? [] as $registro) {
                if (! empty($registro['iva_simple']['restitucion'])) {
                    continue;
                }
                foreach ($registro['alicuotas'] ?? [] as $alicuota) {
                    $ventasGravadas += (float) ($alicuota['neto_gravado'] ?? $alicuota['neto'] ?? 0);
                }
            }
        }

        $componente = function (string $clave) use ($empresaId, $desde, $hasta, $parametros, $liquidacion): float {
            $cuentas = $parametros['prorrateo'][$clave] ?? [];

            return -array_sum($this->saldosCuentas($empresaId, $desde, $hasta, $cuentas, $liquidacion));
        };
        $sala = $componente('sala');
        $maquinas = $componente('maquinas');
        $shows = $componente('shows');

        $base = $ventasGravadas + $sala + $maquinas + $shows;

        return [
            'ventas_gravadas' => round($ventasGravadas, 2),
            'sala' => round($sala, 2),
            'maquinas' => round($maquinas, 2),
            'shows' => round($shows, 2),
            'pct' => $base > 0 ? $ventasGravadas / $base * 100 : 0.0,
        ];
    }

    /**
     * @param  array<string, mixed>  $parametros
     * @param  list<int>  $liquidacion
     * @param  list<array<string, mixed>>  $registrosCompras
     * @param  array<int, list<array{cuenta: string, monto: float}>>  $ivaPorComprobante
     * @param  list<array<string, mixed>>  $reglas
     * @param  array<string, mixed>  $correcciones
     * @return array<string, mixed>
     */
    private function calcularInvitaciones(
        int $empresaId,
        string $desde,
        string $hasta,
        array $parametros,
        array $liquidacion,
        array $registrosCompras,
        array $ivaPorComprobante,
        array $reglas,
        array $correcciones,
    ): array {
        $p = $parametros['invitaciones'] ?? [];
        $reporte = $this->ventasArticulosService->generar([
            'empresa_id' => $empresaId,
            'fecha_desde' => $desde,
            'fecha_hasta' => $hasta,
        ]);
        $total = $this->valorCorregido(
            $correcciones,
            'invitaciones_total',
            round((float) ($reporte['totales']['venta_interna_precio_vta'] ?? 0), 2),
        );

        $divisor = (float) ($p['divisor_iva'] ?? 1.21);
        $netas = $divisor > 0 ? $total['valor'] / $divisor : 0.0;

        $barCuentas = -array_sum($this->saldosCuentas($empresaId, $desde, $hasta, $p['cuentas_bar'] ?? [], $liquidacion));
        $incluyeCigarrillosEnBar = (bool) ($p['incluye_cigarrillos_en_bar'] ?? true);
        $cigarrillos = $incluyeCigarrillosEnBar ? $this->netoCigarrillos($empresaId, $desde, $hasta) : 0.0;
        $bar = $barCuentas + $cigarrillos;
        $pctInvitaciones = ($netas + $bar) > 0 ? $netas / ($netas + $bar) : 0.0;

        $cuentaGastro = (string) ($p['cuenta_credito_gastronomia'] ?? '');
        $movGastro = $cuentaGastro !== ''
            ? array_sum($this->saldosCuentas($empresaId, $desde, $hasta, [$cuentaGastro], $liquidacion))
            : 0.0;

        $alquileres = 0.0;
        $cuentaAlquileres = LibroIvaDigitalCreditoComputableSupport::normalizarCuenta((string) ($p['cuenta_alquileres'] ?? ''));
        $cuits = $p['cuits_alquiler_gastronomia'] ?? [];
        foreach ($registrosCompras as $registro) {
            $cuit = preg_replace('/\D+/', '', (string) ($registro['cabecera']['numero_identificacion'] ?? '')) ?? '';
            if (! in_array($cuit, $cuits, true)) {
                continue;
            }
            $signo = ! empty($registro['iva_simple']['restitucion']) ? -1 : 1;
            foreach ($ivaPorComprobante[(int) ($registro['comprobante_id'] ?? 0)] ?? [] as $mov) {
                if ($mov['cuenta'] !== $cuentaAlquileres) {
                    continue;
                }
                $regla = LibroIvaDigitalCreditoComputableSupport::resolverRegla($reglas, $cuentaAlquileres, $cuit, $hasta);
                $porcentaje = ($regla['porcentaje'] ?? null) !== null ? (float) $regla['porcentaje'] / 100 : 0.0;
                $alquileres += $signo * abs($mov['monto']) * $porcentaje;
            }
        }
        $creditoGastronomia = $movGastro + $alquileres;

        return [
            'total' => $total,
            'netas' => round($netas, 2),
            'bar_cuentas' => round($barCuentas, 2),
            'cigarrillos' => round($cigarrillos, 2),
            'bar' => round($bar, 2),
            'pct' => $pctInvitaciones * 100,
            'credito_movimientos' => round($movGastro, 2),
            'credito_alquileres' => round($alquileres, 2),
            'credito_gastronomia' => round($creditoGastronomia, 2),
            'reintegro' => round($creditoGastronomia * $pctInvitaciones, 2),
        ];
    }

    /**
     * Saldo del mes por cuenta (debe − haber, en pesos), sin cierre, inflación ni asientos de la liquidación de IVA.
     *
     * @param  list<string>  $cuentas
     * @param  list<int>  $excluirAsientos
     * @return array<string, float>
     */
    public function saldosCuentas(int $empresaId, string $desde, string $hasta, array $cuentas, array $excluirAsientos = []): array
    {
        $codigos = array_values(array_filter(array_map(
            static fn (string $c): string => preg_replace('/\D+/', '', $c) ?? '',
            $cuentas,
        )));
        if ($codigos === []) {
            return [];
        }

        $query = DB::table('asiento_movimiento as am')
            ->join('asiento as a', 'a.id', '=', 'am.asiento_id')
            ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
            ->leftJoin('tipoasiento as ta', 'ta.id', '=', 'a.tipoasiento_id')
            ->where('a.empresa_id', $empresaId)
            ->where('cc.empresa_id', $empresaId)
            ->whereBetween('a.fecha', [$desde, $hasta])
            ->whereIn(DB::raw('REPLACE(cc.codigo, "-", "")'), $codigos);
        if ($excluirAsientos !== []) {
            $query->whereNotIn('a.id', $excluirAsientos);
        }

        $saldos = array_fill_keys(array_map(
            static fn (string $c): string => LibroIvaDigitalCreditoComputableSupport::normalizarCuenta($c),
            $codigos,
        ), 0.0);
        foreach ($query->get(['cc.codigo', 'am.monto', 'am.moneda_id', 'am.cotizacion', 'ta.abreviatura', 'a.observacion']) as $fila) {
            if (! MayorPlanoCuentaSupport::movimientoVisiblePorTipoAsiento(
                (string) ($fila->abreviatura ?? ''),
                'sin_cierre_ni_inflacion',
                (string) ($fila->observacion ?? ''),
            )) {
                continue;
            }
            $saldos[LibroIvaDigitalCreditoComputableSupport::normalizarCuenta((string) $fila->codigo)] += $this->montoPesos($fila);
        }

        return $saldos;
    }

    /**
     * Haber del mes por cuenta (sin restar Debe), excluyendo cierre, inflación y liquidación.
     *
     * @param  list<string>  $cuentas
     * @param  list<int>  $excluirAsientos
     * @return array<string, float>
     */
    private function haberCuentas(int $empresaId, string $desde, string $hasta, array $cuentas, array $excluirAsientos = []): array
    {
        $codigos = array_values(array_filter(array_map(
            static fn (string $c): string => preg_replace('/\D+/', '', $c) ?? '',
            $cuentas,
        )));
        if ($codigos === []) {
            return [];
        }

        $query = DB::table('asiento_movimiento as am')
            ->join('asiento as a', 'a.id', '=', 'am.asiento_id')
            ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
            ->leftJoin('tipoasiento as ta', 'ta.id', '=', 'a.tipoasiento_id')
            ->where('a.empresa_id', $empresaId)
            ->where('cc.empresa_id', $empresaId)
            ->whereBetween('a.fecha', [$desde, $hasta])
            ->where('am.monto', '<', 0)
            ->whereIn(DB::raw('REPLACE(cc.codigo, "-", "")'), $codigos);
        if ($excluirAsientos !== []) {
            $query->whereNotIn('a.id', $excluirAsientos);
        }

        $haber = array_fill_keys(array_map(
            static fn (string $c): string => LibroIvaDigitalCreditoComputableSupport::normalizarCuenta($c),
            $codigos,
        ), 0.0);
        foreach ($query->get(['cc.codigo', 'am.monto', 'am.moneda_id', 'am.cotizacion', 'ta.abreviatura', 'a.observacion']) as $fila) {
            if (! MayorPlanoCuentaSupport::movimientoVisiblePorTipoAsiento(
                (string) ($fila->abreviatura ?? ''),
                'sin_cierre_ni_inflacion',
                (string) ($fila->observacion ?? ''),
            )) {
                continue;
            }
            $haber[LibroIvaDigitalCreditoComputableSupport::normalizarCuenta((string) $fila->codigo)] += -$this->montoPesos($fila);
        }

        return $haber;
    }

    /**
     * Saldo anterior al mes de las cuentas prorrateables (114010-002 y 114010-003),
     * excluyendo cierre, apertura e inflación, pero incluyendo liquidaciones de meses anteriores.
     *
     * @param  list<string>  $cuentas
     * @return array{saldo: float, por_cuenta: array<string, float>, ajuste: float}
     */
    private function saldoInicialProrrateo(int $empresaId, string $desde, array $cuentas, float $pctProrrateo): array
    {
        $codigos = array_values(array_filter(array_map(
            static fn (string $c): string => preg_replace('/\D+/', '', $c) ?? '',
            $cuentas,
        )));
        if ($codigos === []) {
            return ['saldo' => 0.0, 'por_cuenta' => [], 'ajuste' => 0.0];
        }

        $porCuenta = array_fill_keys(array_map(
            static fn (string $c): string => LibroIvaDigitalCreditoComputableSupport::normalizarCuenta($c),
            $codigos,
        ), 0.0);

        $periodoDesdeInt = (int) substr(str_replace('-', '', $desde), 0, 6);
        $inicioEjercicioInt = \App\Support\Contable\SumasSaldosListadoFiltros::periodoInicioEjercicio($periodoDesdeInt);
        $inicioEjercicio = sprintf('%04d-%02d-01', intdiv($inicioEjercicioInt, 100), $inicioEjercicioInt % 100);

        $filas = DB::table('asiento_movimiento as am')
            ->join('asiento as a', 'a.id', '=', 'am.asiento_id')
            ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
            ->leftJoin('tipoasiento as ta', 'ta.id', '=', 'a.tipoasiento_id')
            ->where('a.empresa_id', $empresaId)
            ->where('cc.empresa_id', $empresaId)
            ->where('a.fecha', '>=', $inicioEjercicio)
            ->where('a.fecha', '<', $desde)
            ->whereIn(DB::raw('REPLACE(cc.codigo, "-", "")'), $codigos)
            ->get(['cc.codigo', 'am.monto', 'am.moneda_id', 'am.cotizacion', 'ta.abreviatura', 'a.observacion']);

        foreach ($filas as $fila) {
            $abrev = strtoupper(trim((string) ($fila->abreviatura ?? '')));
            $obs = (string) ($fila->observacion ?? '');
            if ($abrev === 'APER' || stripos($obs, 'apertura') !== false) {
                continue;
            }
            if (! MayorPlanoCuentaSupport::movimientoVisiblePorTipoAsiento($abrev, 'sin_cierre_ni_inflacion', $obs)) {
                continue;
            }
            $porCuenta[LibroIvaDigitalCreditoComputableSupport::normalizarCuenta((string) $fila->codigo)] += $this->montoPesos($fila);
        }

        $saldo = round(array_sum($porCuenta), 2);
        $ajuste = round(-$saldo * ($pctProrrateo / 100), 2);

        return [
            'saldo' => $saldo,
            'por_cuenta' => array_map(static fn (float $v): float => round($v, 2), $porCuenta),
            'ajuste' => $ajuste,
        ];
    }

    private function montoPesos(object $fila): float
    {
        $monto = (float) ($fila->monto ?? 0);
        $cotizacion = (float) ($fila->cotizacion ?? 0);
        if ((int) ($fila->moneda_id ?? 1) > 1 && $cotizacion > 1.0001) {
            $monto *= $cotizacion;
        }

        return $monto;
    }

    /**
     * IVA del asiento original de cada comprobante, en las cuentas que tienen regla.
     *
     * @param  list<array<string, mixed>>  $registros
     * @param  list<array<string, mixed>>  $reglas
     * @return array<int, list<array{cuenta: string, monto: float}>>
     */
    private function ivaPorComprobante(array $registros, array $reglas): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn (array $r): int => (int) ($r['comprobante_id'] ?? 0),
            $registros,
        ))));
        $codigos = array_values(array_unique(array_map(
            static fn (array $r): string => preg_replace('/\D+/', '', (string) $r['cuenta_codigo']) ?? '',
            $reglas,
        )));
        if ($ids === [] || $codigos === []) {
            return [];
        }

        $mapa = [];
        foreach (array_chunk($ids, 500) as $lote) {
            $propios = DB::table('comprobante_proveedor as cp')
                ->join('asiento_movimiento as am', 'am.asiento_id', '=', 'cp.asiento_id')
                ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
                ->whereIn('cp.id', $lote)
                ->whereIn(DB::raw('REPLACE(cc.codigo, "-", "")'), $codigos)
                ->get(['cp.id', 'cc.codigo', 'am.monto', 'am.moneda_id', 'am.cotizacion']);
            // Los comprobantes cargados por tesorería (ICO) no tienen asiento propio: usan el del movimiento de caja.
            $tesoreria = DB::table('comprobante_proveedor as cp')
                ->join('asiento as a', 'a.caja_movimiento_id', '=', 'cp.caja_movimiento_id')
                ->join('asiento_movimiento as am', 'am.asiento_id', '=', 'a.id')
                ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
                ->whereIn('cp.id', $lote)
                ->whereNull('cp.asiento_id')
                ->whereNotNull('cp.caja_movimiento_id')
                ->whereIn(DB::raw('REPLACE(cc.codigo, "-", "")'), $codigos)
                ->get(['cp.id', 'cc.codigo', 'am.monto', 'am.moneda_id', 'am.cotizacion']);
            foreach ($propios->concat($tesoreria) as $fila) {
                $mapa[(int) $fila->id][] = [
                    'cuenta' => LibroIvaDigitalCreditoComputableSupport::normalizarCuenta((string) $fila->codigo),
                    'monto' => $this->montoPesos($fila),
                ];
            }
        }

        return $mapa;
    }

    /**
     * @param  list<array<string, mixed>>  $registros
     * @return array<int, array{fechacomprobante: string, fechaiva: string}>
     */
    private function fechasComprobantes(array $registros): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn (array $r): int => (int) ($r['comprobante_id'] ?? 0),
            $registros,
        ))));
        $mapa = [];
        foreach (array_chunk($ids, 500) as $lote) {
            foreach (DB::table('comprobante_proveedor')->whereIn('id', $lote)->get(['id', 'fechacomprobante', 'fechaiva']) as $fila) {
                $mapa[(int) $fila->id] = [
                    'fechacomprobante' => substr((string) $fila->fechacomprobante, 0, 10),
                    'fechaiva' => substr((string) $fila->fechaiva, 0, 10),
                ];
            }
        }

        return $mapa;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reglas(int $empresaId): array
    {
        return DB::table('libro_iva_config_cuenta')
            ->where('empresa_id', $empresaId)
            ->get()
            ->map(static fn (object $r): array => [
                'cuenta_codigo' => (string) $r->cuenta_codigo,
                'proveedor_cuit' => $r->proveedor_cuit !== null ? (string) $r->proveedor_cuit : null,
                'clase' => (string) $r->clase,
                'porcentaje' => $r->porcentaje !== null ? (float) $r->porcentaje : null,
                'requiere_proveedor' => (bool) $r->requiere_proveedor,
                'vigencia_desde' => (string) $r->vigencia_desde,
                'vigencia_hasta' => $r->vigencia_hasta !== null ? (string) $r->vigencia_hasta : null,
            ])
            ->all();
    }

    /**
     * @return list<int>
     */
    /**
     * Validaciones sobre asientos (no solo comprobantes):
     * - V02: el IVA del asiento en cuentas de crédito no coincide con el IVA del libro del comprobante (margen topes.v02_asiento).
     * - V14: percepción de IVA/IIBB que da 21%, 10,5% o 27% de otro renglón del mismo asiento.
     * - V16: asiento manual con IVA de crédito y sin comprobante de compras (no se puede grabar así).
     *
     * @param  list<array<string, mixed>>  $registrosCompras
     * @param  array<int, list<array{cuenta: string, monto: float}>>  $ivaPorComprobante
     * @param  list<int>  $liquidacion
     * @param  list<array<string, mixed>>  $reglas
     * @return list<array<string, mixed>>
     */
    private function validacionesAsientos(
        int $empresaId,
        string $desde,
        string $hasta,
        array $reglas,
        array $registrosCompras,
        array $ivaPorComprobante,
        array $liquidacion,
        float $margenV02Asiento,
    ): array {
        $items = [];
        // Solo cuentas de crédito fiscal (directo/prorrateo). El IVA de gastos no computables (521130) no cuenta.
        $codigosCF = array_values(array_unique(array_map(
            static fn (array $r): string => preg_replace('/\D+/', '', (string) $r['cuenta_codigo']) ?? '',
            array_filter($reglas, static fn (array $r): bool => ($r['clase'] ?? '') !== LibroIvaDigitalCreditoComputableSupport::CLASE_NO_COMPUTABLE),
        )));
        $codigosNoComputables = array_values(array_unique(array_map(
            static fn (array $r): string => preg_replace('/\D+/', '', (string) $r['cuenta_codigo']) ?? '',
            array_filter($reglas, static fn (array $r): bool => ($r['clase'] ?? '') === LibroIvaDigitalCreditoComputableSupport::CLASE_NO_COMPUTABLE),
        )));
        $codigosPerc = ['114010009', '214010004'];
        $toleranciaV14 = 1.0;
        // V02 contra el libro (por comprobante), con el margen de topes.v02_asiento.
        foreach ($registrosCompras as $registro) {
            $id = (int) ($registro['comprobante_id'] ?? 0);
            if ($id <= 0 || ! isset($ivaPorComprobante[$id])) {
                continue;
            }
            $restitucion = (bool) ($registro['iva_simple']['restitucion'] ?? false)
                || \App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport::esTipoNotaCredito(str_pad((string) ($registro['cabecera']['tipo_comprobante'] ?? ''), 3, '0', STR_PAD_LEFT));
            $ivaLibro = 0.0;
            foreach ($registro['alicuotas'] ?? [] as $alicuota) {
                $iva = (float) ($alicuota['impuesto_liquidado'] ?? $alicuota['iva'] ?? 0);
                $ivaLibro += $restitucion ? abs($iva) : $iva;
            }
            $ivaAsiento = 0.0;
            foreach ($ivaPorComprobante[$id] as $movIva) {
                if (abs($ivaLibro) <= 0.005 && in_array(preg_replace('/\D+/', '', (string) $movIva['cuenta']) ?? '', $codigosNoComputables, true)) {
                    continue;
                }
                $ivaAsiento += (float) $movIva['monto'];
            }
            $ivaAsiento = $restitucion ? abs($ivaAsiento) : $ivaAsiento;
            if (LibroIvaDigitalBorradorAlertasSupport::ivaAsientoDifiereDelLibro($ivaAsiento, $ivaLibro, $margenV02Asiento)) {
                $items[] = [
                    'tipo' => LibroIvaDigitalBorradorAlertasSupport::ERROR,
                    'codigo' => 'V02',
                    'referencia' => LibroIvaDigitalCreditoComputableSupport::referencia($registro),
                    'comprobante_id' => $id,
                    'proveedor' => (string) ($registro['cabecera']['nombre_vendedor'] ?? ''),
                    'importe' => round($ivaAsiento - $ivaLibro, 2),
                    'mensaje' => sprintf(
                        'El IVA del asiento (%s) no coincide con el IVA del libro (%s).',
                        number_format($ivaAsiento, 2, ',', '.'),
                        number_format($ivaLibro, 2, ',', '.'),
                    ),
                ];
            }
        }

        // V14 y V16 sobre asientos del período.
        $filas = DB::table('asiento as a')
            ->join('asiento_movimiento as am', 'am.asiento_id', '=', 'a.id')
            ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
            ->where('a.empresa_id', $empresaId)
            ->whereBetween('a.fecha', [$desde, $hasta])
            ->whereNotIn('a.id', $liquidacion)
            ->get(['a.id', 'a.numeroasiento', 'a.caja_movimiento_id', 'cc.codigo', 'am.monto', 'am.moneda_id', 'am.cotizacion']);

        $porAsiento = [];
        foreach ($filas as $fila) {
            $porAsiento[(int) $fila->id]['numero'] = (int) $fila->numeroasiento;
            $porAsiento[(int) $fila->id]['caja'] = (int) ($fila->caja_movimiento_id ?? 0);
            $porAsiento[(int) $fila->id]['renglones'][] = [
                'cuenta' => preg_replace('/\D+/', '', (string) $fila->codigo) ?? '',
                'monto' => $this->montoPesos($fila),
            ];
        }
        if ($porAsiento === []) {
            return $items;
        }

        $conComprobante = DB::table('comprobante_proveedor')
            ->whereIn('asiento_id', array_keys($porAsiento))
            ->pluck('asiento_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        foreach ($porAsiento as $asientoId => $datos) {
            $renglones = $datos['renglones'];
            $referencia = 'asiento '.$datos['numero'];

            // V14 a nivel asiento: percepción igual a 21%, 10,5% o 27% de otro renglón.
            $otros = array_values(array_filter(
                $renglones,
                static fn (array $r): bool => ! in_array($r['cuenta'], $codigosPerc, true)
                    && ! in_array($r['cuenta'], $codigosCF, true)
                    && ! str_starts_with($r['cuenta'], '11')
                    && ! str_starts_with($r['cuenta'], '21'),
            ));
            foreach ($renglones as $renglon) {
                if (! in_array($renglon['cuenta'], $codigosPerc, true) || abs($renglon['monto']) < 1) {
                    continue;
                }
                $perc = abs($renglon['monto']);
                foreach ($otros as $otro) {
                    if (abs($otro['monto']) < 1) {
                        continue;
                    }
                    foreach ([0.21, 0.105, 0.27] as $tasa) {
                        if (abs(abs($otro['monto']) * $tasa - $perc) <= $toleranciaV14) {
                            $items[] = [
                                'tipo' => LibroIvaDigitalBorradorAlertasSupport::ERROR,
                                'codigo' => 'V14',
                                'referencia' => $referencia,
                                'comprobante_id' => 0,
                                'proveedor' => '',
                                'importe' => $perc,
                                'mensaje' => sprintf(
                                    'Percepción de %s igual al %s%% de otro renglón del asiento: IVA cargado como percepción.',
                                    number_format($perc, 2, ',', '.'),
                                    str_replace('.', ',', (string) ($tasa * 100)),
                                ),
                            ];
                            break 3;
                        }
                    }
                }
            }

            // V16: IVA de crédito en un asiento manual (sin caja ni comprobante de compras).
            $ivaCF = 0.0;
            foreach ($renglones as $renglon) {
                if (in_array($renglon['cuenta'], $codigosCF, true)) {
                    $ivaCF += $renglon['monto'];
                }
            }
            if (abs($ivaCF) > 0.005 && $datos['caja'] === 0 && ! isset($conComprobante[$asientoId])) {
                $items[] = [
                    'tipo' => LibroIvaDigitalBorradorAlertasSupport::ERROR,
                    'codigo' => 'V16',
                    'referencia' => $referencia,
                    'comprobante_id' => 0,
                    'proveedor' => '',
                    'importe' => round($ivaCF, 2),
                    'mensaje' => 'Asiento manual con IVA de crédito y sin comprobante de compras: cargar el comprobante o marcarlo como liquidación.',
                ];
            }
        }

        return $items;
    }

    private function asientosLiquidacion(int $empresaId): array
    {
        $desdeTabla = DB::table('libro_iva_asiento_liquidacion')
            ->where('empresa_id', $empresaId)
            ->pluck('asiento_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $desdeAsiento = DB::table('asiento')
            ->where('empresa_id', $empresaId)
            ->where('es_liquidacion_iva', true)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $desdeLeyenda = LibroIvaLiquidacionSupport::idsPorLeyenda($empresaId);

        return array_values(array_unique(array_merge($desdeTabla, $desdeAsiento, $desdeLeyenda)));
    }

    /**
     * @return array<string, string>  codigo|referencia => motivo
     */
    private function alertasAprobadas(int $empresaId, int $anio, int $mes): array
    {
        $out = [];
        foreach (DB::table('libro_iva_alerta_aprobada')->where('empresa_id', $empresaId)->where('anio', $anio)->where('mes', $mes)->get() as $fila) {
            $out[$fila->codigo.'|'.$fila->referencia] = (string) $fila->motivo;
        }

        return $out;
    }

    private function netoCigarrillos(int $empresaId, string $desde, string $hasta): float
    {
        static $cache = [];
        $clave = $empresaId.'|'.$desde.'|'.$hasta;
        if (isset($cache[$clave])) {
            return $cache[$clave];
        }

        $total = 0.0;
        $tipos = DB::table('tipoarticulo')->where('usa_control_contable_cigarrillos', 1)->pluck('id');
        foreach ($tipos as $tipoarticuloId) {
            $reporte = $this->cigarrillosService->generar([
                'empresa_id' => $empresaId,
                'tipoarticulo_id' => (int) $tipoarticuloId,
                'fecha_desde' => $desde,
                'fecha_hasta' => $hasta,
            ]);
            foreach ($reporte['productos'] ?? [] as $producto) {
                foreach ($producto['por_dia'] ?? [] as $dia) {
                    $total += (float) ($dia['neto'] ?? 0);
                }
            }
        }

        return $cache[$clave] = round($total, 2);
    }

    /**
     * Los cigarrillos van en su propia actividad: se descuentan del renglón de gastronomía.
     *
     * @param  list<array<string, mixed>>  $detalle
     * @param  array<string, mixed>  $parametros
     * @return array{detalle: list<array<string, mixed>>, alertas: list<array<string, mixed>>}
     */
    private function ajustarDebitoCigarrillos(array $detalle, array $parametros, float $neto): array
    {
        if ($parametros === [] || $neto <= 0.005) {
            return ['detalle' => $detalle, 'alertas' => []];
        }
        $origen = LibroIvaDigitalIvaSimpleSupport::normalizarCodigoActividad((string) $parametros['actividad_origen']);
        $sujeto = (string) ($parametros['tipo_sujeto'] ?? 3);
        $alicuota = (int) ($parametros['alicuota_codigo'] ?? 5);
        $iva = round($neto * 0.21, 2);

        foreach ($detalle as $i => $fila) {
            if (LibroIvaDigitalIvaSimpleSupport::normalizarCodigoActividad((string) ($fila['actividad_codigo'] ?? '')) !== $origen
                || (string) ($fila['tipo_operacion'] ?? '1') !== '1'
                || (string) ($fila['tipo_sujeto'] ?? '') !== $sujeto
                || (int) ($fila['alicuota_codigo'] ?? 0) !== $alicuota) {
                continue;
            }
            if ((float) $fila['neto'] < $neto) {
                break;
            }
            $detalle[$i]['neto'] = round((float) $fila['neto'] - $neto, 2);
            $detalle[$i]['iva'] = round((float) $fila['iva'] - $iva, 2);
            $detalle[$i]['iva_computable'] = $detalle[$i]['iva'];
            array_splice($detalle, $i + 1, 0, [[
                'actividad_codigo' => (string) $parametros['actividad'],
                'actividad_nombre' => 'Cigarrillos',
                'tipo_operacion' => '1',
                'tipo_sujeto' => $fila['tipo_sujeto'],
                'alicuota_codigo' => $alicuota,
                'neto' => $neto,
                'iva' => $iva,
                'iva_computable' => $iva,
                'exento' => 0.0,
                'restitucion' => false,
            ]]);

            return ['detalle' => $detalle, 'alertas' => []];
        }

        return ['detalle' => $detalle, 'alertas' => [[
            'tipo' => 'Alerta',
            'codigo' => 'B03',
            'mensaje' => "No se pudo separar cigarrillos (neto {$neto}): no hay renglón {$origen} gravado al 21% a consumidor final que lo cubra.",
            'referencia' => 'cigarrillos',
            'comprobante_id' => 0,
            'importe' => $neto,
        ]]];
    }

    /**
     * @param  list<array<string, mixed>>  $detalle
     * @param  array<string, mixed>  $parametros
     * @param  list<int>  $liquidacion
     * @return list<array<string, mixed>>
     */
    private function ajustarDebitoBienesDeUso(
        array $detalle,
        array $parametros,
        int $empresaId,
        string $desde,
        string $hasta,
        array $liquidacion,
    ): array {
        $origen = LibroIvaDigitalIvaSimpleSupport::normalizarCodigoActividad((string) ($parametros['actividad_origen'] ?? ''));
        $destino = LibroIvaDigitalIvaSimpleSupport::normalizarCodigoActividad((string) ($parametros['actividad_destino'] ?? ''));
        $tipoOp = (string) ($parametros['tipo_operacion'] ?? '2');
        $cuenta = (string) ($parametros['cuenta'] ?? '541010-007');
        if ($origen === '' || $destino === '') {
            return $detalle;
        }

        $saldos = $this->saldosCuentas($empresaId, $desde, $hasta, [$cuenta], $liquidacion);
        $netoBienesUso = round(-(float) ($saldos[$cuenta] ?? 0.0), 2);
        if ($netoBienesUso <= 0.005) {
            return $detalle;
        }

        foreach ($detalle as $i => $fila) {
            if (LibroIvaDigitalIvaSimpleSupport::normalizarCodigoActividad((string) ($fila['actividad_codigo'] ?? '')) !== $origen) {
                continue;
            }
            $netoFila = (float) ($fila['neto'] ?? 0.0);
            if ($netoFila <= 0.005) {
                continue;
            }
            if ($netoBienesUso >= $netoFila - 0.05) {
                $detalle[$i]['actividad_codigo'] = $destino;
                $detalle[$i]['tipo_operacion'] = $tipoOp;
                break;
            }
            $ivaMover = round($netoBienesUso * 0.21, 2);
            $detalle[$i]['neto'] = round($netoFila - $netoBienesUso, 2);
            $detalle[$i]['iva'] = round((float) ($fila['iva'] ?? 0.0) - $ivaMover, 2);
            $detalle[$i]['iva_computable'] = $detalle[$i]['iva'];
            array_splice($detalle, $i + 1, 0, [[
                'actividad_codigo' => $destino,
                'actividad_nombre' => 'Venta de bienes de uso',
                'tipo_operacion' => $tipoOp,
                'tipo_sujeto' => $fila['tipo_sujeto'] ?? '1',
                'alicuota_codigo' => $fila['alicuota_codigo'] ?? 5,
                'neto' => $netoBienesUso,
                'iva' => $ivaMover,
                'iva_computable' => $ivaMover,
                'exento' => 0.0,
                'restitucion' => false,
            ]]);
            break;
        }

        return $detalle;
    }

    /**
     * @param  array<string, mixed>  $parametros
     * @param  list<int>  $asientosLiquidacion
     * @return array{archivo: string, total: float, mayor: float, saldo_periodo: float}
     */
    private function percepciones(int $empresaId, string $desde, string $hasta, array $parametros = [], array $asientosLiquidacion = []): array
    {
        $proceso = $this->percepcionService->generar(PercepcionSufridaCorteSupport::TIPO_IVA, [
            'empresa_id' => $empresaId,
            'fecha_desde' => $desde,
            'fecha_hasta' => $hasta,
        ]);
        $archivo = rtrim((string) ($proceso['archivo'] ?? ''), "\r\n");
        $extras = $this->percepcionesExtras(
            $empresaId,
            $desde,
            $hasta,
            '114010-009',
            (string) ($parametros['cuenta_retenciones_iva'] ?? '114010-008'),
            $asientosLiquidacion,
        );
        if ($extras !== []) {
            $archivo = ($archivo !== '' ? $archivo."\n" : '').implode("\n", $extras)."\n";
        } elseif ($archivo !== '') {
            $archivo .= "\n";
        }

        $total = 0.0;
        foreach (preg_split('/\r\n|\n|\r/', trim($archivo)) ?: [] as $linea) {
            $campos = explode(';', $linea);
            if (count($campos) < 7) {
                continue;
            }
            $importe = (float) str_replace(',', '.', $campos[6]);
            $total += trim($campos[4]) === '3' ? -$importe : $importe;
        }

        return [
            'archivo' => $archivo,
            'total' => round($total, 2),
            'mayor' => round((float) ($proceso['totales']['mayor'] ?? 0), 2),
            'saldo_periodo' => round((float) ($proceso['totales']['saldo_periodo'] ?? 0), 2),
        ];
    }

    /**
     * Movimientos de IVA crédito en cuentas configuradas sin comprobante fiscal
     * (sin comprobante_proveedor o con comprobante interno letra X), expresados
     * como ajuste de débito por otros conceptos (signo invertido).
     *
     * @param  list<array<string, mixed>>  $reglas
     * @param  list<int>  $asientosLiquidacion
     */
    private function ajustesSinComprobante(
        int $empresaId,
        string $desde,
        string $hasta,
        array $reglas,
        float $pctProrrateo,
        array $asientosLiquidacion,
    ): float {
        $codigos = array_values(array_unique(array_filter(array_map(
            static fn (array $r): string => preg_replace('/\D+/', '', (string) ($r['cuenta_codigo'] ?? '')) ?? '',
            $reglas,
        ))));
        if ($codigos === []) {
            return 0.0;
        }

        $q = DB::table('asiento_movimiento as am')
            ->join('asiento as a', 'a.id', '=', 'am.asiento_id')
            ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
            ->leftJoin('tipoasiento as ta', 'ta.id', '=', 'a.tipoasiento_id')
            ->leftJoin('comprobante_proveedor as cp1', 'cp1.asiento_id', '=', 'a.id')
            ->leftJoin('comprobante_proveedor as cp2', 'cp2.caja_movimiento_id', '=', 'a.caja_movimiento_id')
            ->where('a.empresa_id', $empresaId)
            ->whereBetween('a.fecha', [$desde, $hasta])
            ->whereIn(DB::raw('REPLACE(cc.codigo,"-","")'), $codigos)
            ->where(function ($sub) {
                $sub->where(function ($sinCp) {
                    $sinCp->whereNull('cp1.id')->whereNull('cp2.id');
                })->orWhere('cp1.letra', 'X')->orWhere('cp2.letra', 'X');
            })
            ->select(
                'a.id as asiento_id',
                'cc.codigo as cuenta',
                'am.monto',
                'am.moneda_id',
                'am.cotizacion',
                'ta.abreviatura as tipo_abrev',
                'a.observacion as obs',
            );
        if ($asientosLiquidacion !== []) {
            $q->whereNotIn('a.id', $asientosLiquidacion);
        }

        $ajuste = 0.0;
        $factorProrrateo = $pctProrrateo / 100;
        foreach ($q->get() as $fila) {
            if (! MayorPlanoCuentaSupport::movimientoVisiblePorTipoAsiento((string) ($fila->tipo_abrev ?? ''), 'sin_cierre_ni_inflacion', (string) ($fila->obs ?? ''))) {
                continue;
            }
            $monto = (float) $fila->monto;
            if ((int) ($fila->moneda_id ?? 1) > 1 && (float) ($fila->cotizacion ?? 1) > 1.0001) {
                $monto *= (float) $fila->cotizacion;
            }
            if (abs($monto) <= 0.005) {
                continue;
            }
            $cuenta = LibroIvaDigitalCreditoComputableSupport::normalizarCuenta((string) $fila->cuenta);
            $regla = LibroIvaDigitalCreditoComputableSupport::resolverRegla($reglas, $cuenta, '', $hasta);
            if ($regla === null) {
                continue;
            }
            $computable = match ((string) $regla['clase']) {
                LibroIvaDigitalCreditoComputableSupport::CLASE_DIRECTO => $monto * (($regla['porcentaje'] !== null ? (float) $regla['porcentaje'] : 100.0) / 100),
                LibroIvaDigitalCreditoComputableSupport::CLASE_PRORRATEO => $monto * $factorProrrateo,
                default => 0.0,
            };
            $ajuste -= round($computable, 2);
        }

        return round($ajuste, 2);
    }

    /**
     * Renglones adicionales para perciva.csv: percepciones sin comprobante_proveedor
     * (OPP bancarias y reclasificaciones manuales) y retenciones de IVA (114010-008).
     *
     * @param  list<int>  $asientosLiquidacion
     * @return list<string>
     */
    private function percepcionesExtras(
        int $empresaId,
        string $desde,
        string $hasta,
        string $cuentaPercepciones,
        string $cuentaRetenciones,
        array $asientosLiquidacion,
    ): array {
        $codPerc = preg_replace('/\D+/', '', $cuentaPercepciones) ?? '';
        $codRet = preg_replace('/\D+/', '', $cuentaRetenciones) ?? '';
        $codigos = array_values(array_filter([$codPerc, $codRet]));
        if ($codigos === []) {
            return [];
        }

        $q = DB::table('asiento_movimiento as am')
            ->join('asiento as a', 'a.id', '=', 'am.asiento_id')
            ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
            ->leftJoin('tipoasiento as ta', 'ta.id', '=', 'a.tipoasiento_id')
            ->leftJoin('comprobante_proveedor as cp1', 'cp1.asiento_id', '=', 'a.id')
            ->leftJoin('comprobante_proveedor as cp2', 'cp2.caja_movimiento_id', '=', 'a.caja_movimiento_id')
            ->leftJoin('caja_movimiento as cm', 'cm.id', '=', 'a.caja_movimiento_id')
            ->where('a.empresa_id', $empresaId)
            ->whereBetween('a.fecha', [$desde, $hasta])
            ->whereIn(DB::raw('REPLACE(cc.codigo,"-","")'), $codigos)
            ->select(
                'a.id as asiento_id',
                'a.fecha',
                'a.caja_movimiento_id',
                'a.observacion as obs',
                'am.observacion as mov_obs',
                'am.monto',
                'am.moneda_id',
                'am.cotizacion',
                DB::raw('REPLACE(cc.codigo,"-","") as cuenta_cod'),
                'ta.abreviatura as tipo_abrev',
                'cp1.id as cp1_id',
                'cp2.id as cp2_id',
                'cp2.numerocomprobante as cp2_nro',
                'cm.numerotransaccion as cm_nro',
            )
            ->orderBy('a.fecha')
            ->orderBy('a.id');
        if ($asientosLiquidacion !== []) {
            $q->whereNotIn('a.id', $asientosLiquidacion);
        }

        $lineas = [];
        foreach ($q->get() as $fila) {
            if (! MayorPlanoCuentaSupport::movimientoVisiblePorTipoAsiento((string) ($fila->tipo_abrev ?? ''), 'sin_cierre_ni_inflacion', (string) ($fila->obs ?? ''))) {
                continue;
            }
            $esPerc = $fila->cuenta_cod === $codPerc;
            if ($esPerc && ($fila->cp1_id !== null || $fila->cp2_id !== null)) {
                continue;
            }
            $monto = (float) $fila->monto;
            if ((int) ($fila->moneda_id ?? 1) > 1 && (float) ($fila->cotizacion ?? 1) > 1.0001) {
                $monto *= (float) $fila->cotizacion;
            }
            if (abs($monto) <= 0.005) {
                continue;
            }

            $importeStr = number_format(abs($monto), 2, ',', '');
            $cmId = (int) ($fila->caja_movimiento_id ?? 0);
            if ($cmId > 0) {
                $cuit = DB::table('caja_movimiento_cuentacaja as cmc')
                    ->join('cuentacaja as cc', 'cc.id', '=', 'cmc.cuentacaja_id')
                    ->join('banco as b', 'b.id', '=', 'cc.banco_id')
                    ->where('cmc.caja_movimiento_id', $cmId)
                    ->value('b.nroinscripcion');
                $cuitLimpio = preg_replace('/\D+/', '', (string) ($cuit ?? '')) ?? '';
                if (strlen($cuitLimpio) !== 11) {
                    continue;
                }
                $nroRaw = preg_replace('/\D+/', '', (string) ($fila->cp2_nro ?: $fila->cm_nro ?: $fila->asiento_id)) ?? '';
                $nro = str_pad($nroRaw, 16, '0', STR_PAD_LEFT);
                $tipo = $monto < 0 ? '3' : '5';
                $lineas[] = "493;{$cuitLimpio};;{$fila->fecha};{$tipo};{$nro};{$importeStr}";
                continue;
            }

            // Reclasificación manual en 114010-009 (ej. EDESUR 08/09/26 A0501-04369228)
            $texto = trim(((string) $fila->obs).' '.((string) $fila->mov_obs));
            $fecha = (string) $fila->fecha;
            if (preg_match('/\b(\d{2})\/(\d{2})\/(\d{2,4})\b/', $texto, $mf)) {
                $anioF = strlen($mf[3]) === 2 ? '20'.$mf[3] : $mf[3];
                $fecha = "{$anioF}-{$mf[2]}-{$mf[1]}";
            }
            $nro = str_pad((string) $fila->asiento_id, 16, '0', STR_PAD_LEFT);
            $tipo = $monto < 0 ? '3' : '1';
            if (preg_match('/\b[A-Z](\d{4,5})-(\d{8})\b/', $texto, $mn)) {
                $nro = str_pad($mn[1], 5, '0', STR_PAD_LEFT).'-'.$mn[2];
            }
            $cuitLimpio = '';
            if (preg_match('/\b(EDESUR|EDENOR|AYSA|METROGAS|NATURGY|TELECOM|TELEFONICA)\b/i', $texto, $mp)) {
                $cuitProv = DB::table('proveedor')
                    ->where('nombre', 'like', '%'.$mp[1].'%')
                    ->whereNotNull('nroinscripcion')
                    ->value('nroinscripcion');
                $cuitLimpio = preg_replace('/\D+/', '', (string) ($cuitProv ?? '')) ?? '';
            }
            if (strlen($cuitLimpio) === 11) {
                $lineas[] = "493;{$cuitLimpio};;{$fecha};{$tipo};{$nro};{$importeStr}";
            }
        }

        return $lineas;
    }

    /**
     * @param  array<string, mixed>  $resultado
     * @param  array<string, mixed>  $credito
     * @param  list<array<string, mixed>>  $detalleDebito
     * @return array<string, string>
     */
    private function armarArchivos(array $resultado, array $credito, array $detalleDebito, string $perciva): array
    {
        $lid = LibroIvaDigitalArchivosSupport::archivosLibroIvaDigital($resultado);
        $ivaSimple = LibroIvaDigitalArchivosSupport::archivosIvaSimple($resultado);

        $archivos = [];
        $carpetas = [
            '1_VENTAS' => [
                LibroIvaDigitalArchivosSupport::VENTAS_CBTE => true,
                LibroIvaDigitalArchivosSupport::VENTAS_ALICUOTAS => true,
                LibroIvaDigitalArchivosSupport::VENTAS_TURIVA_CBTE => false,
                LibroIvaDigitalArchivosSupport::VENTAS_TURIVA_ALICUOTAS => false,
                LibroIvaDigitalArchivosSupport::VENTAS_ANULADOS => false,
            ],
            '2_COMPRAS' => [
                LibroIvaDigitalArchivosSupport::COMPRAS_CBTE => true,
                LibroIvaDigitalArchivosSupport::COMPRAS_ALICUOTAS => true,
                LibroIvaDigitalArchivosSupport::COMPRAS_ANULADOS => false,
                LibroIvaDigitalArchivosSupport::IMPORTACION_BIENES_ALICUOTA => false,
                LibroIvaDigitalArchivosSupport::IMPORTACION_SERVICIOS_CREDITO_FISCAL => false,
            ],
        ];
        foreach ($carpetas as $carpeta => $nombres) {
            foreach ($nombres as $nombre => $siempre) {
                $contenido = (string) ($lid[$nombre] ?? '');
                if (! $siempre && trim($contenido) === '') {
                    continue;
                }
                $archivos[$carpeta.'/'.$nombre] = $contenido;
            }
        }

        $lineasDebito = array_values(array_filter(array_map(
            static fn (array $f): string => LibroIvaDigitalIvaSimpleSupport::lineaDebitoFiscal($f),
            $detalleDebito,
        )));
        $lineasCredito = array_map(
            static fn (array $f): string => LibroIvaDigitalIvaSimpleSupport::lineaCreditoFiscal([
                'concepto' => $f['concepto'],
                'alicuota_codigo' => $f['alicuota_codigo'],
                'neto' => $f['neto'],
                'iva' => $f['iva'],
                'iva_computable' => $f['computable'],
            ]),
            $credito['filas'],
        );
        $lineasRestCredito = array_map(
            static fn (array $f): string => LibroIvaDigitalIvaSimpleSupport::lineaCreditoFiscal($f, true),
            $credito['filas_restitucion'],
        );

        $archivos['3_IVA_SIMPLE/'.LibroIvaDigitalArchivosSupport::IVA_SIMPLE_DEBITO_FISCAL] = LibroIvaDigitalFormatoSupport::lineasDesdeContenido(implode("\r\n", $lineasDebito));
        $archivos['3_IVA_SIMPLE/'.LibroIvaDigitalArchivosSupport::IVA_SIMPLE_RESTITUCION_DEBITO_FISCAL] = (string) ($ivaSimple[LibroIvaDigitalArchivosSupport::IVA_SIMPLE_RESTITUCION_DEBITO_FISCAL] ?? '');
        $archivos['3_IVA_SIMPLE/'.LibroIvaDigitalArchivosSupport::IVA_SIMPLE_CREDITO_FISCAL] = LibroIvaDigitalFormatoSupport::lineasDesdeContenido(implode("\r\n", $lineasCredito));
        $archivos['3_IVA_SIMPLE/'.LibroIvaDigitalArchivosSupport::IVA_SIMPLE_RESTITUCION_CREDITO_FISCAL] = LibroIvaDigitalFormatoSupport::lineasDesdeContenido(implode("\r\n", $lineasRestCredito));
        $archivos['4_PERCEPCIONES/perciva.csv'] = $perciva;

        return $archivos;
    }

    /**
     * @param  array<string, float>  $totales
     * @return list<array{pantalla: string, campo: string, importe: float, copiar: string}>
     */
    private function importesParaCopiar(array $totales, float $netoOtros, float $debitoOtros): array
    {
        $cf = 'Libro Compras, CF Computable Global';
        $otros = 'Débito fiscal por otros conceptos, 21%';
        $items = [
            [$cf, 'Computable con asignación directa', $totales['directo']],
            [$cf, 'Computable determinado por prorrateo', $totales['prorrateo']],
            [$cf, 'No computable global', $totales['no_computable']],
            [$cf, 'Computable a restituir', $totales['restituir']],
            [$otros, 'Monto neto gravado', $netoOtros],
            [$otros, 'Débito fiscal facturado', $debitoOtros],
        ];

        return array_map(static fn (array $i): array => [
            'pantalla' => $i[0],
            'campo' => $i[1],
            'importe' => round((float) $i[2], 2),
            'copiar' => number_format((float) $i[2], 2, '.', ''),
        ], $items);
    }

    /**
     * @param  list<array{pantalla: string, campo: string, copiar: string}>  $importes
     */
    private function textoImportes(array $importes): string
    {
        $lineas = array_map(
            static fn (array $i): string => $i['pantalla'].' | '.$i['campo'].': '.$i['copiar'],
            $importes,
        );

        return LibroIvaDigitalFormatoSupport::lineasDesdeContenido(
            LibroIvaDigitalFormatoSupport::aAscii(implode("\r\n", $lineas)),
        );
    }

    /**
     * @param  array<string, string>  $archivos
     * @return list<array{ruta: string, registros: int, total: float|null}>
     */
    private function resumenArchivos(array $archivos): array
    {
        $out = [];
        foreach ($archivos as $ruta => $contenido) {
            $lineas = array_values(array_filter(
                preg_split('/\r\n|\n|\r/', $contenido) ?: [],
                static fn (string $l): bool => trim($l) !== '',
            ));
            $out[] = [
                'ruta' => $ruta,
                'registros' => count($lineas),
                'total' => $this->totalArchivo(basename($ruta), $lineas),
            ];
        }

        return $out;
    }

    /**
     * @param  list<string>  $lineas
     */
    private function totalArchivo(string $nombre, array $lineas): ?float
    {
        $posiciones = [
            LibroIvaDigitalArchivosSupport::VENTAS_CBTE => 108,
            LibroIvaDigitalArchivosSupport::VENTAS_ALICUOTAS => 47,
            LibroIvaDigitalArchivosSupport::COMPRAS_CBTE => 104,
            LibroIvaDigitalArchivosSupport::COMPRAS_ALICUOTAS => 69,
        ];
        $camposCsv = [
            LibroIvaDigitalArchivosSupport::IVA_SIMPLE_DEBITO_FISCAL => 5,
            LibroIvaDigitalArchivosSupport::IVA_SIMPLE_RESTITUCION_DEBITO_FISCAL => 5,
            LibroIvaDigitalArchivosSupport::IVA_SIMPLE_CREDITO_FISCAL => 3,
            LibroIvaDigitalArchivosSupport::IVA_SIMPLE_RESTITUCION_CREDITO_FISCAL => 3,
            'perciva.csv' => 6,
        ];
        $total = 0.0;
        if (isset($posiciones[$nombre])) {
            foreach ($lineas as $linea) {
                $total += LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, $posiciones[$nombre], 15));
            }

            return round($total, 2);
        }
        if (isset($camposCsv[$nombre])) {
            foreach ($lineas as $linea) {
                $campos = explode(';', $linea);
                $importe = (float) str_replace(',', '.', $campos[$camposCsv[$nombre]] ?? '0');
                $esNotaCreditoPercepcion = $nombre === 'perciva.csv' && trim($campos[4] ?? '') === '3';
                $total += $esNotaCreditoPercepcion ? -$importe : $importe;
            }

            return round($total, 2);
        }

        return null;
    }

    public function nombreZip(string $codigoCorto, int $anio, int $mes, string $estado): string
    {
        $nombre = sprintf('IVA_%s_%04d-%02d.zip', $codigoCorto, $anio, $mes);

        return $estado === self::ESTADO_BORRADOR ? 'PRUEBA_'.$nombre : $nombre;
    }

    /**
     * @param  array<string, string>  $archivos
     */
    public function crearZip(array $archivos, string $destino): void
    {
        $dir = dirname($destino);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('No se pudo crear el directorio del ZIP del Libro IVA Digital.');
        }
        $zip = new ZipArchive();
        if ($zip->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el ZIP del Libro IVA Digital.');
        }
        foreach ($archivos as $ruta => $contenido) {
            $zip->addFromString($ruta, $contenido);
        }
        $zip->close();
    }

    public function rutaZipGuardado(int $empresaId, int $anio, int $mes, string $nombre): string
    {
        return Storage::disk('local')->path(sprintf('libro_iva/%d/%04d-%02d/%s', $empresaId, $anio, $mes, $nombre));
    }

    public function registrarHistorial(int $borradorId, string $accion, ?string $campo = null, ?string $anterior = null, ?string $nuevo = null, ?string $motivo = null): void
    {
        DB::table('libro_iva_borrador_historial')->insert([
            'borrador_id' => $borradorId,
            'usuario_id' => auth()->id(),
            'accion' => $accion,
            'campo' => $campo,
            'valor_anterior' => $anterior,
            'valor_nuevo' => $nuevo,
            'motivo' => $motivo,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function datosBorrador(object $borrador): array
    {
        return [
            'id' => (int) $borrador->id,
            'estado' => (string) $borrador->estado,
            'confirmado_en' => $borrador->confirmado_en,
            'presentado_en' => $borrador->presentado_en,
            'fecha_presentacion_arca' => $borrador->fecha_presentacion_arca,
            'transaccion_arca' => $borrador->transaccion_arca,
            'zip_nombre' => $borrador->zip_nombre,
        ];
    }
}
