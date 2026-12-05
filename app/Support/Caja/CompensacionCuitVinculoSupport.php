<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Compras\Proveedor;
use App\Models\Ventas\Cliente;
use App\Support\Ventas\CuitFormatoValidacionSupport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sugiere pares cliente↔proveedor por CUIT normalizado (sin auto-activar).
 */
final class CompensacionCuitVinculoSupport
{
    /**
     * @return list<array{cliente_id:int,proveedor_id:int,cuit:string,cliente_codigo:?string,cliente_nombre:?string,proveedor_codigo:?string,proveedor_nombre:?string}>
     */
    public static function sugerirPares(int $empresaId, ?string $cuitFiltro = null, int $limit = 50): array
    {
        unset($empresaId); // el CUIT es global; el vínculo se crea por empresa al confirmar

        $digitosFiltro = CuitFormatoValidacionSupport::soloDigitos($cuitFiltro);
        $clientes = Cliente::query()
            ->select(['id', 'codigo', 'nombre', 'numerodocumento'])
            ->whereNotNull('numerodocumento')
            ->where('numerodocumento', '!=', '')
            ->when($digitosFiltro !== '', function ($q) use ($digitosFiltro) {
                $expr = SqlDialectSupport::textoOVacio(
                    "REPLACE(REPLACE(REPLACE(numerodocumento,'-',''),'.',''),' ','')"
                );
                // portable: filtrar en PHP si el dialect helper no expone REPLACE; usamos whereRaw seguro
                $q->whereRaw(
                    "REPLACE(REPLACE(REPLACE(COALESCE(numerodocumento,''),'-',''),'.',''),' ','') LIKE ?",
                    ['%'.$digitosFiltro.'%']
                );
            })
            ->limit(500)
            ->get();

        $porCuit = [];
        foreach ($clientes as $cli) {
            $cuit = CuitFormatoValidacionSupport::soloDigitos((string) $cli->numerodocumento);
            if (strlen($cuit) < 8) {
                continue;
            }
            $porCuit[$cuit]['clientes'][] = $cli;
        }

        $proveedores = Proveedor::query()
            ->select(['id', 'codigo', 'nombre', 'nroinscripcion'])
            ->whereNotNull('nroinscripcion')
            ->where('nroinscripcion', '!=', '')
            ->when($digitosFiltro !== '', function ($q) use ($digitosFiltro) {
                $q->whereRaw(
                    "REPLACE(REPLACE(REPLACE(COALESCE(nroinscripcion,''),'-',''),'.',''),' ','') LIKE ?",
                    ['%'.$digitosFiltro.'%']
                );
            })
            ->limit(500)
            ->get();

        foreach ($proveedores as $prov) {
            $cuit = CuitFormatoValidacionSupport::soloDigitos((string) $prov->nroinscripcion);
            if (strlen($cuit) < 8) {
                continue;
            }
            $porCuit[$cuit]['proveedores'][] = $prov;
        }

        $out = [];
        foreach ($porCuit as $cuit => $grupo) {
            $cls = $grupo['clientes'] ?? [];
            $prs = $grupo['proveedores'] ?? [];
            if ($cls === [] || $prs === []) {
                continue;
            }
            foreach ($cls as $cli) {
                foreach ($prs as $prov) {
                    $out[] = [
                        'cliente_id' => (int) $cli->id,
                        'proveedor_id' => (int) $prov->id,
                        'cuit' => $cuit,
                        'cliente_codigo' => $cli->codigo,
                        'cliente_nombre' => $cli->nombre,
                        'proveedor_codigo' => $prov->codigo ?? null,
                        'proveedor_nombre' => $prov->nombre,
                    ];
                    if (count($out) >= $limit) {
                        return $out;
                    }
                }
            }
        }

        return $out;
    }

    public static function cuitCliente(int $clienteId): string
    {
        $doc = (string) (Cliente::query()->whereKey($clienteId)->value('numerodocumento') ?? '');

        return CuitFormatoValidacionSupport::soloDigitos($doc);
    }

    public static function cuitProveedor(int $proveedorId): string
    {
        $doc = (string) (Proveedor::query()->whereKey($proveedorId)->value('nroinscripcion') ?? '');

        return CuitFormatoValidacionSupport::soloDigitos($doc);
    }

    /**
     * Pares ya vinculados en la empresa (para filtrar sugerencias).
     *
     * @return Collection<int, string> keys "clienteId:proveedorId"
     */
    public static function paresExistentes(int $empresaId): Collection
    {
        return DB::table('compensacion_vinculo')
            ->where('empresa_id', $empresaId)
            ->get(['cliente_id', 'proveedor_id'])
            ->map(static fn ($r) => ((int) $r->cliente_id).':'.((int) $r->proveedor_id));
    }
}
