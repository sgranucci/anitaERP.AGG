<?php

namespace App\Support\Compras\AnitaSync\AplicacionCuentacorriente;

/**
 * Fila Anita aplmovp: aplvp_* = deuda (factura), aplvp_*_cob y aplvp_ref_* = crédito (OP/NC).
 *
 * En Anita nativo la referencia copia el comprobante que aplica (OPP/OPA/NC) y
 * aplvp_nro_interno es el de la factura. En OP aplvp_ref_interno va en 0.
 *
 * @phpstan-import-type Lado from AplicacionCuentacorrienteAnitaLadoSupport
 */
final class AplmovpAnitaMapper
{
    public static function camposInsert(): string
    {
        return '
            aplvp_proveedor,
            aplvp_tipo,
            aplvp_letra,
            aplvp_sucursal,
            aplvp_nro,
            aplvp_nro_cuota,
            aplvp_fecha,
            aplvp_monto,
            aplvp_tipo_cob,
            aplvp_letra_cob,
            aplvp_sucursal_cob,
            aplvp_nro_cob,
            aplvp_ref_tipo,
            aplvp_ref_letra,
            aplvp_ref_sucursal,
            aplvp_ref_nro,
            aplvp_nro_interno,
            aplvp_ref_interno,
            aplvp_cod_mon,
            aplvp_cotizacion
        ';
    }

    /**
     * @param  Lado  $deuda
     * @param  Lado  $credito
     */
    public static function valoresInsert(array $deuda, array $credito, string $fechaYmd, float $monto): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);

        return "
            '".$e($deuda['proveedor'], 6)."',
            '".$e($deuda['tipo'], 3)."',
            '".$e($deuda['letra'], 1)."',
            '".(int) $deuda['sucursal']."',
            '".(int) $deuda['numero']."',
            '".self::nroCuota($deuda)."',
            '".$e($fechaYmd, 8)."',
            '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($monto)."',
            '".$e($credito['tipo'], 3)."',
            '".$e($credito['letra'], 1)."',
            '".(int) $credito['sucursal']."',
            '".(int) $credito['numero']."',
            '".$e($credito['tipo'], 3)."',
            '".$e($credito['letra'], 1)."',
            '".(int) $credito['sucursal']."',
            '".(int) $credito['numero']."',
            '".(int) ($deuda['nro_interno'] ?? 0)."',
            '".(int) ($credito['nro_interno'] ?? 0)."',
            '".self::codMon($deuda)."',
            '".self::cotizacion($deuda)."'
        ";
    }

    /**
     * @param  Lado  $deuda
     * @param  Lado  $credito
     */
    public static function valoresUpdate(array $deuda, array $credito): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);

        return "
            aplvp_nro_cuota = '".self::nroCuota($deuda)."',
            aplvp_tipo_cob = '".$e($credito['tipo'], 3)."',
            aplvp_letra_cob = '".$e($credito['letra'], 1)."',
            aplvp_sucursal_cob = '".(int) $credito['sucursal']."',
            aplvp_nro_cob = '".(int) $credito['numero']."',
            aplvp_ref_tipo = '".$e($credito['tipo'], 3)."',
            aplvp_ref_letra = '".$e($credito['letra'], 1)."',
            aplvp_ref_sucursal = '".(int) $credito['sucursal']."',
            aplvp_ref_nro = '".(int) $credito['numero']."',
            aplvp_nro_interno = '".(int) ($deuda['nro_interno'] ?? 0)."',
            aplvp_ref_interno = '".(int) ($credito['nro_interno'] ?? 0)."',
            aplvp_cod_mon = '".self::codMon($deuda)."',
            aplvp_cotizacion = '".self::cotizacion($deuda)."'
        ";
    }

    /**
     * @param  Lado  $deuda
     */
    public static function nroCuota(array $deuda): int
    {
        // OPA en Anita vive en cuota 0. No subirla a 1: l-deudapro
        // junta aplmovp con promov.prov_nro_cuota y deja la OPA “impaga”.
        if (! array_key_exists('nro_cuota', $deuda)) {
            return 1;
        }
        $cuota = (int) $deuda['nro_cuota'];

        return $cuota < 0 ? 1 : $cuota;
    }

    /**
     * @param  Lado  $deuda
     */
    public static function codMon(array $deuda): string
    {
        $codigo = trim((string) ($deuda['cod_mon'] ?? ''));
        if ($codigo !== '' && ctype_digit($codigo)) {
            return AplicacionCuentacorrienteAnitaLadoSupport::esc($codigo, 3);
        }

        return \App\Support\Configuracion\MonedaAnitaCodigoSupport::normalizar(
            $codigo !== '' ? $codigo : '1'
        );
    }

    /**
     * @param  Lado  $deuda
     */
    public static function cotizacion(array $deuda): string
    {
        $cot = (float) ($deuda['cotizacion'] ?? 1);

        return AplicacionCuentacorrienteAnitaLadoSupport::decimal($cot > 0 ? $cot : 1.0);
    }

    /**
     * @param  Lado  $deuda
     * @param  Lado  $credito
     */
    public static function wherePar(array $deuda, array $credito, string $fechaYmd): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);

        return " WHERE aplvp_proveedor = '".$e($deuda['proveedor'], 6)."'
            AND aplvp_tipo = '".$e($deuda['tipo'], 3)."'
            AND aplvp_letra = '".$e($deuda['letra'], 1)."'
            AND aplvp_sucursal = '".(int) $deuda['sucursal']."'
            AND aplvp_nro = '".(int) $deuda['numero']."'
            AND aplvp_fecha = '".$e($fechaYmd, 8)."'
            AND aplvp_tipo_cob = '".$e($credito['tipo'], 3)."'
            AND aplvp_letra_cob = '".$e($credito['letra'], 1)."'
            AND aplvp_sucursal_cob = '".(int) $credito['sucursal']."'
            AND aplvp_nro_cob = '".(int) $credito['numero']."' ";
    }

    /**
     * Todas las filas aplmovp de un comprobante: como deuda (aplvp_*) o como crédito (aplvp_*_cob).
     * Sirve para recalcular promov.prov_t_pagado = SUM(aplvp_monto).
     *
     * @param  Lado  $lado
     */
    public static function whereDocumento(array $lado): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);
        $prov = $e($lado['proveedor'], 6);
        $tipo = $e($lado['tipo'], 3);
        $letra = $e($lado['letra'], 1);
        $suc = (int) $lado['sucursal'];
        $nro = (int) $lado['numero'];
        // OPA guarda la aplicación propia en cuota 0. No subirla a 1.
        $cuota = (int) ($lado['nro_cuota'] ?? 1);
        if ($cuota < 0) {
            $cuota = 1;
        }

        return " WHERE aplvp_proveedor = '".$prov."'
            AND (
                (aplvp_tipo = '".$tipo."'
                    AND aplvp_letra = '".$letra."'
                    AND aplvp_sucursal = '".$suc."'
                    AND aplvp_nro = '".$nro."'
                    AND aplvp_nro_cuota = '".$cuota."')
                OR
                (aplvp_tipo_cob = '".$tipo."'
                    AND aplvp_letra_cob = '".$letra."'
                    AND aplvp_sucursal_cob = '".$suc."'
                    AND aplvp_nro_cob = '".$nro."')
            ) ";
    }

    /**
     * Aplicación propia del crédito: la OPA (ref APA) o la nota de crédito (ref ANC)
     * contra sí misma. Sin esta fila el listado de deuda sigue mostrando el crédito.
     *
     * @param  Lado  $credito
     */
    public static function valoresInsertPropia(
        array $credito,
        string $refTipo,
        int $refSucursal,
        int $refNro,
        string $fechaYmd,
        float $monto,
    ): string {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);
        $cuota = (int) ($credito['nro_cuota'] ?? 0);
        if ($cuota < 0) {
            $cuota = 0;
        }
        $interno = (int) ($credito['nro_interno'] ?? 0);
        $refTipo = $e($refTipo, 3);

        return "
            '".$e($credito['proveedor'], 6)."',
            '".$e($credito['tipo'], 3)."',
            '".$e($credito['letra'], 1)."',
            '".(int) $credito['sucursal']."',
            '".(int) $credito['numero']."',
            '".$cuota."',
            '".$e($fechaYmd, 8)."',
            '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($monto)."',
            '".$e($credito['tipo'], 3)."',
            '".$e($credito['letra'], 1)."',
            '".(int) $credito['sucursal']."',
            '".(int) $credito['numero']."',
            '".$refTipo."',
            '".$e($credito['letra'], 1)."',
            '".$refSucursal."',
            '".$refNro."',
            '".$interno."',
            '".$interno."',
            '".self::codMon($credito)."',
            '".self::cotizacion($credito)."'
        ";
    }

    /**
     * @param  Lado  $credito
     */
    public static function wherePropia(array $credito, string $refTipo, string $fechaYmd, float $monto): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);
        $cuota = (int) ($credito['nro_cuota'] ?? 0);
        if ($cuota < 0) {
            $cuota = 0;
        }

        return " WHERE aplvp_proveedor = '".$e($credito['proveedor'], 6)."'
            AND aplvp_tipo = '".$e($credito['tipo'], 3)."'
            AND aplvp_letra = '".$e($credito['letra'], 1)."'
            AND aplvp_sucursal = '".(int) $credito['sucursal']."'
            AND aplvp_nro = '".(int) $credito['numero']."'
            AND aplvp_nro_cuota = '".$cuota."'
            AND aplvp_fecha = '".$e($fechaYmd, 8)."'
            AND aplvp_tipo_cob = '".$e($credito['tipo'], 3)."'
            AND aplvp_nro_cob = '".(int) $credito['numero']."'
            AND aplvp_ref_tipo = '".$e($refTipo, 3)."'
            AND aplvp_monto = '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($monto)."' ";
    }

    /**
     * @param  Lado  $deuda
     * @param  Lado  $credito
     */
    public static function whereFila(array $deuda, array $credito, string $fechaYmd, float $monto): string
    {
        return self::wherePar($deuda, $credito, $fechaYmd)
            ." AND aplvp_monto = '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($monto)."' ";
    }

    /**
     * Aplicaciones en las que este pago es el crédito, de un proveedor distinto al actual.
     *
     * @param  Lado  $credito
     */
    public static function whereCreditoDeOtroProveedor(array $credito): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);

        return " WHERE aplvp_tipo_cob = '".$e($credito['tipo'], 3)."'
            AND aplvp_sucursal_cob = '".(int) $credito['sucursal']."'
            AND aplvp_nro_cob = '".(int) $credito['numero']."'
            AND aplvp_proveedor <> '".$e($credito['proveedor'], 6)."' ";
    }
}
