<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\ApiAnita;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Stock\RecepcionProveedorAnitaReferenciaSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Facturas importadas de Anita que debitan anticipos y quedaron sin ordencompra_id en el ERP.
 * La OC sale de aplicped (Anita) y el importe del asiento del ERP.
 * Casos: OC 223750 (CP 33963) y OC 223520 (CP 31202).
 *
 * Solo se toman comprobantes que existen en el ERP: los que viven únicamente en Anita son
 * anteriores a la importación y sus COM o notas de crédito tampoco están en el ERP.
 */
final class AnticipoFacturaSinOcAnitaSupport
{
    /** @var list<string> */
    private const CLAVES_ANTICIPO = [
        CuentaAutomaticaClaves::RECEPCION_FACTURA_ANTICIPADA,
        CuentaAutomaticaClaves::RECEPCION_ANTICIPO_BIENES_USO,
        CuentaAutomaticaClaves::RECEPCION_PROVEEDORES_INTANGIBLE,
    ];

    /** @return list<int> Cuentas de anticipo que cancela una COM. */
    public static function cuentasAnticipo(int $empresaId): array
    {
        $ids = [];
        foreach (self::CLAVES_ANTICIPO as $clave) {
            $id = (int) (CuentaAutomaticaResolver::resolverId($empresaId, $clave) ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * @param  list<int>  $cuentaIds
     * @return list<array{id: int, asiento_id: int, proveedor_id: int, fecha: string, tipo: string, letra: string, sucursal: int, nro: int, proveedor_anita: string}>
     */
    public static function candidatas(int $empresaId, array $cuentaIds, ?int $proveedorId = null): array
    {
        if ($empresaId <= 0 || $cuentaIds === []) {
            return [];
        }

        $query = DB::table('asiento_movimiento as m')
            ->join('comprobante_proveedor as cp', 'cp.asiento_id', '=', 'm.asiento_id')
            ->join('tipotransaccion_compra as tt', 'tt.id', '=', 'cp.tipotransaccion_compra_id')
            ->join('proveedor as p', 'p.id', '=', 'cp.proveedor_id')
            ->whereIn('m.cuentacontable_id', $cuentaIds)
            ->where('cp.empresa_id', $empresaId)
            ->whereNull('cp.ordencompra_id')
            ->where('cp.estado', ComprobanteProveedorEstados::CONTABILIZADO)
            ->where('cp.origen_entrada', ComprobanteProveedorOrigenEntrada::ANITA_IMPORT);
        if ($proveedorId !== null) {
            $query->where('cp.proveedor_id', $proveedorId);
        }

        $filas = $query->distinct()->get([
            'cp.id', 'cp.asiento_id', 'cp.proveedor_id', 'cp.fechaiva', 'cp.fechacomprobante',
            'tt.abreviatura', 'cp.letra', 'cp.sucursal', 'cp.numerocomprobante', 'p.codigo',
        ]);

        $out = [];
        foreach ($filas as $fila) {
            $out[] = [
                'id' => (int) $fila->id,
                'asiento_id' => (int) $fila->asiento_id,
                'proveedor_id' => (int) $fila->proveedor_id,
                'fecha' => substr((string) ($fila->fechaiva ?: $fila->fechacomprobante), 0, 10),
                'tipo' => strtoupper(trim((string) $fila->abreviatura)),
                'letra' => strtoupper(trim((string) $fila->letra)),
                'sucursal' => (int) $fila->sucursal,
                'nro' => (int) $fila->numerocomprobante,
                'proveedor_anita' => RecepcionProveedorAnitaReferenciaSupport::proveedorAnita6($fila->codigo ?? '0'),
            ];
        }

        return $out;
    }

    /**
     * Facturas sin OC del proveedor que aplicped asigna solo a esta OC.
     *
     * @param  list<int>  $cuentaIds
     * @return list<array<string, mixed>>
     */
    public static function deOrden(int $empresaId, int $proveedorId, int $numeroOc, array $cuentaIds): array
    {
        if ($proveedorId <= 0 || $numeroOc <= 0) {
            return [];
        }
        $candidatas = self::candidatas($empresaId, $cuentaIds, $proveedorId);
        if ($candidatas === []) {
            return [];
        }

        return self::porOrden($candidatas)['por_oc'][$numeroOc] ?? [];
    }

    /**
     * @param  list<array<string, mixed>>  $candidatas
     * @return array{por_oc: array<int, list<array<string, mixed>>>, error: ?string}
     */
    public static function porOrden(array $candidatas): array
    {
        if ($candidatas === []) {
            return ['por_oc' => [], 'error' => null];
        }

        $cfg = config('recepcion_proveedor.anita');
        $filas = [];
        try {
            foreach (array_chunk($candidatas, 50) as $lote) {
                $condiciones = array_map(static fn (array $c): string => sprintf(
                    "(aplp_proveedor='%s' and aplp_letra='%s' and aplp_sucursal=%d and aplp_nro=%d)",
                    addslashes((string) $c['proveedor_anita']),
                    addslashes((string) $c['letra']),
                    (int) $c['sucursal'],
                    (int) $c['nro'],
                ), $lote);
                $respuesta = ApiAnita::parsearRespuestaLista((new ApiAnita)->apiCall([
                    'acc' => 'list',
                    'sistema' => $cfg['sistema_compras'],
                    'tabla' => $cfg['tablas']['aplicacion_oc'],
                    'campos' => 'aplp_proveedor, aplp_tipo, aplp_letra, aplp_sucursal, aplp_nro, aplp_ref_nro',
                    'whereArmado' => " WHERE aplp_ref_tipo='{$cfg['oc_tipo']}' and aplp_ref_letra='{$cfg['oc_letra']}'"
                        ." and aplp_ref_sucursal={$cfg['oc_sucursal']} and aplp_tipo<>'{$cfg['recepcion_tipo']}'"
                        .' and ('.implode(' or ', array_unique($condiciones)).')',
                ]));
                if ($respuesta['error_lectura'] !== null) {
                    throw new \RuntimeException($respuesta['error_lectura']);
                }
                array_push($filas, ...$respuesta['filas']);
            }
        } catch (\Throwable $e) {
            Log::warning('anticipo_factura_sin_oc.lectura_anita_fallo', ['error' => $e->getMessage()]);

            return ['por_oc' => [], 'error' => $e->getMessage()];
        }

        return ['por_oc' => self::asignar($candidatas, $filas), 'error' => null];
    }

    /**
     * Una factura aplicada a varias OC no se asigna: no hay forma de repartir su anticipo.
     *
     * @param  list<array<string, mixed>>  $candidatas
     * @param  list<object>  $aplicaciones
     * @return array<int, list<array<string, mixed>>>
     */
    public static function asignar(array $candidatas, array $aplicaciones): array
    {
        $ocsPorDoc = [];
        foreach ($aplicaciones as $fila) {
            $numeroOc = (int) ($fila->aplp_ref_nro ?? 0);
            if ($numeroOc <= 0) {
                continue;
            }
            $clave = self::clave(
                (string) ($fila->aplp_proveedor ?? ''),
                (string) ($fila->aplp_tipo ?? ''),
                (string) ($fila->aplp_letra ?? ''),
                (int) ($fila->aplp_sucursal ?? 0),
                (int) ($fila->aplp_nro ?? 0),
            );
            $ocsPorDoc[$clave][$numeroOc] = $numeroOc;
        }

        $out = [];
        foreach ($candidatas as $c) {
            $ocs = $ocsPorDoc[self::clave(
                (string) $c['proveedor_anita'],
                (string) $c['tipo'],
                (string) $c['letra'],
                (int) $c['sucursal'],
                (int) $c['nro'],
            )] ?? [];
            if (count($ocs) === 1) {
                $out[(int) reset($ocs)][] = $c;
            }
        }

        return $out;
    }

    private static function clave(string $proveedor, string $tipo, string $letra, int $sucursal, int $nro): string
    {
        return RecepcionProveedorAnitaReferenciaSupport::proveedorAnita6(trim($proveedor))
            .'|'.strtoupper(trim($tipo)).'|'.strtoupper(trim($letra)).'|'.$sucursal.'|'.$nro;
    }
}
