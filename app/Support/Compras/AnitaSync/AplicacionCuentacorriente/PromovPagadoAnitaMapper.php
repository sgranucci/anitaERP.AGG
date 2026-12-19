<?php

namespace App\Support\Compras\AnitaSync\AplicacionCuentacorriente;

/**
 * Actualiza promov.prov_t_pagado (y referencia del último crédito aplicado).
 *
 * @phpstan-import-type Lado from AplicacionCuentacorrienteAnitaLadoSupport
 */
final class PromovPagadoAnitaMapper
{
    /**
     * @param  Lado  $lado
     */
    public static function whereCuota(array $lado): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);
        $where = ' WHERE prov_proveedor = \''.$e($lado['proveedor'], 6).'\''
            .' AND prov_tipo = \''.$e($lado['tipo'], 3).'\''
            .' AND prov_sucursal = \''.(int) $lado['sucursal'].'\''
            .' AND prov_nro = \''.(int) $lado['numero'].'\''
            .' AND prov_nro_cuota = \''.(int) $lado['nro_cuota'].'\' ';
        $letra = $e($lado['letra'], 1);
        if ($letra !== '' && $letra !== ' ') {
            $where .= ' AND prov_letra = \''.$letra.'\' ';
        }

        if ((int) ($lado['nro_interno'] ?? 0) > 0) {
            $where .= " AND prov_nro_interno = '".(int) $lado['nro_interno']."' ";
        }

        return $where;
    }

    /**
     * Cabeceras promov de un comprobante de pago, sin filtrar proveedor.
     * Sirve para detectar la fila que quedó cuando la OP cambió de proveedor o de tipo.
     */
    public static function whereCabecerasComprobante(
        string $tipo,
        int $sucursal,
        int $numero,
        ?int $empresa = null,
    ): string {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);
        $where = ' WHERE prov_tipo = \''.$e($tipo, 3).'\''
            .' AND prov_sucursal = \''.$sucursal.'\''
            .' AND prov_nro = \''.$numero.'\' ';
        if ($empresa !== null && $empresa > 0) {
            $where .= ' AND prov_empresa = '.$empresa.' ';
        }

        return $where;
    }

    /**
     * @param  Lado|null  $refCredito  último comprobante que aplicó; null limpia la referencia
     */
    public static function valoresUpdate(float $tPagado, string $fechaPagoYmd, ?array $refCredito): string
    {
        $pagado = round($tPagado, 4);
        if ($pagado < 0.0001) {
            return "
                prov_t_pagado = '0',
                prov_fecha_pago = '0',
                prov_ref_tipo = '   ',
                prov_ref_letra = ' ',
                prov_ref_sucursal = '0',
                prov_ref_nro = '0'
            ";
        }

        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);
        $refTipo = $refCredito ? $e((string) $refCredito['tipo'], 3) : '   ';
        $refLetra = $refCredito ? $e((string) $refCredito['letra'], 1) : ' ';
        $refSuc = $refCredito ? (int) $refCredito['sucursal'] : 0;
        $refNro = $refCredito ? (int) $refCredito['numero'] : 0;
        $fecha = $e($fechaPagoYmd, 8);
        if ($fecha === '' || $fecha === '0') {
            $fecha = '0';
        }

        return "
            prov_t_pagado = '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($pagado)."',
            prov_fecha_pago = '".$fecha."',
            prov_ref_tipo = '".$refTipo."',
            prov_ref_letra = '".$refLetra."',
            prov_ref_sucursal = '".$refSuc."',
            prov_ref_nro = '".$refNro."'
        ";
    }
}
