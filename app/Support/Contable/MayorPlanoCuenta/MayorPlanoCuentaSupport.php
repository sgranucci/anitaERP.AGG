<?php

namespace App\Support\Contable\MayorPlanoCuenta;

class MayorPlanoCuentaSupport
{
    /**
     * Asientos de cierre de ejercicio (l-mayor help_10 / FILA_valida_tipo_asiento).
     * Biyemas usa CIR/CIP/CIJ en ctamov; CIE/CER/CIER quedan por compatibilidad.
     *
     * @var list<string>
     */
    private const TIPOS_ASIENTO_CIERRE = ['CIR', 'CIP', 'CIJ', 'CIE', 'CER', 'CIER'];

    /**
     * Ajuste por inflación. Biyemas ABM usa AJ; INF/AJI/AJU/INFL por compatibilidad.
     * CIJ es el cierre de ese ajuste: también se excluye al pedir “sin inflación”
     * (sigue siendo cierre, así que “sin cierre” lo saca igual).
     *
     * @var list<string>
     */
    private const TIPOS_ASIENTO_INFLACION = ['AJ', 'INF', 'AJI', 'AJU', 'INFL', 'CIJ'];

    /** Asiento de apertura de ejercicio (lee_saldo_inicial lo incluye siempre). */
    public const TIPO_ASIENTO_APERTURA = 'APE';

    /**
     * Origen mínimo de saldos en Biyemas: con cierre 2025 hecho, ejercicio 2026
     * arranca con saldos acumulados desde 01/01/26 (APE).
     * No se lee ctamov anterior a esta fecha para saldo inicial.
     */
    public const SALDO_ORIGEN_MINIMO_YMD = 20260101;

    public static function formatearCodigoCuenta(int $codigo): string
    {
        $s = str_pad((string) $codigo, 9, '0', STR_PAD_LEFT);

        return substr($s, 0, 6).'-'.substr($s, 6, 3);
    }

    public static function parsearCodigoCuenta(string $valor): int
    {
        $digits = preg_replace('/\D/', '', trim($valor)) ?? '';

        return $digits !== '' ? (int) $digits : 0;
    }

    public static function formatearComprobante(string $tipo, string $letra, int $sucursal, int $nro): string
    {
        if ($nro <= 0) {
            return '';
        }

        $l = trim($letra) !== '' ? trim($letra) : ' ';

        return $l.sprintf('%04d', $sucursal).'-'.sprintf('%08d', $nro);
    }

    public static function formatearFecha(int $fechaYmd): string
    {
        $s = str_pad((string) $fechaYmd, 8, '0', STR_PAD_LEFT);
        if (strlen($s) !== 8) {
            return '';
        }

        return substr($s, 6, 2).'/'.substr($s, 4, 2).'/'.substr($s, 2, 2);
    }

    /**
     * Equivalente a FILA_valida_tipo_asiento() según fl_incluye_asi (help_10) en l-mayor.c:
     * 1 todos | 2 sin cierre (CIR/CIP/CIJ + legacy) | 3 sin inflación (AJ, CIJ + legacy) | 4 sin ambos.
     * APE no se filtra acá: si el cierre del ejercicio anterior cae en la misma ventana,
     * lo saca aperturaOmitidaPorCierreEnVentana (cierre y apertura van juntos).
     * APJ es “ajuste personal” y también la reapertura del ajuste (“Asiento de apertura aj.inflaci”):
     * esa reapertura se excluye solo si la descripción menciona inflación.
     */
    public static function movimientoVisiblePorTipoAsiento(
        string $tipoAsiento,
        string $modoInclusion,
        string $descripcion = '',
    ): bool {
        $tipo = strtoupper(trim($tipoAsiento));

        return match ($modoInclusion) {
            'todos' => true,
            'sin_cierre' => ! self::esAsientoCierre($tipo),
            'sin_inflacion' => ! self::esAsientoInflacion($tipo, $descripcion),
            'sin_cierre_ni_inflacion' => ! self::esAsientoCierre($tipo) && ! self::esAsientoInflacion($tipo, $descripcion),
            default => ! self::esAsientoCierre($tipo) && ! self::esAsientoInflacion($tipo, $descripcion),
        };
    }

    public static function esAsientoCierre(string $tipoAsiento): bool
    {
        $tipo = strtoupper(trim($tipoAsiento));

        return in_array($tipo, self::TIPOS_ASIENTO_CIERRE, true);
    }

    public static function esAsientoInflacion(string $tipoAsiento, string $descripcion = ''): bool
    {
        $tipo = strtoupper(trim($tipoAsiento));
        if (in_array($tipo, self::TIPOS_ASIENTO_INFLACION, true)) {
            return true;
        }

        // APJ también identifica la reapertura del ajuste. El ajuste de personal
        // usa el mismo tipo y no debe caerse del mayor ni del sumas y saldos.
        return $tipo === 'APJ' && self::descripcionMencionaAjusteInflacion($descripcion);
    }

    public static function descripcionMencionaAjusteInflacion(string $descripcion): bool
    {
        $texto = mb_strtolower(trim($descripcion));
        if ($texto === '') {
            return false;
        }

        return str_contains($texto, 'inflac');
    }

    /**
     * Moneda complementaria a la del reporte (para Mon.Referencia).
     * Reporte en pesos → dólares (2); reporte extranjera → pesos (1).
     */
    public static function monedaReferenciaId(int $monedaReporteId): int
    {
        return max(1, $monedaReporteId) <= 1 ? 2 : 1;
    }

    /**
     * Firma Mon.Referencia: Debe positivo / Haber negativo.
     */
    public static function firmarImporteDh(float $importe, string $dh): float
    {
        $monto = abs($importe);

        return strtoupper(trim($dh)) === 'H' ? -$monto : $monto;
    }

    /**
     * Importe Mon.Referencia: moneda complementaria a Debe/Haber (moneda del reporte).
     *
     * - Mayor en pesos: asiento en pesos → USD (nativo/cotiz); asiento extranjera → nativo original.
     * - Mayor en extranjera: asiento en pesos → nativo (pesos); asiento extranjera → pesos (nativo*cotiz).
     *
     * Sin cotización válida cuando hace falta convertir → 0 (el procesador puede usar cotización diaria).
     */
    public static function importeMonedaReferencia(
        float $importeNativo,
        string $dh,
        int $monedaAsientoId,
        float $cotizacion,
        int $monedaReporteId,
    ): float {
        $monto = abs($importeNativo);
        if ($monto < 0.00001) {
            return 0.0;
        }

        $asientoPesos = max(1, $monedaAsientoId) <= 1;
        $reportePesos = max(1, $monedaReporteId) <= 1;
        $cotiz = $cotizacion;

        if ($reportePesos) {
            if ($asientoPesos) {
                if ($cotiz < 0.01) {
                    return 0.0;
                }
                $convertido = $monto / $cotiz;
            } else {
                // Moneda original del asiento (no reconvertir a pesos).
                $convertido = $monto;
            }
        } elseif ($asientoPesos) {
            $convertido = $monto;
        } else {
            if ($cotiz < 0.01) {
                return 0.0;
            }
            $convertido = $monto * $cotiz;
        }

        return self::firmarImporteDh($convertido, $dh);
    }

    /**
     * Ferli: Mon.Referencia repite el Debe (positivo) o el Haber (negativo)
     * en la misma moneda de esas columnas, para fórmulas y filtros de Excel.
     */
    public static function importeMonedaReferenciaMismaMoneda(float $debe, float $haber, string $dh): float
    {
        $dhNorm = strtoupper(trim($dh));
        $monto = $dhNorm === 'H' ? $haber : $debe;

        return self::firmarImporteDh($monto, $dhNorm);
    }

    /**
     * True si Mon.Referencia necesita cotización (conversión pesos↔extranjera).
     */
    public static function monReferenciaNecesitaCotizacion(int $monedaAsientoId, int $monedaReporteId): bool
    {
        $asientoPesos = max(1, $monedaAsientoId) <= 1;
        $reportePesos = max(1, $monedaReporteId) <= 1;

        // Solo cuando hay que cruzar pesos ↔ extranjera.
        return $asientoPesos === $reportePesos;
    }

    /** Inicio de ejercicio contable (01/01 del año del período). Equivalente a EMPM_extrae_ejercicio(). */
    public static function inicioEjercicio(int $fechaYmd): int
    {
        $s = str_pad((string) $fechaYmd, 8, '0', STR_PAD_LEFT);
        $anio = (int) substr($s, 0, 4);

        return (int) ($anio.'0101');
    }

    /**
     * l-mayor.c: si in_desde_fecha < fecha_comienzo_ejercicio → comienzo -= 1000000 (año anterior).
     */
    public static function fechaComienzoEjercicioAjustada(int $fechaDesde, int $fechaComienzoEjercicio): int
    {
        if ($fechaDesde < $fechaComienzoEjercicio) {
            return self::ejercicioAnterior($fechaComienzoEjercicio);
        }

        return $fechaComienzoEjercicio;
    }

    public static function ejercicioAnterior(int $fechaYmd): int
    {
        $s = str_pad((string) $fechaYmd, 8, '0', STR_PAD_LEFT);
        $anio = (int) substr($s, 0, 4) - 1;
        $resto = substr($s, 4);

        return (int) ($anio.$resto);
    }

    public static function esAsientoApertura(string $tipoAsiento): bool
    {
        return strtoupper(trim($tipoAsiento)) === self::TIPO_ASIENTO_APERTURA;
    }

    /**
     * En el mayor, el APE del día va primero en la cuenta. El número de asiento
     * de apertura suele ser posterior a otros movimientos del 01/01; Contaduría
     * necesita el saldo de apertura en la primera línea.
     */
    public static function ordenAperturaPrimero(string $tipoAsiento): int
    {
        return self::esAsientoApertura($tipoAsiento) ? 0 : 1;
    }

    public static function modoExcluyeCierre(string $modoInclusion): bool
    {
        return match ($modoInclusion) {
            'todos', 'sin_inflacion' => false,
            default => true,
        };
    }

    public static function modoExcluyeInflacion(string $modoInclusion): bool
    {
        return match ($modoInclusion) {
            'todos', 'sin_cierre' => false,
            default => true,
        };
    }

    /**
     * Tipos que pueden quedar afuera según el modo. APJ entra siempre que se
     * excluya inflación: solo la reapertura con “inflac” en la descripción se resta.
     * APE entra cuando se excluye cierre, y aperturaOmitidaPorCierreEnVentana decide.
     *
     * @return list<string>
     */
    public static function abreviaturasCandidatasExclusion(string $modoInclusion): array
    {
        $out = [];
        if (self::modoExcluyeCierre($modoInclusion)) {
            $out = array_merge($out, self::TIPOS_ASIENTO_CIERRE, [self::TIPO_ASIENTO_APERTURA]);
        }
        if (self::modoExcluyeInflacion($modoInclusion)) {
            $out = array_merge($out, self::TIPOS_ASIENTO_INFLACION, ['APJ']);
        }

        return array_values(array_unique($out));
    }

    /**
     * La apertura reabre el saldo que el cierre acaba de sacar. Si el modo deja afuera
     * el cierre y ese cierre cae en la ventana que se está sumando, la apertura también
     * queda afuera: si no, el saldo del ejercicio anterior entra dos veces.
     * Si el cierre anterior está fuera de la ventana, la apertura es el arrastre y se conserva.
     */
    public static function aperturaOmitidaPorCierreEnVentana(
        string $tipoAsiento,
        int $fechaApertura,
        string $modoInclusion,
        int $ventanaDesde,
        int $ventanaHasta,
    ): bool {
        if (! self::modoExcluyeCierre($modoInclusion) || ! self::esAsientoApertura($tipoAsiento)) {
            return false;
        }
        if ($fechaApertura <= 0 || $ventanaDesde <= 0 || $ventanaHasta < $ventanaDesde) {
            return false;
        }
        if ($fechaApertura < $ventanaDesde || $fechaApertura > $ventanaHasta) {
            return false;
        }

        $cierreAnterior = self::diaAnterior(self::inicioEjercicio($fechaApertura));

        return $cierreAnterior >= $ventanaDesde && $cierreAnterior <= $ventanaHasta;
    }

    public static function diaAnterior(int $fechaYmd): int
    {
        $s = str_pad((string) $fechaYmd, 8, '0', STR_PAD_LEFT);
        $dt = \DateTimeImmutable::createFromFormat('!Ymd', $s);
        if (! $dt) {
            return 0;
        }

        return (int) $dt->modify('-1 day')->format('Ymd');
    }

    public static function ymdDesdeFecha(int|string $fecha): int
    {
        if (is_int($fecha)) {
            return $fecha;
        }

        $digitos = preg_replace('/\D/', '', substr($fecha, 0, 10)) ?? '';

        return strlen($digitos) === 8 ? (int) $digitos : 0;
    }

    /**
     * Desde qué fecha acumular saldo inicial: ejercicio actual si hay APE, si no el anterior (mín. 01/01/26).
     *
     * @param  list<int>  $fechasSaldoPorEmpresa
     */
    public static function consolidarFechaSaldoDesde(array $fechasSaldoPorEmpresa): int
    {
        $fechas = array_values(array_filter(array_map('intval', $fechasSaldoPorEmpresa), fn (int $f) => $f > 0));
        if ($fechas === []) {
            return self::SALDO_ORIGEN_MINIMO_YMD;
        }

        return min($fechas);
    }

    /**
     * Filtro de moneda l-mayor.c: pesos (u origen = reporte) siempre visible aunque cotización 0;
     * otra moneda solo si trae cotización para convertir a pesos.
     */
    public static function movimientoVisibleMoneda(
        string $codMonMovimiento,
        float $cotizacionMovimiento,
        string $codMonReporte,
        bool $soloMonedaOrigen,
    ): bool {
        $codMov = self::codigoMonedaCanonico($codMonMovimiento);
        $codReporte = self::codigoMonedaCanonico($codMonReporte);

        if ($soloMonedaOrigen) {
            return $codMov === $codReporte;
        }

        if ($codMov === $codReporte) {
            return true;
        }

        return $cotizacionMovimiento >= 0.01;
    }

    /**
     * Anita manda 1/2 y el ERP guarda PES/DOL. Son la misma moneda.
     */
    public static function codigoMonedaCanonico(string $codigo): string
    {
        $cod = strtoupper(trim($codigo));

        return match ($cod) {
            '', '1', 'PES', 'ARS', '$' => '1',
            '2', 'DOL', 'USD', 'U$S', 'U$D' => '2',
            default => $cod,
        };
    }

    /** OP*, OPP, OPA… — en un_mov() dispara busca_op() sobre che_ban.pago. */
    public static function esTipoOrdenPago(string $tipoComprobante): bool
    {
        $tipo = strtoupper(trim($tipoComprobante));

        return strlen($tipo) >= 2 && str_starts_with($tipo, 'OP');
    }

    /**
     * Descripción visible: subd_desc_mov / ctav_desc_mov (30) o pag_leyenda si es orden de pago.
     */
    public static function resolverDescripcionMovimiento(
        string $tipoComprobante,
        int $sucursal,
        int $nroComprobante,
        string $descripcionOrigen,
        ?MayorPlanoCuentaPagoLeyendaIndex $leyendasPago,
    ): string {
        $descripcion = trim(str_replace('*', ' ', $descripcionOrigen));

        if ($leyendasPago === null || ! self::esTipoOrdenPago($tipoComprobante) || $nroComprobante <= 0) {
            return $descripcion;
        }

        $leyenda = $leyendasPago->leyenda($tipoComprobante, $sucursal, $nroComprobante);

        return $leyenda ?? $descripcion;
    }
}
