<?php

namespace App\Support\Caja\AnitaSync;

use App\Support\Anita\AnitaTextoSanitizer;
use App\Support\Compras\AnitaSync\Pagoproveedor\PagoproveedorAnitaCrownClaveSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\MonedaAnitaCodigoSupport;
use Illuminate\Support\Facades\Auth;

/**
 * Payloads che_ban / ventas para cobranza → Anita.
 *
 * Ferli no tiene columnas AGG de pago/auxpag/tesmov/climov/ctermae
 * (pag_emp_sueldos, pag_fecha_pago, pag_documento_id, axp_empresa, tesv_empresa, cliv_empresa, cter_empresa, …).
 * Crown: sin cliv_empresa en climov (y sin axp_empresa / tesv_empresa; ver helpers).
 * El Bierzo (Informix 4/dic/2026): pago sin vendedor/usuario/ult_act/sueldos/fecha_pago/documento;
 * sí pag_empresa + pag_transporte. Sin cliv_empresa / axp_empresa|concepto|cbu /
 * tesv_empresa|tesv_cod_mon / cter_empresa. IE/OPP reusan payloadPago vía
 * IngresoEgresoAnitaTesmovSupport::insertPago.
 * Usado por cobranza de caja, mostrador contado, IE y pago a proveedores.
 */
final class CobranzaAnitaCheBanEsquemaSupport
{
    /**
     * @param  array{
     *   codigoCliente:string,
     *   fecha:string,
     *   tipo:string,
     *   numeroRecibo:string|int,
     *   totalRecibo:float|string,
     *   cotizacion:float|string,
     *   leyenda:string,
     *   letra:string,
     *   puntoVenta:int|string,
     *   empresa:int|string
     * }  $ctx
     * @return array{campos:string,valores:string}
     */
    public static function payloadPago(array $ctx): array
    {
        $usuario = self::escSql((string) (Auth::user()->nombre ?? ''));
        $hoy = date('Ymd');
        $fecha = date('Ymd', strtotime((string) $ctx['fecha']));
        $tipo = substr((string) $ctx['tipo'], 0, 3);
        $cliente = self::padCliente($ctx['codigoCliente']);
        $leyenda = self::escSql((string) $ctx['leyenda']);

        if (EntornoEmpresaSupport::esFerli()) {
            return [
                'campos' => '
                    pag_pro,
                    pag_fecha,
                    pag_tipo,
                    pag_rec,
                    pag_trec,
                    pag_cotizacion,
                    pag_leyenda,
                    pag_entregado_a,
                    pag_letra,
                    pag_sucursal,
                    pag_mov_ext,
                    pag_cod_mon_me,
                    pag_cobrador,
                    pag_sucursal_p,
                    pag_recibo_p,
                    pag_sin_comision,
                    pag_empresa,
                    pag_legajo,
                    pag_tipo_vale,
                    pag_nro_vale,
                    pag_reintegro,
                    pag_adelanto,
                    pag_adelanto_util,
                    pag_devolucion,
                    pag_vale,
                    pag_vendedor,
                    pag_usuario,
                    pag_fecha_ult_act',
                'valores' => "
                    '".$cliente."',
                    '".$fecha."',
                    '".$tipo."',
                    '".$ctx['numeroRecibo']."',
                    '".$ctx['totalRecibo']."',
                    '".$ctx['cotizacion']."',
                    '".$leyenda."',
                    ' ',
                    '".$ctx['letra']."',
                    '".$ctx['puntoVenta']."',
                    ' ',
                    '0',
                    '0',
                    '0',
                    '0',
                    '0',
                    '".$ctx['empresa']."',
                    '0',
                    ' ',
                    '0',
                    '0',
                    '0',
                    '0',
                    '0',
                    '0',
                    '0',
                    '".$usuario."',
                    '".$hoy."'",
            ];
        }

        if (EntornoEmpresaSupport::esCrown()) {
            $empresa = (string) PagoproveedorAnitaCrownClaveSupport::empresaAnita();

            return [
                'campos' => '
                    pag_pro,
                    pag_fecha,
                    pag_tipo,
                    pag_rec,
                    pag_trec,
                    pag_cotizacion,
                    pag_leyenda,
                    pag_entregado_a,
                    pag_letra,
                    pag_sucursal,
                    pag_mov_ext,
                    pag_cod_mon_me,
                    pag_cobrador,
                    pag_sucursal_p,
                    pag_recibo_p,
                    pag_sin_comision,
                    pag_legajo,
                    pag_tipo_vale,
                    pag_nro_vale,
                    pag_vendedor,
                    pag_usuario,
                    pag_fecha_ult_act,
                    pag_empresa',
                'valores' => "
                    '".$cliente."',
                    '".$fecha."',
                    '".$tipo."',
                    '".$ctx['numeroRecibo']."',
                    '".$ctx['totalRecibo']."',
                    '".$ctx['cotizacion']."',
                    '".$leyenda."',
                    ' ',
                    '".$ctx['letra']."',
                    '".$ctx['puntoVenta']."',
                    ' ',
                    '0',
                    '0',
                    '0',
                    '0',
                    '0',
                    '0',
                    ' ',
                    '0',
                    '0',
                    '".$usuario."',
                    '".$hoy."',
                    '".$empresa."'",
            ];
        }

        // El Bierzo (verificado Informix 4/dic/2026): sin pag_vendedor/usuario/ult_act,
        // sin pag_emp_sueldos/fecha_pago/documento_id; sí pag_empresa + pag_transporte.
        if (EntornoEmpresaSupport::esElBierzo()) {
            return self::payloadPagoElBierzo($ctx, $cliente, $fecha, $tipo, $leyenda);
        }

        return [
            'campos' => '
                pag_pro,
                pag_fecha,
                pag_tipo,
                pag_rec,
                pag_trec,
                pag_cotizacion,
                pag_leyenda,
                pag_entregado_a,
                pag_letra,
                pag_sucursal,
                pag_mov_ext,
                pag_cod_mon_me,
                pag_cobrador,
                pag_sucursal_p,
                pag_recibo_p,
                pag_sin_comision,
                pag_emp_sueldos,
                pag_legajo,
                pag_tipo_vale,
                pag_nro_vale,
                pag_vendedor,
                pag_usuario,
                pag_fecha_ult_act,
                pag_empresa,
                pag_fecha_pago,
                pag_documento_id',
            'valores' => "
                '".$cliente."',
                '".$fecha."',
                '".$tipo."',
                '".$ctx['numeroRecibo']."',
                '".$ctx['totalRecibo']."',
                '".$ctx['cotizacion']."',
                '".$leyenda."',
                ' ',
                '".$ctx['letra']."',
                '".$ctx['puntoVenta']."',
                ' ',
                '0',
                '0',
                '0',
                '0',
                '0',
                '0',
                '0',
                ' ',
                '0',
                '0',
                '".$usuario."',
                '".$hoy."',
                '".$ctx['empresa']."',
                '0',
                '0'",
        ];
    }

    /**
     * Cabecera pago Anita El Bierzo (cobranza, IE y OPP).
     *
     * @param  array<string, mixed>  $ctx
     * @return array{campos:string,valores:string}
     */
    private static function payloadPagoElBierzo(array $ctx, string $cliente, string $fecha, string $tipo, string $leyenda): array
    {
        $entregado = self::escSql((string) ($ctx['entregadoA'] ?? ' '));
        if (trim($entregado) === '') {
            $entregado = ' ';
        }
        $movExt = self::escSql((string) ($ctx['movExt'] ?? ' '));
        if ($movExt === '') {
            $movExt = ' ';
        }
        $codMonMe = (string) ($ctx['codMonMe'] ?? '0');
        $tipoVale = self::escSql((string) ($ctx['tipoVale'] ?? ' '));
        if (trim($tipoVale) === '') {
            $tipoVale = ' ';
        }
        $nroVale = (int) ($ctx['nroVale'] ?? 0);
        $codigoTransporte = self::escSql((string) ($ctx['codigoTransporte'] ?? '0'));
        if ($codigoTransporte === '') {
            $codigoTransporte = '0';
        }

        return [
            'campos' => '
                pag_pro,
                pag_fecha,
                pag_tipo,
                pag_rec,
                pag_trec,
                pag_cotizacion,
                pag_leyenda,
                pag_entregado_a,
                pag_letra,
                pag_sucursal,
                pag_mov_ext,
                pag_cod_mon_me,
                pag_cobrador,
                pag_sucursal_p,
                pag_recibo_p,
                pag_sin_comision,
                pag_empresa,
                pag_legajo,
                pag_tipo_vale,
                pag_nro_vale,
                pag_transporte',
            'valores' => "
                '".$cliente."',
                '".$fecha."',
                '".$tipo."',
                '".$ctx['numeroRecibo']."',
                '".$ctx['totalRecibo']."',
                '".$ctx['cotizacion']."',
                '".$leyenda."',
                '".$entregado."',
                '".$ctx['letra']."',
                '".$ctx['puntoVenta']."',
                '".$movExt."',
                '".$codMonMe."',
                '0',
                '0',
                '0',
                '0',
                '".$ctx['empresa']."',
                '0',
                '".$tipoVale."',
                '".$nroVale."',
                '".$codigoTransporte."'",
        ];
    }

    /**
     * auxpag de medio de cobro (clave tctes por cuenta, p.ej. BNA/ED1) o cheque (CHT) / aplicación a factura.
     *
     * @param  array<string, mixed>  $ctx
     * @return array{campos:string,valores:string}
     */
    public static function payloadAuxpag(array $ctx): array
    {
        $cliente = self::padCliente((string) $ctx['codigoCliente']);
        $fecha = date('Ymd', strtotime((string) $ctx['fecha']));
        $tipo = substr((string) $ctx['tipo'], 0, 3);
        $banco = str_pad((string) ($ctx['banco'] ?? '0'), 8, '0', STR_PAD_LEFT);
        $monedaAnita = MonedaAnitaCodigoSupport::normalizar($ctx['monedaId'] ?? 1);

        $baseCampos = '
            axp_pro,
            axp_fecha,
            axp_rec,
            axp_tipo,
            axp_nro,
            axp_tipo_ap,
            axp_monto_ap,
            axp_cod_mon_co,
            axp_fecha_co,
            axp_banco,
            axp_letra_comp,
            axp_sucursal,
            axp_letra_cob,
            axp_sucursal_cob,
            axp_vendedor,
            axp_nro_interno';

        $baseValores = "
            '".$cliente."',
            '".$fecha."',
            '".$ctx['numeroRecibo']."',
            '".$tipo."',
            '".($ctx['nro'] ?? '0')."',
            '".($ctx['tipoAp'] ?? 'ATE')."',
            '".$ctx['monto']."',
            '".$monedaAnita."',
            '0',
            '".$banco."',
            '".($ctx['letraComp'] ?? ' ')."',
            '".($ctx['sucursal'] ?? '0')."',
            '".($ctx['letraCob'] ?? ($ctx['letra'] ?? ' '))."',
            '".($ctx['sucursalCob'] ?? ($ctx['puntoVenta'] ?? '0'))."',
            '".($ctx['vendedor'] ?? '0')."',
            '".($ctx['nroInterno'] ?? '0')."'";

        if (self::omitirEmpresaConceptoCbuEnAuxpag()) {
            return [
                'campos' => $baseCampos,
                'valores' => $baseValores,
            ];
        }

        return [
            'campos' => $baseCampos.',
            axp_empresa,
            axp_concepto,
            axp_cbu',
            'valores' => $baseValores.",
            '".($ctx['empresa'] ?? '0')."',
            '".($ctx['concepto'] ?? '0')."',
            '".($ctx['cbu'] ?? ' ')."' ",
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{campos:string,valores:string}
     */
    public static function payloadTesmov(array $ctx): array
    {
        $fecha = date('Ymd', strtotime((string) $ctx['fecha']));
        $tipo = substr((string) $ctx['tipo'], 0, 3);
        $cuenta = str_pad((string) $ctx['codigoCuenta'], 8, '0', STR_PAD_LEFT);
        $detalle = self::escSql((string) ($ctx['detalle'] ?? ''));
        $monedaAnita = MonedaAnitaCodigoSupport::normalizar($ctx['monedaId'] ?? 1);

        $baseCampos = '
            tesv_cuenta,
            tesv_fecha_mov,
            tesv_fecha_dev,
            tesv_tipo,
            tesv_letra,
            tesv_sucursal,
            tesv_nro,
            tesv_importe,
            tesv_cotizacion,
            tesv_desc_mov,
            tesv_conciliado,
            tesv_contrapartida';

        $baseValores = "
            '".$cuenta."',
            '".$fecha."',
            '".$fecha."',
            '".$tipo."',
            '".$ctx['letra']."',
            '".$ctx['puntoVenta']."',
            '".$ctx['numeroRecibo']."',
            '".$ctx['monto']."',
            '".$ctx['cotizacion']."',
            '".$detalle."',
            ' ',
            ' '";

        if (EntornoEmpresaSupport::esFerli() || EntornoEmpresaSupport::esElBierzo()) {
            return [
                'campos' => $baseCampos,
                'valores' => $baseValores,
            ];
        }

        if (EntornoEmpresaSupport::esCrown()) {
            return [
                'campos' => $baseCampos.',
            tesv_nro_conc,
            tesv_fecha_conc',
                'valores' => $baseValores.",
            '0',
            '0'",
            ];
        }

        return [
            'campos' => $baseCampos.',
            tesv_nro_conc,
            tesv_fecha_conc,
            tesv_empresa,
            tesv_cod_mon',
            'valores' => $baseValores.",
            '0',
            '0',
            '".$ctx['empresa']."',
            '".$monedaAnita."'",
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{campos:string,valores:string}
     */
    public static function payloadClimov(array $ctx): array
    {
        $cliente = self::padCliente((string) $ctx['codigoCliente']);
        $fecha = date('Ymd', strtotime((string) $ctx['fecha']));
        $tipo = substr((string) $ctx['tipo'], 0, 3);
        $monedaAnita = MonedaAnitaCodigoSupport::normalizar($ctx['monedaId'] ?? 1);

        $baseCampos = '
            cliv_cliente,
            cliv_tipo,
            cliv_letra,
            cliv_sucursal,
            cliv_nro,
            cliv_ref_tipo,
            cliv_ref_letra,
            cliv_ref_sucursal,
            cliv_ref_nro,
            cliv_fecha,
            cliv_fecha_vto,
            cliv_monto,
            cliv_cod_mon,
            cliv_cotizacion,
            cliv_nro_cuota,
            cliv_t_cobrado,
            cliv_fecha_cobro,
            cliv_cedio_a,
            cliv_estado';

        $baseValores = "
            '".$cliente."',
            '".$tipo."',
            '".$ctx['letra']."',
            '".$ctx['puntoVenta']."',
            '".$ctx['numeroRecibo']."',
            '".$ctx['tipoComprobante']."',
            '".$ctx['letraComprobante']."',
            '".$ctx['sucursalComprobante']."',
            '".$ctx['nroComprobante']."',
            '".$fecha."',
            '".$fecha."',
            '".$ctx['monto']."',
            '".$monedaAnita."',
            '".$ctx['cotizacion']."',
            '0',
            '0',
            '0',
            '0',
            'C'";

        if (self::omitirEmpresaEnClimov()) {
            return [
                'campos' => $baseCampos,
                'valores' => $baseValores,
            ];
        }

        return [
            'campos' => $baseCampos.',
            cliv_empresa',
            'valores' => $baseValores.",
            '".$ctx['empresa']."'",
        ];
    }

    /**
     * Anticipo sin aplicar: un climov COA abierto (cobrado 0, estado vacío).
     * Letra y sucursal son las del recibo de caja. El tipo COA es el que entra en la deuda.
     *
     * @param  array{
     *   codigoCliente:string,
     *   fecha:string,
     *   letra:string,
     *   puntoVenta:int|string,
     *   numero:int|string,
     *   monto:float|string,
     *   monedaId?:int|string,
     *   cotizacion?:float|string,
     *   empresa?:int|string
     * }  $ctx
     * @return array{campos:string,valores:string}
     */
    public static function payloadClimovAnticipo(array $ctx): array
    {
        $cliente = self::padCliente((string) $ctx['codigoCliente']);
        $fecha = date('Ymd', strtotime((string) $ctx['fecha']));
        $monedaAnita = MonedaAnitaCodigoSupport::normalizar($ctx['monedaId'] ?? 1);
        $cotizacion = (string) ($ctx['cotizacion'] ?? 1);
        if ($cotizacion === '' || (float) $cotizacion <= 0) {
            $cotizacion = '1';
        }

        $baseCampos = '
            cliv_cliente,
            cliv_tipo,
            cliv_letra,
            cliv_sucursal,
            cliv_nro,
            cliv_ref_tipo,
            cliv_ref_letra,
            cliv_ref_sucursal,
            cliv_ref_nro,
            cliv_fecha,
            cliv_fecha_vto,
            cliv_monto,
            cliv_cod_mon,
            cliv_cotizacion,
            cliv_nro_cuota,
            cliv_t_cobrado,
            cliv_fecha_cobro,
            cliv_cedio_a,
            cliv_estado';

        $baseValores = "
            '".$cliente."',
            'COA',
            '".$ctx['letra']."',
            '".$ctx['puntoVenta']."',
            '".$ctx['numero']."',
            ' ',
            ' ',
            '0',
            '0',
            '".$fecha."',
            '".$fecha."',
            '".$ctx['monto']."',
            '".$monedaAnita."',
            '".$cotizacion."',
            '0',
            '0',
            '0',
            '0',
            ''";

        if (self::omitirEmpresaEnClimov()) {
            return [
                'campos' => $baseCampos,
                'valores' => $baseValores,
            ];
        }

        return [
            'campos' => $baseCampos.',
            cliv_empresa',
            'valores' => $baseValores.",
            '".$ctx['empresa']."'",
        ];
    }

    /**
     * Ferli, Crown y El Bierzo: climov sin cliv_empresa (Informix 217 si se manda).
     * Alineado con ClienteCuentacorrienteAnitaImportFormatoSupport (empresa solo AGG).
     */
    public static function omitirEmpresaEnClimov(): bool
    {
        return EntornoEmpresaSupport::esFerli()
            || EntornoEmpresaSupport::esCrown()
            || EntornoEmpresaSupport::esElBierzo();
    }

    public static function omitirEmpresaEnCtermae(): bool
    {
        return EntornoEmpresaSupport::esFerli() || EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * El Bierzo: ctermae no tiene cter_nro_e_cheq (Informix 217).
     * El número del e-cheq queda en cter_nro_cheque y el instrumento en cter_interior = 3.
     */
    public static function omitirNroEcheqEnCtermae(): bool
    {
        return EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * Ferli / Crown / El Bierzo: sin axp_empresa / axp_concepto / axp_cbu.
     */
    public static function omitirEmpresaConceptoCbuEnAuxpag(): bool
    {
        return EntornoEmpresaSupport::esFerli()
            || EntornoEmpresaSupport::esCrown()
            || EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * Ferli: sin axp_empresa / axp_concepto / axp_cbu (ni tesv_empresa / tesv_cod_mon / …).
     * Usar también en IE/OPP (IngresoEgresoAnitaTesmovSupport).
     * El Bierzo no entra acá: sigue filtrando pag_empresa; auxpag/tesmov usan helpers propios.
     */
    public static function omitirColumnasEmpresaAggCheBan(): bool
    {
        return EntornoEmpresaSupport::esFerli();
    }

    /**
     * axp_empresa / tesv_empresa / tesv_cod_mon. Ferli, Crown y Bierzo no las tienen.
     * Crown sí tiene tesv_nro_conc y tesv_fecha_conc: eso no pasa por acá.
     */
    public static function incluirColumnaEmpresaCheBan(): bool
    {
        return ! self::omitirColumnasEmpresaAggCheBan()
            && ! EntornoEmpresaSupport::esCrown()
            && ! EntornoEmpresaSupport::esElBierzo();
    }

    /** Filtro AND para list/update/delete auxpag. Vacío sin axp_empresa. */
    public static function andFiltroEmpresaAuxpag(int $empresaAnita): string
    {
        if (self::omitirEmpresaConceptoCbuEnAuxpag() || $empresaAnita <= 0) {
            return '';
        }

        return ' AND axp_empresa = '.$empresaAnita;
    }

    /** Filtro AND para list/update/delete tesmov. Vacío sin tesv_empresa. */
    public static function andFiltroEmpresaTesmov(int $empresaAnita): string
    {
        if (
            self::omitirColumnasEmpresaAggCheBan()
            || EntornoEmpresaSupport::esCrown()
            || EntornoEmpresaSupport::esElBierzo()
            || $empresaAnita <= 0
        ) {
            return '';
        }

        return ' AND tesv_empresa = '.$empresaAnita;
    }

    /**
     * Filtro AND para list/update/delete pago.
     * Crown mono: Anita guarda pag_empresa=0 (no el código Sicore 1).
     * Filtrar por Sicore deja falsos "Sin pago Anita" con tesmov/ctamov OK.
     */
    public static function andFiltroEmpresaPago(int $empresaAnita): string
    {
        if (PagoproveedorAnitaCrownClaveSupport::aplica()) {
            return ' AND pag_empresa = '.PagoproveedorAnitaCrownClaveSupport::empresaAnita();
        }

        if (self::omitirColumnasEmpresaAggCheBan() || $empresaAnita <= 0) {
            return '';
        }

        return ' AND pag_empresa = '.$empresaAnita;
    }

    /**
     * Sufijo INSERT auxpag AGG (empresa/concepto/cbu). Vacío en Ferli.
     *
     * @return array{campos: string, valores: string}
     */
    public static function sufijoInsertAuxpagEmpresaConceptoCbu(
        int|string $empresa,
        int|string $concepto = 0,
        string $cbu = ' '
    ): array {
        if (self::omitirEmpresaConceptoCbuEnAuxpag()) {
            return ['campos' => '', 'valores' => ''];
        }

        $cbuEsc = self::escSql($cbu !== '' ? $cbu : ' ');

        return [
            'campos' => ',
                axp_empresa,
                axp_concepto,
                axp_cbu',
            'valores' => ",
                '".$empresa."',
                '".$concepto."',
                '".$cbuEsc."'",
        ];
    }

    /**
     * Sufijo INSERT tesmov AGG (nro/fecha conc + empresa + moneda). Vacío en Ferli.
     *
     * @return array{campos: string, valores: string}
     */
    public static function sufijoInsertTesmovEmpresaMoneda(
        int|string $empresa,
        int|string $monedaId
    ): array {
        if (self::omitirColumnasEmpresaAggCheBan() || EntornoEmpresaSupport::esElBierzo()) {
            return ['campos' => '', 'valores' => ''];
        }

        if (EntornoEmpresaSupport::esCrown()) {
            return [
                'campos' => ',
                tesv_nro_conc,
                tesv_fecha_conc',
                'valores' => ",
                '0',
                '0'",
            ];
        }

        return [
            'campos' => ',
                tesv_nro_conc,
                tesv_fecha_conc,
                tesv_empresa,
                tesv_cod_mon',
            'valores' => ",
                '0',
                '0',
                '".$empresa."',
                '".$monedaId."'",
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{campos:string,valores:string}
     */
    public static function payloadCtermae(array $ctx): array
    {
        $cliente = self::padCliente((string) $ctx['codigoCliente']);
        $entregadoPor = self::escSql((string) ($ctx['entregadoPor'] ?? ''));
        $nombreBanco = self::escSql((string) ($ctx['nombreBanco'] ?? ''));
        $monedaAnita = MonedaAnitaCodigoSupport::normalizar($ctx['monedaId'] ?? 1);

        $baseCampos = '
            cter_nro_interno,
            cter_fecha_cheque,
            cter_fecha_ingreso,
            cter_fecha_dep,
            cter_fecha_acreed,
            cter_fecha_baja,
            cter_nro_cheque,
            cter_importe,
            cter_cliente,
            cter_proveedor,
            cter_entregado_a,
            cter_nro_recibo,
            cter_nro_op,
            cter_banco_emision,
            cter_cuenta,
            cter_nro_boleta,
            cter_clearing,
            cter_entregado_por,
            cter_interior,
            cter_nro_caucion,
            cter_cod_mon,
            cter_cotizacion,
            cter_estado,
            cter_cedio_a,
            cter_nro_cesion,
            cter_sucursal_bco,
            cter_cod_pos_bco,
            cter_cta_libradora,
            cter_cod_banco,
            cter_cuit_emisor';

        $nroEcheq = trim((string) ($ctx['nroEcheq'] ?? ''));
        if ($nroEcheq === '') {
            $nroEcheq = ' ';
        }

        if (! self::omitirNroEcheqEnCtermae()) {
            $baseCampos .= ',
            cter_nro_e_cheq';
        }

        $baseValores = "
            '".$ctx['numeroInterno']."',
            '".date('Ymd', strtotime((string) $ctx['fechaCheque']))."',
            '".date('Ymd', strtotime((string) $ctx['fechaIngreso']))."',
            '0',
            '0',
            '0',
            '".$ctx['numeroCheque']."',
            '".$ctx['importe']."',
            '".$cliente."',
            '',
            '',
            '".$ctx['numeroRecibo']."',
            '0',
            '".$nombreBanco."',
            '',
            '0',
            '0',
            '".$entregadoPor."',
            '".($ctx['camara'] ?? '1')."',
            '0',
            '".$monedaAnita."',
            '".$ctx['cotizacion']."',
            ' ',
            '0',
            '0',
            '".($ctx['sucursalBanco'] ?? '0')."',
            '0',
            '".($ctx['cuentaLibradora'] ?? '0')."',
            '".($ctx['codigoBanco'] ?? '0')."',
            '".($ctx['cuit'] ?? '0')."'";

        if (! self::omitirNroEcheqEnCtermae()) {
            $baseValores .= ",
            '".self::escSql($nroEcheq)."'";
        }

        if (self::omitirEmpresaEnCtermae()) {
            return [
                'campos' => $baseCampos,
                'valores' => $baseValores,
            ];
        }

        return [
            'campos' => $baseCampos.',
            cter_empresa',
            'valores' => $baseValores.",
            '".($ctx['empresa'] ?? '0')."'",
        ];
    }

    private static function padCliente(string $codigo): string
    {
        return str_pad($codigo, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Informix cierra el literal con comilla simple. Un apóstrofe (D'AQUINO) se duplica.
     * addslashes deja D\'AQUINO y Anita responde error 201 de sintaxis.
     */
    private static function escSql(string $valor): string
    {
        $soloEspacios = trim($valor) === '';
        $texto = $soloEspacios ? $valor : AnitaTextoSanitizer::sanitizar($valor);

        return str_replace("'", "''", $texto);
    }
}
