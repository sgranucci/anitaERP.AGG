<?php

namespace App\Support\Compras\AnitaSync\AplicacionCuentacorriente;

use App\Support\Compras\AnitaSync\ComprobanteProveedor\PromovCuotaAnitaMapper;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\MonedaAnitaCodigoSupport;

/**
 * Fila promov de OP / OPA (crédito). Misma estructura que la cuota de factura.
 * Crown y Ferli: 18 columnas. AGG agrega prov_empresa y prov_*_marca.
 *
 * @phpstan-import-type Lado from AplicacionCuentacorrienteAnitaLadoSupport
 */
final class PromovPagoAnitaMapper
{
    public static function camposInsert(): string
    {
        return PromovCuotaAnitaMapper::camposInsert();
    }

    /**
     * @param  Lado  $lado
     */
    public static function valoresInsert(array $lado, float $monto, string $fechaYmd): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);
        $monto = abs($monto);
        $fecha = $e($fechaYmd, 8);
        if ($fecha === '') {
            $fecha = '0';
        }
        $codMon = MonedaAnitaCodigoSupport::normalizar($lado['cod_mon'] ?? '1');

        // Ferli y Crown: 18 columnas, sin prov_empresa ni *_marca.
        if (self::promovSinEmpresa()) {
            return "
            '".$e($lado['proveedor'], 6)."',
            '".$e($lado['tipo'], 3)."',
            '".$e($lado['letra'], 1)."',
            '".(int) $lado['sucursal']."',
            '".(int) $lado['numero']."',
            '   ',
            ' ',
            '0',
            '0',
            '".$fecha."',
            '".$fecha."',
            '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($monto)."',
            '".$codMon."',
            '".AplicacionCuentacorrienteAnitaLadoSupport::decimal((float) $lado['cotizacion'])."',
            '".(int) ($lado['nro_cuota'] ?? 0)."',
            '0',
            '0',
            '".(int) ($lado['nro_interno'] ?? 0)."'
        ";
        }

        return "
            '".$e($lado['proveedor'], 6)."',
            '".$e($lado['tipo'], 3)."',
            '".$e($lado['letra'], 1)."',
            '".(int) $lado['sucursal']."',
            '".(int) $lado['numero']."',
            '   ',
            ' ',
            '0',
            '0',
            '".$fecha."',
            '".$fecha."',
            '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($monto)."',
            '".$codMon."',
            '".AplicacionCuentacorrienteAnitaLadoSupport::decimal((float) $lado['cotizacion'])."',
            '".(int) ($lado['nro_cuota'] ?? 0)."',
            '0',
            '0',
            '".(int) ($lado['nro_interno'] ?? 0)."',
            '".(int) ($lado['empresa'] ?? 0)."',
            '0',
            '',
            ''
        ";
    }

    /**
     * Cabecera de OP en promov: un solo movimiento, monto = total del pago.
     * t_pagado queda en 0 (Anita nativo: el aplicado vive en aplmovp / t_pagado de las facturas).
     */
    public static function valoresUpdateCabecera(float $monto, string $codMon, float $cotizacion): string
    {
        $monto = abs($monto);
        $codMon = MonedaAnitaCodigoSupport::normalizar($codMon);
        $cotizacion = $cotizacion > 0 ? $cotizacion : 1.0;

        return "
            prov_monto = '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($monto)."',
            prov_cod_mon = '".$codMon."',
            prov_cotizacion = '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($cotizacion)."',
            prov_t_pagado = '0',
            prov_fecha_pago = '0',
            prov_ref_tipo = '   ',
            prov_ref_letra = ' ',
            prov_ref_sucursal = '0',
            prov_ref_nro = '0'
        ";
    }

    /**
     * APA: aplicación de anticipo en promov Anita.
     * El ERP ya no inserta APA (solo aplmovp factura←OPA + t_pagado).
     * Se conserva para tests / limpieza de sync viejo.
     *
     * @param  Lado  $opa
     */
    public static function valoresInsertApa(array $opa, int $nroApa, float $monto, string $fechaYmd): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);
        $montoTxt = AplicacionCuentacorrienteAnitaLadoSupport::decimal(abs($monto));
        $fecha = $e($fechaYmd, 8);
        if ($fecha === '') {
            $fecha = '0';
        }
        $codMon = MonedaAnitaCodigoSupport::normalizar($opa['cod_mon'] ?? '1');
        $cot = AplicacionCuentacorrienteAnitaLadoSupport::decimal((float) ($opa['cotizacion'] ?? 1));
        $comun = "
            '".$e($opa['proveedor'], 6)."',
            'APA',
            '".$e($opa['letra'], 1)."',
            '0',
            '".$nroApa."',
            '".$e($opa['tipo'], 3)."',
            '".$e($opa['letra'], 1)."',
            '".(int) $opa['sucursal']."',
            '".(int) $opa['numero']."',
            '".$fecha."',
            '0',
            '".$montoTxt."',
            '".$codMon."',
            '".$cot."',
            '0',
            '".$montoTxt."',
            '".$fecha."',
            '0'";

        if (self::promovSinEmpresa()) {
            return $comun;
        }

        return $comun.",
            '".(int) ($opa['empresa'] ?? 0)."',
            '0',
            '',
            ''
        ";
    }

    /**
     * promov de Ferli, Crown y El Bierzo no tiene prov_empresa ni prov_*_marca.
     */
    private static function promovSinEmpresa(): bool
    {
        return EntornoEmpresaSupport::esFerli()
            || EntornoEmpresaSupport::esCrown()
            || EntornoEmpresaSupport::esElBierzo();
    }
}
