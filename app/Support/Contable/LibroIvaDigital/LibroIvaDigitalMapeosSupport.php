<?php

namespace App\Support\Contable\LibroIvaDigital;

use App\Support\Ventas\BingoFbiTipoSupport;
use App\Support\Ventas\MaquinaFslTipoSupport;
use App\Support\Ventas\MaquinavendingRmvTipoSupport;

final class LibroIvaDigitalMapeosSupport
{
    /** Anita p-rg3685.c: RMV letra Z → tipo 6 (Factura B). FBI/FSL también Factura B. */
    public const RMV_TIPO_COMPROBANTE = '006';

    /** Anita p-rg3685.c: RMV usa documento 89 (LE) y número 1. */
    public const RMV_CODIGO_DOCUMENTO = '89';

    public const RMV_NUMERO_IDENTIFICACION = '1';

    /** @var array<string, string> tasa ERP → código LID 4 dígitos */
    private const ALICUOTA_LID_POR_TASA = [
        '0' => '0003',
        '2.5' => '0009',
        '5' => '0008',
        '10.5' => '0004',
        '21' => '0005',
        '27' => '0006',
    ];

    /** @var array<string, int> tasa ERP → código IVA simple (1 dígito) */
    private const ALICUOTA_IVA_SIMPLE_POR_TASA = [
        '0' => 3,
        '2.5' => 9,
        '5' => 8,
        '10.5' => 4,
        '21' => 5,
        '27' => 6,
    ];

    /** Desplazamiento letra B/C/M respecto al código base tipo A en tipotransaccion.codigo */
    private const OFFSET_LETRA = [
        'A' => 0,
        'B' => 5,
        'C' => 10,
        'M' => 50,
        'E' => 18,
        'T' => 194,
    ];

    /**
     * Factura / ND / NC T (TurIVA). Van a LIBRO_IVA_DIGITAL_VENTAS_TurIVA_*,
     * no al archivo de ventas ordinario.
     *
     * @var list<string>
     */
    public const TIPOS_TURIVA = ['195', '196', '197'];

    public static function codigoAlicuotaLid(float $tasa): string
    {
        $key = (string) round($tasa, 1);
        if ($key === '21' || $key === '10.5' || $key === '2.5') {
            return self::ALICUOTA_LID_POR_TASA[$key] ?? '0003';
        }
        $keyInt = (string) (int) round($tasa);

        return self::ALICUOTA_LID_POR_TASA[$keyInt] ?? self::ALICUOTA_LID_POR_TASA[$key] ?? '0003';
    }

    public static function codigoAlicuotaIvaSimple(float $tasa): int
    {
        $key = (string) round($tasa, 1);
        if (isset(self::ALICUOTA_IVA_SIMPLE_POR_TASA[$key])) {
            return self::ALICUOTA_IVA_SIMPLE_POR_TASA[$key];
        }
        $keyInt = (string) (int) round($tasa);

        return self::ALICUOTA_IVA_SIMPLE_POR_TASA[$keyInt] ?? self::ALICUOTA_IVA_SIMPLE_POR_TASA[$key] ?? 3;
    }

    /** Tipos ARCA de nota de crédito (Portal los resta del neto / IVA). */
    private const TIPOS_NOTA_CREDITO = [
        '003', '008', '013', '021', '022', '038', '043', '044', '048',
        '050', '052', '054', '058', '060', '070', '080', '082', '090',
        '091', '093', '096', '097', '101', '103', '104', '105', '109',
        '110', '112', '113', '114', '119', '120', '203', '208', '213',
    ];

    public static function esTipoNotaCredito(string $tipoComprobante): bool
    {
        $tipo = str_pad(preg_replace('/\D+/', '', $tipoComprobante) ?: '0', 3, '0', STR_PAD_LEFT);

        return in_array($tipo, self::TIPOS_NOTA_CREDITO, true);
    }

    public static function codigoAlicuotaIvaSimpleDesdeLid(string $codigoLid): int
    {
        $codigo = str_pad(preg_replace('/\D+/', '', $codigoLid) ?: '3', 4, '0', STR_PAD_LEFT);

        return match ($codigo) {
            '0009' => 9,
            '0008' => 8,
            '0004' => 4,
            '0005' => 5,
            '0006' => 6,
            default => 3,
        };
    }

    public static function tipoComprobanteVentas(string $codigoBase, string $letra, ?string $abreviatura = null): string
    {
        // RMV / FBI / FSL: codigo ERP no numérico; informan como Factura B (006).
        if (self::esSinCaeInformable($abreviatura)) {
            return self::RMV_TIPO_COMPROBANTE;
        }

        $base = (int) preg_replace('/\D+/', '', $codigoBase);
        $offset = self::OFFSET_LETRA[strtoupper($letra)] ?? 0;

        return str_pad((string) ($base + $offset), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Tipo AFIP de compras con marca FCE MiPyME (es_fce / com_es_fce).
     * El ABM guarda codigoafip de FAC/ND/NC (001/002/003); FCE es flag aparte.
     * Misma regla que ventas: tipo ordinario + 200 → 201/202/203 (A), 206/207/208 (B), 211/… (C).
     */
    public static function tipoComprobanteCompras(
        string $codigoBase,
        string $letra,
        bool $esFce = false,
        ?string $abreviatura = null,
    ): string {
        return self::aplicarMarcaFce(
            self::tipoComprobanteVentas($codigoBase, $letra, $abreviatura),
            $esFce,
        );
    }

    /**
     * FAC/ND/NC (001–199) → FCE/NDE/NCE (201–399). No toca tipos ya FCE ni TurIVA (≥195 ordinario).
     */
    public static function aplicarMarcaFce(string $tipoComprobante, bool $esFce): string
    {
        $tipo = str_pad(preg_replace('/\D+/', '', $tipoComprobante) ?: '0', 3, '0', STR_PAD_LEFT);
        if (! $esFce) {
            return $tipo;
        }

        $n = (int) $tipo;
        // Ordinarios de compras/ventas (FAC/ND/NC A–C/M y derivados < 200). TurIVA 195–197 no son FCE.
        if ($n > 0 && $n < 195) {
            $n += 200;
        }

        return str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Internos que, sin CAE, usan desglose de Factura B en el armado del registro.
     * La población del Libro / IVA Simple ya no se filtra por CAE: manda el tilde
     * «Va al IVA ventas» (igual que el reporte IVA ventas).
     *
     * @return list<string>
     */
    public static function abreviaturasSinCaeInformables(): array
    {
        return [
            MaquinavendingRmvTipoSupport::ABREVIATURA,
            BingoFbiTipoSupport::ABREVIATURA,
            MaquinaFslTipoSupport::ABREVIATURA,
        ];
    }

    public static function esSinCaeInformable(?string $abreviatura): bool
    {
        return in_array(
            strtoupper(trim((string) $abreviatura)),
            self::abreviaturasSinCaeInformables(),
            true,
        );
    }

    public static function esRmv(?string $abreviatura): bool
    {
        return strtoupper(trim((string) $abreviatura)) === MaquinavendingRmvTipoSupport::ABREVIATURA;
    }

    public static function esFbiOFsl(?string $abreviatura): bool
    {
        $abrev = strtoupper(trim((string) $abreviatura));

        return $abrev === BingoFbiTipoSupport::ABREVIATURA
            || $abrev === MaquinaFslTipoSupport::ABREVIATURA;
    }

    /**
     * @return array{codigo_documento: string, numero_identificacion: string, nombre: string}
     */
    public static function compradorRmv(?string $nombre): array
    {
        $texto = trim((string) $nombre);

        return [
            'codigo_documento' => self::RMV_CODIGO_DOCUMENTO,
            'numero_identificacion' => self::RMV_NUMERO_IDENTIFICACION,
            'nombre' => $texto !== '' ? $texto : MaquinavendingRmvTipoSupport::NOMBRE_CLIENTE,
        ];
    }

    public static function letraDesdeCodigoVenta(string $codigoVenta): string
    {
        // Incluye Z (RMV / informe Z interno Anita p-vtagastro).
        if (preg_match('/\b([ABCEMTZ])\b/i', $codigoVenta, $m)) {
            return strtoupper($m[1]);
        }
        if (preg_match('/\s([ABCEMTZ])-/i', $codigoVenta, $m)) {
            return strtoupper($m[1]);
        }

        return 'B';
    }

    public static function esLetraTuriva(string $letra): bool
    {
        return strtoupper(trim($letra)) === 'T';
    }

    public static function esTipoTuriva(string $tipoComprobante): bool
    {
        $tipo = str_pad(preg_replace('/\D+/', '', $tipoComprobante) ?: '0', 3, '0', STR_PAD_LEFT);

        return in_array($tipo, self::TIPOS_TURIVA, true);
    }

    /** Tipo AFIP 066 — despacho de importación (Importaciones de Bienes). */
    public const TIPO_DESPACHO_IMPORTACION = '066';

    /**
     * Compra que debe salir como despacho 066 (no como Factura A).
     * Solo el flag del ABM (`tipotransaccion_compra.es_despacho_importacion`);
     * no se infiere por abreviatura (cada empresa nombra el tipo como quiera).
     */
    public static function esDespachoImportacion(?object $tipo): bool
    {
        if ($tipo === null) {
            return false;
        }

        return (bool) ($tipo->es_despacho_importacion ?? false);
    }

    /**
     * Factura / NC del exterior por importación de bienes.
     * Solo el flag del ABM (`tipotransaccion_compra.es_factura_importacion`).
     * ARCA no registra ese comprobante en COMPRAS_CBTE: informa el despacho 066.
     */
    public static function esFacturaImportacion(?object $tipo): bool
    {
        if ($tipo === null) {
            return false;
        }

        return (bool) ($tipo->es_factura_importacion ?? false);
    }

    public static function esTipoDespachoImportacion(string $tipoComprobante): bool
    {
        $tipo = str_pad(preg_replace('/\D+/', '', $tipoComprobante) ?: '0', 3, '0', STR_PAD_LEFT);

        return $tipo === self::TIPO_DESPACHO_IMPORTACION;
    }

    /** Normaliza número de despacho a 16 caracteres alfanuméricos (RG 4597). */
    public static function normalizarDespachoImportacion(?string $despacho): string
    {
        $valor = strtoupper(trim((string) $despacho));
        $valor = preg_replace('/\s+/', '', $valor) ?? '';
        if ($valor === '') {
            return '';
        }

        return substr($valor, 0, 16);
    }

    /** Código de venta ERP (ej. «FAC T 00128-00000155»). */
    public static function esCodigoVentaTuriva(string $codigoVenta): bool
    {
        return self::esLetraTuriva(self::letraDesdeCodigoVenta($codigoVenta));
    }

    public static function codigoMonedaAfip(?string $codigoMonedaErp, ?string $nombreMoneda = null): string
    {
        $codigo = strtoupper(trim((string) $codigoMonedaErp));
        $nombre = strtoupper(trim((string) $nombreMoneda));
        if ($codigo === 'PES' || $codigo === '1' || $codigo === 'ARS'
            || str_contains($nombre, 'PESO')) {
            return 'PES';
        }
        if ($codigo === 'DOL' || $codigo === '2' || $codigo === 'USD' || $codigo === 'U$S' || $codigo === 'U$D'
            || str_contains($nombre, 'DOL') || str_contains($nombre, 'DOLAR') || str_contains($nombre, 'DÓLAR')) {
            return 'DOL';
        }
        if (in_array($codigo, ['EUR', '060', '60', '3'], true) || str_contains($nombre, 'EURO')) {
            return '060';
        }

        return 'PES';
    }

    /**
     * Campo 18 RG 4597: 4 enteros + 6 decimales.
     * Con moneda PES ARCA exige tipo de cambio = 1 (error: "Tipo de cambio es debe ser 1").
     */
    public static function tipoCambioArca(string $codigoMoneda, float $cotizacion): float
    {
        if (strtoupper(trim($codigoMoneda)) === 'PES') {
            return 1.0;
        }

        $tasa = abs($cotizacion);

        return $tasa > 0.000001 ? $tasa : 1.0;
    }

    /**
     * El TXT de compras lleva importes ya convertidos a pesos (Anita concmov × cotización,
     * ERP en moneda local). Si se informa DOL + tipo de cambio, Portal «moneda original»
     * vuelve a multiplicar y el Libro IVA Compras muestra miles de millones.
     *
     * @param  array<string, mixed>  $cabecera
     * @return array<string, mixed>
     */
    public static function cabeceraImportesEnPesos(array $cabecera): array
    {
        $cabecera['codigo_moneda'] = 'PES';
        $cabecera['tipo_cambio'] = 1.0;

        return $cabecera;
    }

    /**
     * Comprobantes clase A (FAC/ND/NC/FCE A). El comprador no puede ser CF:
     * ARCA solo admite RI o monotributo.
     */
    public static function esComprobanteClaseA(?string $tipoComprobante = null, ?string $letra = null): bool
    {
        if ($letra !== null && strtoupper(trim($letra)) === 'A') {
            return true;
        }

        $tipo = str_pad(preg_replace('/\D+/', '', (string) $tipoComprobante) ?: '0', 3, '0', STR_PAD_LEFT);
        if ($tipo === '000' || in_array($tipo, self::TIPOS_TURIVA, true)) {
            return false;
        }

        $n = (int) $tipo;
        // 001-005 FAC/ND/NC/recibo/nota contado A; 201-205 FCE A.
        if (($n >= 1 && $n <= 5) || ($n >= 201 && $n <= 205)) {
            return true;
        }

        return false;
    }

    /**
     * Comprobantes clase B (FAC/ND/NC/FCE B, tique B). En ARCA el comprador
     * es siempre Consumidor Final / Exento / No alcanzado (nunca RI ni Monotributo).
     */
    public static function esComprobanteClaseB(?string $tipoComprobante = null, ?string $letra = null): bool
    {
        if ($letra !== null && strtoupper(trim($letra)) === 'B') {
            return true;
        }

        $tipo = str_pad(preg_replace('/\D+/', '', (string) $tipoComprobante) ?: '0', 3, '0', STR_PAD_LEFT);
        if ($tipo === '000' || in_array($tipo, self::TIPOS_TURIVA, true)) {
            return false;
        }

        $n = (int) $tipo;
        // 006-010 FAC/ND/NC/recibo/nota contado B; 082-083 tique factura B; 206-210 FCE B.
        if (($n >= 6 && $n <= 10) || $n === 82 || $n === 83 || ($n >= 206 && $n <= 210)) {
            return true;
        }

        return false;
    }

    /**
     * IVA simple — tipo de sujeto comprador (1=RI, 2=Monotributo, 3=CF/Exento/No alcanzado).
     * Si el comprobante es clase B, siempre va como CF/Exento (3), aunque el cliente
     * tenga condicioniva RI/Monotributo en el ERP.
     * Si el comprobante es clase A y la condición vino mal como CF, fuerza RI
     * (Crown: muchas FAC A quedan con condicioniva=Consumidor Final).
     */
    public static function tipoSujetoCompradorIvaSimple(
        ?string $codigoExternoCondicionIva,
        ?string $tipoComprobante = null,
        ?string $letra = null,
    ): int {
        if (self::esComprobanteClaseB($tipoComprobante, $letra)) {
            return 3;
        }

        $codigo = trim((string) $codigoExternoCondicionIva);
        if (in_array($codigo, ['6', '13'], true)) {
            return 2;
        }
        if (in_array($codigo, ['1', '11'], true)) {
            return 1;
        }
        if (self::esComprobanteClaseA($tipoComprobante, $letra)) {
            return 1;
        }

        return 3;
    }

    public static function importeCsvIvaSimple(float $valor, bool $ceroComoCero = false): string
    {
        if (abs($valor) < 0.00001) {
            return $ceroComoCero ? '0,00' : '';
        }

        return number_format($valor, 2, ',', '');
    }
}
