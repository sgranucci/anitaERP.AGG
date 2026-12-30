<?php

declare(strict_types=1);

namespace App\Support\Contable\IngresosBrutos;

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Http\Request;

final class IngresosBrutosListadoFiltros
{
    public const TIPO_RETENCIONES = 'retenciones';

    public const TIPO_PERCEPCIONES = 'percepciones';

    /**
     * e-ARCIBA: un solo archivo con retenciones (tipo 1) y percepciones (tipo 2);
     * las notas de crédito van en archivo aparte (diseño AGIP vigente 01/2022).
     */
    public const TIPO_CABA = 'caba_agip';

    /** @deprecated Usar TIPO_CABA; se normaliza en resolverDesdeRequest. */
    public const TIPO_RETENCIONES_CABA = 'retenciones_caba';

    /** @deprecated Usar TIPO_CABA; se normaliza en resolverDesdeRequest. */
    public const TIPO_PERCEPCIONES_CABA = 'percepciones_caba';

    /** Retenciones compras — aplicativo Rentas Río Negro (p-ingbruto Crown). */
    public const TIPO_RETENCIONES_RIO_NEGRO = 'retenciones_rio_negro';

    /** Percepciones Salta — SIRCAR diseño N° 1 (jurisdicción 917). */
    public const TIPO_PERCEPCIONES_SALTA = 'percepciones_salta';

    /** Retenciones Salta — SIRCAR diseño N° 1 (jurisdicción 917). */
    public const TIPO_RETENCIONES_SALTA = 'retenciones_salta';

    /** Ítems de pago a cuenta (actasalta.txt). */
    public const TIPO_ACTA_SALTA = 'acta_salta';

    /** @var array<string, string> */
    public const TIPOS = [
        self::TIPO_RETENCIONES => 'Retenciones ARBA',
        self::TIPO_PERCEPCIONES => 'Percepciones ARBA',
        self::TIPO_CABA => 'CABA (AGIP) — Retenciones y percepciones',
        self::TIPO_RETENCIONES_RIO_NEGRO => 'Retenciones Río Negro (Rentas)',
        self::TIPO_PERCEPCIONES_SALTA => 'Percepciones Salta (SIRCAR)',
        self::TIPO_RETENCIONES_SALTA => 'Retenciones Salta (SIRCAR)',
        self::TIPO_ACTA_SALTA => 'Salta — pago a cuenta (ítems)',
    ];

    /** Preferencias / bookmarks viejos → tipo unificado. */
    private const TIPOS_CABA_LEGADO = [
        self::TIPO_RETENCIONES_CABA,
        self::TIPO_PERCEPCIONES_CABA,
    ];

    /** Liquidación: 0=rango libre, 1=1ra quincena, 2=2da quincena, 3=mes completo. */
    /** @var array<int, string> */
    public const LIQUIDACIONES = [
        1 => '1ra quincena',
        2 => '2da quincena',
        3 => 'Mes completo',
    ];

    /** Mes anterior al actual: la liquidación se presenta del período ya cerrado. */
    public static function periodoDefault(): string
    {
        $ts = strtotime('first day of last month');

        return $ts === false ? date('Ym') : date('Ym', $ts);
    }

    /**
     * @return array<string, mixed>
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        $tipo = self::normalizarTipo((string) $request->input('tipo', self::TIPO_RETENCIONES));
        if (! array_key_exists($tipo, self::TIPOS)) {
            $tipo = self::TIPO_RETENCIONES;
        }

        $liquidacion = max(0, min(3, (int) $request->input('liquidacion', 1)));
        // Preferir selects mes/año; aceptar también periodo (YYYYMM) o periodo_mes (YYYY-MM).
        $anioSel = (int) $request->input('periodo_anio', 0);
        $mesSel = preg_replace('/\D/', '', (string) $request->input('periodo_mes_num', '')) ?? '';
        if ($anioSel >= 2000 && $anioSel <= 2100 && strlen($mesSel) >= 1 && strlen($mesSel) <= 2) {
            $mesNum = max(1, min(12, (int) $mesSel));
            $periodo = sprintf('%04d%02d', $anioSel, $mesNum);
        } else {
            $periodoRaw = (string) $request->input('periodo', $request->input('periodo_mes', self::periodoDefault()));
            $periodo = preg_replace('/\D/', '', $periodoRaw) ?? '';
            if (strlen($periodo) !== 6) {
                $periodo = self::periodoDefault();
            }
        }

        [$desde, $hasta] = self::rangoDesdeLiquidacion($periodo, $liquidacion);
        if ($liquidacion === 0) {
            $desde = (string) $request->input('fecha_desde', $desde);
            $hasta = (string) $request->input('fecha_hasta', $hasta);
        }
        if (self::esActaSalta($tipo)) {
            $liquidacion = 0;
            [$desde, $hasta] = self::rangoActaSalta(
                (string) $request->input('fecha_desde', ''),
                (string) $request->input('fecha_hasta', ''),
            );
        }

        $incluirAnitaDefault = self::incluirAnitaDefault();
        $retencionPorFacturaDefault = self::retencionPorFacturaDefault();

        return [
            'empresa_id' => max(0, (int) $request->input('empresa_id', 0)),
            'provincia_id' => max(0, (int) $request->input('provincia_id', 0)),
            'tipo' => $tipo,
            'periodo' => $periodo,
            'liquidacion' => $liquidacion,
            'fecha_desde' => $desde,
            'fecha_hasta' => $hasta,
            'conciliar_contable' => $request->boolean('conciliar_contable', true),
            'control_periodo' => $request->boolean('control_periodo', false),
            // Solo El Bierzo prende Anita por defecto (venibr/retibmov).
            // AGG y Ferli post-1/10/2026 ya liquidan desde ERP: default apagado.
            'incluir_anita' => $request->boolean('incluir_anita', $incluirAnitaDefault),
            // Bierzo ARCIBA: retención abierta por factura. Resto: por pago/certificado.
            'retencion_por_factura' => $request->boolean('retencion_por_factura', $retencionPorFacturaDefault),
        ];
    }

    /**
     * El Bierzo sigue leyendo Anita (venibr / retibmov). AGG y Ferli, no:
     * desde el corte ERP el listado era solo venta_impuesto / pagoproveedor.
     */
    public static function incluirAnitaDefault(): bool
    {
        return EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * El Bierzo presenta retenciones e-ARCIBA por factura aplicada (p-ingbruto.c).
     * AGG/Ferli: por orden de pago / certificado.
     */
    public static function retencionPorFacturaDefault(): bool
    {
        return EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function rangoDesdeLiquidacion(string $periodoYm, int $liquidacion): array
    {
        $anio = (int) substr($periodoYm, 0, 4);
        $mes = (int) substr($periodoYm, 4, 2);
        if ($anio < 2000 || $mes < 1 || $mes > 12) {
            $defecto = self::periodoDefault();
            $anio = (int) substr($defecto, 0, 4);
            $mes = (int) substr($defecto, 4, 2);
        }
        $ultimo = (int) date('t', mktime(0, 0, 0, $mes, 1, $anio));
        $desdeDia = 1;
        $hastaDia = $ultimo;

        if ($liquidacion === 1) {
            $hastaDia = 15;
        } elseif ($liquidacion === 2) {
            $desdeDia = 16;
        }

        return [
            sprintf('%04d-%02d-%02d', $anio, $mes, $desdeDia),
            sprintf('%04d-%02d-%02d', $anio, $mes, $hastaDia),
        ];
    }

    /**
     * Pago a cuenta Salta: se presenta por el día en que sale la mercadería.
     * Sin fechas toma hoy; sin hasta (o anterior al desde) es un solo día.
     *
     * @return array{0: string, 1: string}
     */
    public static function rangoActaSalta(string $desde, string $hasta): array
    {
        $desde = self::esFechaIso($desde) ? $desde : date('Y-m-d');
        $hasta = self::esFechaIso($hasta) && $hasta >= $desde ? $hasta : $desde;

        return [$desde, $hasta];
    }

    private static function esFechaIso(string $fecha): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Código de quincena Anita / nombre de lote ARBA (0 mensual, 1 1ra, 2 2da).
     */
    public static function quincenaLote(int $liquidacion): int
    {
        return match ($liquidacion) {
            1 => 1,
            2 => 2,
            default => 0,
        };
    }

    public static function esPresentacionAgip(string $tipo): bool
    {
        $tipo = self::normalizarTipo($tipo);

        return $tipo === self::TIPO_CABA
            || in_array($tipo, self::TIPOS_CABA_LEGADO, true);
    }

    public static function esPresentacionRioNegro(string $tipo): bool
    {
        return $tipo === self::TIPO_RETENCIONES_RIO_NEGRO;
    }

    public static function esPresentacionSaltaPercepciones(string $tipo): bool
    {
        return $tipo === self::TIPO_PERCEPCIONES_SALTA;
    }

    public static function esPresentacionSaltaRetenciones(string $tipo): bool
    {
        return $tipo === self::TIPO_RETENCIONES_SALTA;
    }

    public static function esPresentacionSaltaSircar(string $tipo): bool
    {
        return self::esPresentacionSaltaPercepciones($tipo) || self::esPresentacionSaltaRetenciones($tipo);
    }

    public static function esActaSalta(string $tipo): bool
    {
        return $tipo === self::TIPO_ACTA_SALTA;
    }

    public static function esPresentacionSalta(string $tipo): bool
    {
        return self::esPresentacionSaltaSircar($tipo) || self::esActaSalta($tipo);
    }

    public static function esRetencion(string $tipo): bool
    {
        $tipo = self::normalizarTipo($tipo);

        return in_array($tipo, [
            self::TIPO_RETENCIONES,
            self::TIPO_RETENCIONES_RIO_NEGRO,
            self::TIPO_RETENCIONES_SALTA,
        ], true);
    }

    /**
     * Tipo guardado en iibb_presentacion_config (la provincia define el fisco).
     * CABA unificado no usa un solo config: el reporte carga retenciones y percepciones.
     */
    public static function tipoConfig(string $tipo): string
    {
        if (self::esPresentacionAgip($tipo)) {
            return self::TIPO_RETENCIONES;
        }

        return self::esRetencion($tipo) ? self::TIPO_RETENCIONES : self::TIPO_PERCEPCIONES;
    }

    public static function normalizarTipo(string $tipo): string
    {
        if (in_array($tipo, self::TIPOS_CABA_LEGADO, true)) {
            return self::TIPO_CABA;
        }

        return $tipo;
    }

    /**
     * Fija la provincia del fisco según el tipo:
     * CABA 901, Río Negro 916, Salta 917, resto Buenos Aires 902.
     * AGIP, Rentas RN y Salta SIRCAR son DDJJ mensuales; el pago a cuenta de Salta va por día.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function alinearProvincia(array $filtros): array
    {
        $tipo = (string) ($filtros['tipo'] ?? '');
        if ($tipo === '') {
            return $filtros;
        }

        $jurisdiccion = match (true) {
            self::esPresentacionAgip($tipo) => 901,
            self::esPresentacionRioNegro($tipo) => IngresosBrutosAgenteOpcionesSupport::JURISDICCION_RIO_NEGRO,
            self::esPresentacionSalta($tipo) => IngresosBrutosAgenteOpcionesSupport::JURISDICCION_SALTA,
            default => 902,
        };
        $provincia = IngresosBrutosAgenteOpcionesSupport::datosProvincia($jurisdiccion);
        if ($provincia !== null) {
            $filtros['provincia_id'] = $provincia['id'];
        }

        if (self::esActaSalta($tipo)) {
            // Si el tipo salió de la preferencia del usuario, las fechas son las de otra liquidación.
            $porFechas = (int) ($filtros['liquidacion'] ?? 0) === 0;
            [$filtros['fecha_desde'], $filtros['fecha_hasta']] = self::rangoActaSalta(
                $porFechas ? (string) ($filtros['fecha_desde'] ?? '') : '',
                $porFechas ? (string) ($filtros['fecha_hasta'] ?? '') : '',
            );
            $filtros['liquidacion'] = 0;
        } elseif (self::esPresentacionAgip($tipo) || self::esPresentacionRioNegro($tipo) || self::esPresentacionSaltaSircar($tipo)) {
            $filtros['liquidacion'] = 3;
            $periodo = (string) ($filtros['periodo'] ?? self::periodoDefault());
            [$desde, $hasta] = self::rangoDesdeLiquidacion($periodo, 3);
            $filtros['fecha_desde'] = $desde;
            $filtros['fecha_hasta'] = $hasta;
        }

        return $filtros;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $out = [
            'empresa_id' => (int) ($filtros['empresa_id'] ?? 0),
            'provincia_id' => (int) ($filtros['provincia_id'] ?? 0),
            'tipo' => (string) ($filtros['tipo'] ?? ''),
            'periodo' => (string) ($filtros['periodo'] ?? ''),
            'liquidacion' => (int) ($filtros['liquidacion'] ?? 0),
            'fecha_desde' => (string) ($filtros['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($filtros['fecha_hasta'] ?? ''),
        ];
        if (! empty($filtros['conciliar_contable'])) {
            $out['conciliar_contable'] = 1;
        }
        if (! empty($filtros['control_periodo'])) {
            $out['control_periodo'] = 1;
        }
        if (! empty($filtros['incluir_anita'])) {
            $out['incluir_anita'] = 1;
        }
        if (! empty($filtros['retencion_por_factura'])) {
            $out['retencion_por_factura'] = 1;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        return (int) ($filtros['empresa_id'] ?? 0) > 0
            && (int) ($filtros['provincia_id'] ?? 0) > 0
            && ($filtros['tipo'] ?? '') !== ''
            && ($filtros['fecha_desde'] ?? '') !== ''
            && ($filtros['fecha_hasta'] ?? '') !== '';
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearPeriodoTexto(array $filtros): string
    {
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($desde === '' || $hasta === '') {
            return '';
        }
        $liq = (int) ($filtros['liquidacion'] ?? 0);
        $etiqueta = self::LIQUIDACIONES[$liq] ?? '';
        $fmt = static fn (string $iso) => date('d/m/Y', strtotime($iso));
        $rango = $desde === $hasta ? $fmt($desde) : $fmt($desde).' — '.$fmt($hasta);

        return $etiqueta !== '' ? $etiqueta.' ('.$rango.')' : $rango;
    }
}
