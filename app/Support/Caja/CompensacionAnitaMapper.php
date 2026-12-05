<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Caja\Compensacion;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportClaveSupport;
use App\Support\Compras\AnitaSync\AplicacionCuentacorriente\AplicacionCuentacorrienteAnitaLadoSupport;
use App\Support\Compras\AnitaSync\AplicacionCuentacorriente\PromovPagoAnitaMapper;
use App\Support\Configuracion\MonedaAnitaCodigoSupport;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use App\Support\Ventas\AnitaImport\ClienteCuentacorrienteAnitaImportClaveSupport;
use App\Support\Ventas\AnitaImport\ClienteCuentacorrienteAnitaImportFormatoSupport;

/**
 * Claves Anita del documento CMP (climov / promov cabecera).
 */
final class CompensacionAnitaMapper
{
    public const TIPO = 'CMP';

    public const LETRA = 'X';

    public const SUCURSAL = 0;

    /**
     * @return array{tipo:string,letra:string,sucursal:int,numero:int,nro_cuota:int,etiqueta:string,empresa:int,cod_mon:string,cotizacion:float,cliente:string}
     */
    public static function ladoCliente(Compensacion $cmp): array
    {
        $cmp->loadMissing(['cliente', 'moneda', 'empresa']);
        $perfil = ClienteCuentacorrienteAnitaImportFormatoSupport::perfil();
        $empresa = 0;
        if ($perfil['climov_tiene_empresa']) {
            $empresa = SicoreEmpresaAnitaSupport::codigoEmpresaAnita((int) $cmp->empresa_id);
            if ($empresa <= 0) {
                $empresa = (int) ($cmp->empresa->codigo ?? $cmp->empresa_id);
            }
        }
        $codMon = trim((string) ($cmp->moneda->codigo ?? ''));
        if ($codMon === '') {
            $codMon = (string) ((int) ($cmp->moneda_id ?? 1) ?: 1);
        }
        $cot = (float) ($cmp->cotizacion ?? 1);
        if ($cot <= 0) {
            $cot = 1.0;
        }
        $cliente = ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoAnita(
            (string) ($cmp->cliente->codigo ?? '')
        );
        $numero = (int) $cmp->numero;

        return [
            'tipo' => self::TIPO,
            'letra' => self::LETRA,
            'sucursal' => self::SUCURSAL,
            'numero' => $numero,
            'nro_cuota' => 1,
            'etiqueta' => ClienteCuentacorrienteAnitaImportClaveSupport::etiqueta(
                self::TIPO,
                self::LETRA,
                self::SUCURSAL,
                $numero
            ),
            'empresa' => $empresa,
            'cod_mon' => $codMon,
            'cotizacion' => $cot,
            'cliente' => $cliente,
        ];
    }

    /**
     * @return array{proveedor:string,tipo:string,letra:string,sucursal:int,numero:int,nro_interno:int,nro_cuota:int,empresa:int,etiqueta:string,cod_mon:string,cotizacion:float}
     */
    public static function ladoProveedor(Compensacion $cmp): array
    {
        $cmp->loadMissing(['proveedor', 'moneda', 'empresa']);
        $proveedor = ComprobanteProveedorAnitaImportClaveSupport::proveedorCodigoAnita(
            (string) ($cmp->proveedor->codigo ?? '')
        );
        $codMon = MonedaAnitaCodigoSupport::normalizar($cmp->moneda->codigo ?? $cmp->moneda_id ?? 1);
        $cot = (float) ($cmp->cotizacion ?? 1);
        if ($cot <= 0) {
            $cot = 1.0;
        }
        $numero = (int) $cmp->numero;

        return AplicacionCuentacorrienteAnitaLadoSupport::armar(
            $proveedor,
            self::TIPO,
            self::LETRA,
            self::SUCURSAL,
            $numero,
            0,
            0,
            (int) ($cmp->empresa->codigo ?? $cmp->empresa_id ?? 0),
            $codMon,
            $cot,
        );
    }

    /**
     * @param  array{cliente:string,tipo:string,letra:string,sucursal:int,numero:int,empresa:int,cod_mon:string,cotizacion:float}  $lado
     * @return array{campos:string,valores:string}
     */
    public static function payloadClimovCabecera(array $lado, float $monto, string $fechaYmd): array
    {
        $monto = abs($monto);
        $codMon = MonedaAnitaCodigoSupport::normalizar($lado['cod_mon'] ?? 1);
        $cliente = ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoAnita(
            (string) ($lado['cliente'] ?? '')
        );
        $e = static fn (string $v) => str_replace("'", "''", $v);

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
            '".$e($cliente)."',
            '".self::TIPO."',
            '".self::LETRA."',
            '".self::SUCURSAL."',
            '".(int) $lado['numero']."',
            '".self::TIPO."',
            '".self::LETRA."',
            '".self::SUCURSAL."',
            '".(int) $lado['numero']."',
            '".$e($fechaYmd)."',
            '".$e($fechaYmd)."',
            '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($monto)."',
            '".$e($codMon)."',
            '".AplicacionCuentacorrienteAnitaLadoSupport::decimal((float) $lado['cotizacion'])."',
            '1',
            '".AplicacionCuentacorrienteAnitaLadoSupport::decimal($monto)."',
            '".$e($fechaYmd)."',
            '0',
            'C'";

        $perfil = ClienteCuentacorrienteAnitaImportFormatoSupport::perfil();
        if (! $perfil['climov_tiene_empresa']) {
            return ['campos' => $baseCampos, 'valores' => $baseValores];
        }

        return [
            'campos' => $baseCampos.',
            cliv_empresa',
            'valores' => $baseValores.",
            '".(int) ($lado['empresa'] ?? 0)."'",
        ];
    }

    /**
     * @param  array{proveedor:string,tipo:string,letra:string,sucursal:int,numero:int,nro_interno:int,nro_cuota:int,empresa:int,cod_mon:string,cotizacion:float}  $lado
     */
    public static function payloadPromovCabecera(array $lado, float $monto, string $fechaYmd): array
    {
        return [
            'campos' => PromovPagoAnitaMapper::camposInsert(),
            'valores' => PromovPagoAnitaMapper::valoresInsert($lado, abs($monto), $fechaYmd),
        ];
    }

    /**
     * @param  array{tipo:string,letra:string,sucursal:int,numero:int,empresa?:int}  $lado
     */
    public static function whereClimov(array $lado, bool $conEmpresa): string
    {
        $e = static fn (string $v) => str_replace("'", "''", $v);
        $where = " WHERE 
            cliv_tipo     = '".$e((string) $lado['tipo'])."' AND
            cliv_letra    = '".$e((string) $lado['letra'])."' AND
            cliv_sucursal = '".(int) $lado['sucursal']."' AND
            cliv_nro      = '".(int) $lado['numero']."'";
        if ($conEmpresa && (int) ($lado['empresa'] ?? 0) > 0) {
            $where .= " AND cliv_empresa = '".(int) $lado['empresa']."'";
        }

        return $where;
    }

    /**
     * @param  array{proveedor:string,tipo:string,letra:string,sucursal:int,numero:int}  $lado
     */
    public static function wherePromov(array $lado): string
    {
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);

        return " WHERE 
            prov_proveedor = '".$e((string) $lado['proveedor'], 6)."' AND
            prov_tipo = '".$e((string) $lado['tipo'], 3)."' AND
            prov_letra = '".$e((string) $lado['letra'], 1)."' AND
            prov_sucursal = '".(int) $lado['sucursal']."' AND
            prov_nro = '".(int) $lado['numero']."'";
    }
}
