<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

use App\Models\Compras\Tipotransaccion_Compra;
use App\Support\Compras\ComprobanteProveedorInternoTipos;
use App\Support\Compras\ComprobanteProveedorMonedaMotor;
use App\Support\Compras\ComprobanteProveedorUnicidadSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Armado de registros LID desde compra+concmov Anita (maestro conceptos ERP).
 */
final class LibroIvaDigitalComprasAnitaArmadoSupport
{
    /** @var array<string, Tipotransaccion_Compra>|null */
    private static ?array $tiposPorAbrev = null;

    public static function claveNatural(
        string $proveedor,
        string $tipo,
        string $letra,
        int $sucursal,
        int $numero,
        bool $esFce = false,
    ): string {
        $tipoNorm = self::normalizarAbreviaturaTipo($tipo);
        if ($tipoNorm === '') {
            $tipoNorm = strtoupper(substr(trim($tipo), 0, 3));
        }

        return implode('|', [
            str_pad(trim($proveedor), 6, '0', STR_PAD_LEFT),
            $tipoNorm,
            strtoupper(substr(trim($letra), 0, 1)),
            (string) $sucursal,
            (string) $numero,
            // Misma numeración FAC y FCE son dos comprobantes (Anita com_es_fce).
            $esFce ? 'FCE' : 'STD',
        ]);
    }

    /**
     * @param  array<string, mixed>  $compra
     * @param  list<array{concepto: int, importe: float}>  $conceptos
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}|null
     */
    public static function armarRegistro(
        array $compra,
        array $conceptos,
        bool $prorrateoGlobal,
        bool $preferirFechaIva = false,
    ): ?array {
        $letra = strtoupper(substr(trim((string) ($compra['com_letra'] ?? 'A')), 0, 1));
        $tipoAbrev = (string) ($compra['com_tipo'] ?? '');
        $tipo = self::tipoPorAbreviatura($tipoAbrev);
        if ($tipo === null || ! self::esTipoInformableIvaCompras($tipo, $letra)) {
            return null;
        }

        $codigoAfip = str_pad(
            preg_replace('/\D+/', '', (string) ($tipo->codigoafip ?? '001')) ?: '001',
            2,
            '0',
            STR_PAD_LEFT,
        );

        $esFce = ComprobanteProveedorUnicidadSupport::esMarcaFce($compra['com_es_fce'] ?? 'N');
        $tipoComprobante = LibroIvaDigitalMapeosSupport::tipoComprobanteCompras(
            $codigoAfip,
            $letra,
            $esFce,
        );
        $puntoVenta = (int) ($compra['com_sucursal'] ?? 0);
        $numero = (int) ($compra['com_nro'] ?? 0);
        if ($puntoVenta < 0 || $numero <= 0) {
            return null;
        }

        $codigoMoneda = self::codigoMonedaAnita((string) ($compra['com_cod_mon'] ?? '1'));
        $cotizacion = (float) ($compra['com_cotizacion'] ?? 1);
        $coeficiente = self::coeficienteMoneda($codigoMoneda, $cotizacion);
        $cuit = preg_replace('/\D+/', '', (string) ($compra['com_cuit_prov'] ?? '')) ?? '';
        $nombreProv = trim((string) ($compra['com_nombre_prov'] ?? ''));
        $alicuotasOrigen = abs($coeficiente - 1.0) < 0.000001
            ? []
            : (self::desglosarConcmov($conceptos, $letra, 1.0, $nombreProv, $tipoAbrev, $cuit)['alicuotas'] ?? []);
        $totales = self::desglosarConcmov(
            $conceptos,
            $letra,
            $coeficiente,
            $nombreProv,
            $tipoAbrev,
            $cuit,
        );
        $fechaComprobante = self::fechaArchivoCompras(
            $compra['com_fecha'] ?? null,
            $compra['com_fecha_iva'] ?? null,
            $preferirFechaIva,
        );
        if ($fechaComprobante === null) {
            return null;
        }

        $importeTotal = abs((float) ($compra['com_monto'] ?? 0)) * $coeficiente;
        $credito = $prorrateoGlobal ? 0.0 : (float) $totales['credito_computable'];

        $cabecera = [
            'fecha' => $fechaComprobante,
            'tipo_comprobante' => $tipoComprobante,
            'punto_venta' => $puntoVenta,
            'numero_comprobante' => $numero,
            'despacho_importacion' => '',
            'codigo_documento' => '80',
            'numero_identificacion' => $cuit !== '' ? $cuit : '0',
            'nombre_vendedor' => trim((string) ($compra['com_nombre_prov'] ?? '')),
            'importe_total' => $importeTotal,
            'no_integra_neto' => $totales['no_integra'],
            'operaciones_exentas' => $totales['exento'],
            'percepciones_iva' => $totales['perc_iva'],
            'percepciones_nacionales' => $totales['perc_nacional'],
            'percepciones_iibb' => $totales['perc_iibb'],
            'percepciones_municipales' => $totales['perc_municipal'],
            'impuestos_internos' => $totales['imp_interno'],
            'codigo_moneda' => $codigoMoneda,
            'tipo_cambio' => LibroIvaDigitalMapeosSupport::tipoCambioArca($codigoMoneda, $cotizacion),
            'cantidad_alicuotas' => $totales['cantidad_alicuotas'],
            'codigo_operacion' => ' ',
            'credito_fiscal_computable' => $credito,
            'otros_tributos' => $totales['otros'] ?? 0,
            'cuit_emisor_corredor' => '0',
            'denominacion_emisor_corredor' => '',
            'iva_comision' => 0,
        ];
        $cabecera = LibroIvaDigitalMapeosSupport::cabeceraImportesEnPesos($cabecera);

        $alicuotas = [];
        foreach ($totales['alicuotas'] as $row) {
            $alicuotas[] = [
                'tipo_comprobante' => $tipoComprobante,
                'punto_venta' => $puntoVenta,
                'numero_comprobante' => $numero,
                'codigo_documento' => '80',
                'numero_identificacion' => $cuit !== '' ? $cuit : '0',
                'neto_gravado' => $row['neto'],
                'alicuota_iva' => $row['codigo_lid'],
                'impuesto_liquidado' => $row['iva'],
            ];
        }

        $registro = LibroIvaDigitalComprasAlicuotaSupport::asegurarRegistro([
            'cabecera' => $cabecera,
            'alicuotas' => $alicuotas,
            'iva_importacion' => (float) ($totales['iva_importacion'] ?? 0),
            'tasa_iva_importacion' => (float) ($totales['tasa_iva_importacion'] ?? 21),
        ]);
        $registro['iva_importacion'] = (float) ($totales['iva_importacion'] ?? 0);
        $registro['tasa_iva_importacion'] = (float) ($totales['tasa_iva_importacion'] ?? 21);
        $registro = LibroIvaDigitalComprasImportesSupport::ajustarIvaConversionPesos(
            $registro,
            $alicuotasOrigen,
            $coeficiente,
        );

        return $registro;
    }

    /**
     * @param  list<array{concepto: int, importe: float}>  $conceptos
     */
    private static function desglosarConcmov(
        array $conceptos,
        string $letra,
        float $coeficiente = 1.0,
        string $nombreVendedor = '',
        string $abreviatura = '',
        string $cuitVendedor = '',
    ): array {
        // concmov se lee por nro. interno: dos renglones con el mismo concepto e
        // importe son el neto/IVA partido por centro de costo, no un join duplicado.
        $esGastoBancario = in_array(self::normalizarAbreviaturaTipo($abreviatura), ['ICO', 'IDO'], true);
        $noIntegra = 0.0;
        $exento = 0.0;
        $percIva = 0.0;
        $percNac = 0.0;
        $percIibb = 0.0;
        $percMun = 0.0;
        $impInterno = 0.0;
        $otros = 0.0;
        $ivaImportacion = 0.0;
        $tasaIvaImportacion = 21.0;
        $coef = $coeficiente > 0.000001 ? $coeficiente : 1.0;
        /** @var array<string, array{neto: float, iva: float, tasa: float}> $alicuotas */
        $alicuotas = [];

        foreach ($conceptos as $linea) {
            $codigo = (int) ($linea['concepto'] ?? 0);
            $importe = (float) ($linea['importe'] ?? 0) * $coef;
            if ($codigo <= 0 || abs($importe) < 0.0001) {
                continue;
            }

            $concepto = LibroIvaDigitalComprasConceptoClasificacionSupport::porCodigo($codigo);
            if ($concepto === null) {
                continue;
            }

            $clas = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar($concepto, $nombreVendedor);
            $destino = $clas['destino'];
            $nombreConcepto = (string) ($concepto->nombre ?? '');
            if ($esGastoBancario) {
                $destino = LibroIvaDigitalComprasImportesSupport::destinoRubroIco(
                    $cuitVendedor,
                    $nombreConcepto,
                    $destino,
                );
            }
            if ($destino === '') {
                continue;
            }
            $tasa = $clas['tasa'];
            $key = (string) round($tasa, 3);
            $conceptoIvaSimple = LibroIvaDigitalConceptoIvacompraSupport::resolverConceptoIvaSimple(
                $nombreConcepto,
                $abreviatura,
            );

            switch ($destino) {
                case 'no_integra':
                    $noIntegra += $importe;
                    break;
                case 'gravado':
                    $alicuotas[$key]['neto'] = ($alicuotas[$key]['neto'] ?? 0) + $importe;
                    $alicuotas[$key]['tasa'] = $tasa;
                    $alicuotas[$key]['iva'] = $alicuotas[$key]['iva'] ?? 0;
                    $alicuotas[$key]['concepto_iva_simple'] = LibroIvaDigitalConceptoIvacompraSupport::preferirConceptoIvaSimple(
                        (int) ($alicuotas[$key]['concepto_iva_simple'] ?? 0),
                        $conceptoIvaSimple,
                    );
                    break;
                case 'iva':
                    $alicuotas[$key]['iva'] = ($alicuotas[$key]['iva'] ?? 0) + $importe;
                    $alicuotas[$key]['tasa'] = $tasa;
                    $alicuotas[$key]['neto'] = $alicuotas[$key]['neto'] ?? 0;
                    $alicuotas[$key]['concepto_iva_simple'] = LibroIvaDigitalConceptoIvacompraSupport::preferirConceptoIvaSimple(
                        (int) ($alicuotas[$key]['concepto_iva_simple'] ?? 0),
                        $conceptoIvaSimple,
                    );
                    break;
                case 'iva_importacion':
                    $ivaImportacion += $importe;
                    $tasaIvaImportacion = $tasa > 0 ? $tasa : 21.0;
                    break;
                case 'exento':
                    $exento += $importe;
                    break;
                case 'perc_iva':
                    $percIva += $importe;
                    break;
                case 'perc_iibb':
                    $percIibb += $importe;
                    break;
                case 'perc_municipal':
                    $percMun += $importe;
                    break;
                case 'perc_nacional':
                    $percNac += $importe;
                    break;
                case 'imp_interno':
                    $impInterno += $importe;
                    break;
                case 'otros':
                    $otros += $importe;
                    break;
            }
        }

        // Anita: gravado sin IVA → trata como exento.
        $netoSum = 0.0;
        $ivaSum = 0.0;
        foreach ($alicuotas as $row) {
            $netoSum += (float) ($row['neto'] ?? 0);
            $ivaSum += (float) ($row['iva'] ?? 0);
        }
        if ($netoSum > 0.0001 && $ivaSum < 0.0001) {
            $exento += $netoSum;
            $alicuotas = [];
        }

        // Misma regla que desglosarComprobante ERP: conservar signo por alícuota.
        $filas = [];
        foreach ($alicuotas as $row) {
            $neto = LibroIvaDigitalComprasImportesSupport::importeNeteado((float) ($row['neto'] ?? 0));
            $iva = LibroIvaDigitalComprasImportesSupport::importeNeteado((float) ($row['iva'] ?? 0));
            $tasa = (float) ($row['tasa'] ?? 0);
            if (abs($neto) < 0.0001 && abs($iva) < 0.0001) {
                continue;
            }
            $filas[] = [
                'neto' => $neto,
                'iva' => $iva,
                'tasa' => $tasa,
                'codigo_lid' => LibroIvaDigitalMapeosSupport::codigoAlicuotaLid($tasa),
                'concepto_iva_simple' => (int) ($row['concepto_iva_simple'] ?? 1),
            ];
        }

        $esC = strtoupper($letra) === 'C';
        $cantidad = $esC ? 0 : count($filas);
        $ivaImportacion = LibroIvaDigitalComprasImportesSupport::importeNeteado($ivaImportacion);
        $credito = array_sum(array_column($filas, 'iva')) + $ivaImportacion;

        return [
            'no_integra' => $esC ? 0.0 : LibroIvaDigitalComprasImportesSupport::importeNeteado($noIntegra),
            'exento' => $esC ? 0.0 : LibroIvaDigitalComprasImportesSupport::importeNeteado($exento),
            'perc_iva' => LibroIvaDigitalComprasImportesSupport::importeNeteado($percIva),
            'perc_nacional' => LibroIvaDigitalComprasImportesSupport::importeNeteado($percNac),
            'perc_iibb' => LibroIvaDigitalComprasImportesSupport::importeNeteado($percIibb),
            'perc_municipal' => LibroIvaDigitalComprasImportesSupport::importeNeteado($percMun),
            'imp_interno' => LibroIvaDigitalComprasImportesSupport::importeNeteado($impInterno),
            'otros' => $esC ? 0.0 : LibroIvaDigitalComprasImportesSupport::importeNeteado($otros),
            'iva_importacion' => $ivaImportacion,
            'tasa_iva_importacion' => $tasaIvaImportacion > 0 ? $tasaIvaImportacion : 21.0,
            'cantidad_alicuotas' => $cantidad,
            'credito_computable' => ($cantidad > 0 || abs($ivaImportacion) > 0.0001) ? $credito : 0.0,
            'alicuotas' => $cantidad > 0 ? $filas : [],
        ];
    }

    /**
     * p-rg3685.c procesa_compra(): solo tcomp_subdiar C/G, no tipo AFIP 04, no letra E.
     * FIN/CIN (t_comp compras, subdiario N) son internos y no van al portal IVA compras.
     */
    public static function esInformableIvaCompras(
        string $abreviatura,
        string $subdiario,
        string $codigoAfip,
        string $letra,
    ): bool {
        $abrevNorm = self::normalizarAbreviaturaTipo($abreviatura);
        if (in_array($abrevNorm, ['ICO', 'IDO'], true)) {
            $let = strtoupper(substr(trim($letra), 0, 1));

            return $let !== '' && $let !== 'E';
        }

        if (ComprobanteProveedorInternoTipos::esInterno($abreviatura)) {
            return false;
        }

        $sub = strtoupper(trim($subdiario));
        if ($sub !== 'C' && $sub !== 'G') {
            return false;
        }

        $codigo = str_pad(preg_replace('/\D+/', '', $codigoAfip) ?: '0', 2, '0', STR_PAD_LEFT);
        if (strncmp($codigo, '04', 2) === 0) {
            return false;
        }

        $let = strtoupper(substr(trim($letra), 0, 1));

        return $let !== '' && $let !== 'E';
    }

    public static function esTipoInformableIvaCompras(?Tipotransaccion_Compra $tipo, string $letra): bool
    {
        if ($tipo === null) {
            return false;
        }

        return self::esInformableIvaCompras(
            (string) ($tipo->abreviatura ?? ''),
            (string) ($tipo->getRawOriginal('subdiario') ?? $tipo->subdiario ?? ''),
            (string) ($tipo->codigoafip ?? ''),
            $letra,
        );
    }

    public static function restringirQueryTiposInformables(Builder $query): Builder
    {
        return $query->whereHas('tipotransaccion_compras', function (Builder $q): void {
            $q->where(function (Builder $informables): void {
                $informables->whereIn('subdiario', ['C', 'G'])
                    ->whereNotIn('abreviatura', ComprobanteProveedorInternoTipos::abreviaturas());
            })->orWhereIn('abreviatura', ['ICO', 'IDO']);
        });
    }

    public static function normalizarAbreviaturaTipo(string $abrev): string
    {
        return strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', $abrev) ?? '', 0, 3));
    }

    public static function tipoPorAbreviatura(string $abrev): ?Tipotransaccion_Compra
    {
        $raw = strtoupper(substr(trim($abrev), 0, 3));
        $norm = self::normalizarAbreviaturaTipo($abrev);
        if ($raw === '' && $norm === '') {
            return null;
        }
        self::cargarTipos();

        if ($norm !== '' && isset(self::$tiposPorAbrev[$norm])) {
            return self::$tiposPorAbrev[$norm];
        }
        if ($raw !== '' && isset(self::$tiposPorAbrev[$raw])) {
            return self::$tiposPorAbrev[$raw];
        }
        if (str_starts_with($norm, 'NC')) {
            foreach (self::$tiposPorAbrev as $clave => $tipo) {
                if (str_starts_with($clave, 'NC')) {
                    return $tipo;
                }
            }
        }

        return null;
    }

    public static function coeficienteMoneda(string $codigoMoneda, float $cotizacion): float
    {
        if (strtoupper(trim($codigoMoneda)) === 'PES') {
            return 1.0;
        }

        return $cotizacion > 0.000001 ? $cotizacion : 1.0;
    }

    /**
     * Cotización para pasar importes del comprobante ERP a pesos (Portal IVA = PES / TC 1).
     * No degrada 0/1 en moneda extranjera: usa la del documento o la vigente.
     */
    public static function coeficienteDesdeErp(
        int $monedaId,
        mixed $cotizacion,
        ?string $fechaYmd,
        string $codigoMonedaAfip = 'PES',
    ): float {
        if ($monedaId > 0 && ComprobanteProveedorMonedaMotor::esMonedaExtranjera($monedaId)) {
            try {
                return ComprobanteProveedorMonedaMotor::cotizacionValida(
                    $monedaId,
                    $cotizacion,
                    $fechaYmd,
                    'libro iva digital compras ERP',
                );
            } catch (\RuntimeException $e) {
                Log::warning('libro_iva_digital.compras_erp_sin_cotizacion', [
                    'moneda_id' => $monedaId,
                    'cotizacion' => $cotizacion,
                    'fecha' => $fechaYmd,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return self::coeficienteMoneda($codigoMonedaAfip, (float) ($cotizacion ?? 1));
    }

    public static function esNotaCreditoAbreviatura(string $abrev): bool
    {
        $norm = self::normalizarAbreviaturaTipo($abrev);
        if ($norm === '') {
            $norm = strtoupper(preg_replace('/[^A-Z]/', '', $abrev) ?? '');
        }

        return str_starts_with($norm, 'NC') || $norm === 'CRE';
    }

    public static function esNotaCreditoTipo(?Tipotransaccion_Compra $tipo): bool
    {
        if ($tipo === null) {
            return false;
        }

        if ((int) $tipo->getRawOriginal('signo') < 0) {
            return true;
        }

        if (self::esNotaCreditoAbreviatura((string) $tipo->abreviatura)) {
            return true;
        }

        $codigoAfip = (string) ($tipo->codigoafip ?? '');

        return LibroIvaDigitalMapeosSupport::esTipoNotaCredito(
            LibroIvaDigitalMapeosSupport::tipoComprobanteVentas($codigoAfip, 'A'),
        );
    }

    /**
     * @param  list<array{concepto: int, importe: float}>  $conceptos
     * @return list<array{neto: float, iva: float, tasa: float, concepto_iva_simple: int}>
     */
    public static function alicuotasIvaSimple(
        array $conceptos,
        string $letra,
        float $coeficiente = 1.0,
        string $abreviaturaTipo = '',
    ): array {
        $totales = self::desglosarConcmov($conceptos, $letra, $coeficiente, '', $abreviaturaTipo);
        $filas = [];
        foreach ($totales['alicuotas'] as $row) {
            $filas[] = [
                'neto' => (float) ($row['neto'] ?? 0),
                'iva' => (float) ($row['iva'] ?? 0),
                'tasa' => (float) ($row['tasa'] ?? 0),
                'concepto_iva_simple' => (int) ($row['concepto_iva_simple'] ?? 1),
            ];
        }

        return $filas;
    }

    private static function cargarTipos(): void
    {
        if (self::$tiposPorAbrev !== null) {
            return;
        }

        self::$tiposPorAbrev = [];
        /** @var Collection<int, Tipotransaccion_Compra> $tipos */
        $tipos = Tipotransaccion_Compra::query()->whereNull('deleted_at')->get();
        foreach ($tipos as $tipo) {
            $abrev = strtoupper(substr(trim((string) $tipo->abreviatura), 0, 3));
            $norm = self::normalizarAbreviaturaTipo((string) $tipo->abreviatura);
            if ($abrev !== '') {
                self::$tiposPorAbrev[$abrev] = $tipo;
            }
            if ($norm !== '' && $norm !== $abrev) {
                self::$tiposPorAbrev[$norm] = $tipo;
            }
        }
    }

    private static function codigoMonedaAnita(string $codMon): string
    {
        $cod = trim($codMon);
        if ($cod === '' || $cod === '1') {
            return 'PES';
        }
        if ($cod === '2') {
            return 'DOL';
        }
        if ($cod === '3') {
            return '060';
        }

        return LibroIvaDigitalMapeosSupport::codigoMonedaAfip($cod, null);
    }

    /**
     * Fecha que va en el archivo de compras (campo 1 del CBTE).
     * Por defecto: impresa del comprobante; si falta, la de IVA/contabilización.
     * Con $preferirFechaIva (tilde en pantalla; default Ferli): prioriza fecha IVA.
     * El período del libro sigue filtrándose por fecha IVA.
     */
    public static function fechaArchivoCompras(
        mixed $fechaComprobante,
        mixed $fechaContabilizacion,
        bool $preferirFechaIva = false,
    ): ?string {
        if ($preferirFechaIva) {
            return self::fechaYmd($fechaContabilizacion) ?? self::fechaYmd($fechaComprobante);
        }

        return self::fechaYmd($fechaComprobante) ?? self::fechaYmd($fechaContabilizacion);
    }

    private static function fechaYmd(mixed $valor): ?string
    {
        if ($valor instanceof \DateTimeInterface) {
            return $valor->format('Ymd');
        }

        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto, $m) === 1) {
            return $m[1].$m[2].$m[3];
        }

        $digits = preg_replace('/\D+/', '', $texto) ?? '';
        if (strlen($digits) === 8) {
            return $digits;
        }

        $ts = strtotime($texto);

        return $ts === false ? null : date('Ymd', $ts);
    }
}
