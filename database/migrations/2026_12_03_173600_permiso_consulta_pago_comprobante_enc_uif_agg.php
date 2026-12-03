<?php

use App\Support\Cache\PermisoCacheSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * AGG: Enc-Uif (Analia Redivo, Paula Trapani, Valeria Alegre) consulta factura y OPP
 * desde Documentos relacionados, acotado al CC de origen de la OC.
 * Mismo alcance que enc-Legales (Romina Velazquez / Jimena Gesualdo).
 */
return new class extends Migration
{
    private const ROL = 'Enc-Uif';

    private const PADRE_CUENTAS_A_PAGAR = 'Cuentas a pagar';

    /** @var list<array{slug: string, menu_url: string, padre: ?string}> */
    private const PERMISOS = [
        [
            'slug' => 'listar-pagoproveedor',
            'menu_url' => 'compras/pagoproveedor',
            'padre' => self::PADRE_CUENTAS_A_PAGAR,
        ],
        [
            'slug' => 'listar-comprobante-proveedor',
            'menu_url' => 'compras/comprobante-proveedor',
            'padre' => self::PADRE_CUENTAS_A_PAGAR,
        ],
        [
            'slug' => 'listar-ordencompra',
            'menu_url' => 'compras/ordencompra',
            'padre' => null,
        ],
        [
            'slug' => 'listar-ordencompra-centrocosto',
            'menu_url' => 'compras/ordencompra',
            'padre' => null,
        ],
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }

        $rolId = $this->resolverRolId();
        if ($rolId <= 0) {
            return;
        }

        foreach (self::PERMISOS as $item) {
            $menuId = $this->resolverMenuId($item['menu_url'], $item['padre']);
            if ($menuId > 0 && ! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
            }

            $permisoId = (int) (DB::table('permiso')->where('slug', $item['slug'])->value('id') ?? 0);
            if ($permisoId <= 0) {
                continue;
            }
            if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                DB::table('permiso_rol')->insert([
                    'permiso_id' => $permisoId,
                    'rol_id' => $rolId,
                ]);
            }
        }

        $this->invalidarCacheRol($rolId);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }

        $rolId = $this->resolverRolId();
        if ($rolId <= 0) {
            return;
        }

        foreach (self::PERMISOS as $item) {
            $menuId = $this->resolverMenuId($item['menu_url'], $item['padre']);
            if ($menuId > 0) {
                DB::table('menu_rol')
                    ->where('menu_id', $menuId)
                    ->where('rol_id', $rolId)
                    ->delete();
            }

            $permisoId = (int) (DB::table('permiso')->where('slug', $item['slug'])->value('id') ?? 0);
            if ($permisoId > 0) {
                DB::table('permiso_rol')
                    ->where('permiso_id', $permisoId)
                    ->where('rol_id', $rolId)
                    ->delete();
            }
        }

        $this->invalidarCacheRol($rolId);
    }

    private function resolverMenuId(string $url, ?string $padreNombre): int
    {
        if ($padreNombre !== null) {
            $padreId = (int) (DB::table('menu')
                ->where('nombre', $padreNombre)
                ->where('menu_id', 0)
                ->value('id') ?? 0);
            if ($padreId <= 0) {
                return 0;
            }

            return (int) (DB::table('menu')
                ->where('url', $url)
                ->where('menu_id', $padreId)
                ->value('id') ?? 0);
        }

        return (int) (DB::table('menu')->where('url', $url)->orderBy('id')->value('id') ?? 0);
    }

    private function invalidarCacheRol(int $rolId): void
    {
        SuitecrmPermiso::flushCachePermisos();
        PermisoCacheSupport::forgetRol($rolId);
    }

    private function resolverRolId(): int
    {
        $id = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($id > 0) {
            return $id;
        }

        return (int) (DB::table('rol')->where('nombre', 'like', 'Enc-Uif%')->orderBy('id')->value('id') ?? 0);
    }
};
