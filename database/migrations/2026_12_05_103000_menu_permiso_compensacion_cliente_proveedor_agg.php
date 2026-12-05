<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AGG: menú Compensación cliente-proveedor + config para roles de pagos y contables.
 */
return new class extends Migration
{
    private const MENU_URL = 'caja/compensacion';

    private const MENU_NOMBRE = 'Compensación cliente-proveedor';

    private const CONFIG_URL = 'caja/compensacion/configuracion';

    private const CONFIG_NOMBRE = 'Configuración de compensación';

    private const GRUPO_URL = '#configuracion-por-modulo';

    private const MODULO_URL = '#config-modulo-caja';

    /** @var list<array{nombre:string,slug:string}> */
    private const PERMISOS = [
        ['nombre' => 'Listar compensación cliente-proveedor', 'slug' => 'listar-compensacion-cliente-proveedor'],
        ['nombre' => 'Crear compensación cliente-proveedor', 'slug' => 'crear-compensacion-cliente-proveedor'],
        ['nombre' => 'Postear compensación cliente-proveedor', 'slug' => 'postear-compensacion-cliente-proveedor'],
        ['nombre' => 'Anular compensación cliente-proveedor', 'slug' => 'anular-compensacion-cliente-proveedor'],
        ['nombre' => 'Aprobar compensación cliente-proveedor', 'slug' => 'aprobar-compensacion-cliente-proveedor'],
        ['nombre' => 'Administrar vínculo compensación', 'slug' => 'administrar-vinculo-compensacion'],
        ['nombre' => 'Editar configuración compensación', 'slug' => 'editar-configuracion-compensacion'],
        ['nombre' => 'Actualizar configuración compensación', 'slug' => 'actualizar-configuracion-compensacion'],
        ['nombre' => 'Configurar compensación cliente-proveedor', 'slug' => 'configurar-compensacion-cliente-proveedor'],
    ];

    private const ROLES = [
        'administrador',
        'Enc-pagos',
        'Op-Pagos',
        'Enc-contaduría',
        'Op-contaduria',
        'Enc-admin',
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }
        if (! Schema::hasTable('menu') || ! Schema::hasTable('permiso')) {
            return;
        }

        $padreCajaId = (int) (DB::table('menu')->where('nombre', 'Módulo de Caja')->where(function ($q) {
            $q->where('menu_id', 0)->orWhereNull('menu_id');
        })->value('id') ?? 0);
        if ($padreCajaId <= 0) {
            return;
        }

        $rolIds = $this->resolverRolIds(self::ROLES);
        $menuOpId = $this->upsertMenu(self::MENU_URL, self::MENU_NOMBRE, $padreCajaId, 'fa-exchange-alt');
        $this->reemplazarMenuRoles($menuOpId, $rolIds);
        $this->asignarRolesMenu($padreCajaId, $rolIds);

        $grupoId = (int) (DB::table('menu')->where('url', self::GRUPO_URL)->value('id') ?? 0);
        $moduloCajaId = (int) (DB::table('menu')->where('url', self::MODULO_URL)->value('id') ?? 0);
        if ($grupoId > 0 && $moduloCajaId <= 0) {
            $moduloCajaId = (int) DB::table('menu')->insertGetId([
                'menu_id' => $grupoId,
                'nombre' => 'Caja',
                'url' => self::MODULO_URL,
                'orden' => $this->siguienteOrden($grupoId),
                'icono' => 'fa-building',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $menuCfgId = $menuOpId;
        if ($moduloCajaId > 0) {
            $menuCfgId = $this->upsertMenu(self::CONFIG_URL, self::CONFIG_NOMBRE, $moduloCajaId, 'fa-cog');
            $this->reemplazarMenuRoles($menuCfgId, $rolIds);
            $this->asignarRolesMenu($moduloCajaId, $rolIds);
            $this->asignarRolesMenu($grupoId, $rolIds);
            $configRootId = (int) (DB::table('menu')->where('nombre', 'Configuración')->where(function ($q) {
                $q->where('menu_id', 0)->orWhereNull('menu_id');
            })->value('id') ?? 0);
            if ($configRootId > 0) {
                $this->asignarRolesMenu($configRootId, $rolIds);
            }
        }

        foreach (self::PERMISOS as $permiso) {
            $menuId = str_contains($permiso['slug'], 'configuracion') || str_contains($permiso['slug'], 'configurar')
                ? $menuCfgId
                : $menuOpId;
            $this->upsertPermisoRol($permiso['slug'], $permiso['nombre'], $menuId, $rolIds);
        }

        $adminId = (int) (DB::table('rol')->where('nombre', 'administrador')->value('id') ?? 0);
        if ($adminId > 0 && $moduloCajaId > 0) {
            $atajoId = (int) (DB::table('menu')
                ->where('menu_id', $padreCajaId)
                ->where('url', self::CONFIG_URL)
                ->where('id', '!=', $menuCfgId)
                ->value('id') ?? 0);
            if ($atajoId <= 0) {
                $atajoId = (int) DB::table('menu')->insertGetId([
                    'menu_id' => $padreCajaId,
                    'nombre' => self::CONFIG_NOMBRE,
                    'url' => self::CONFIG_URL,
                    'orden' => $this->siguienteOrden($padreCajaId),
                    'icono' => 'fa-cog',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->reemplazarMenuRoles($atajoId, [$adminId]);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }
        foreach ([self::MENU_URL, self::CONFIG_URL] as $url) {
            foreach (DB::table('menu')->where('url', $url)->pluck('id') as $menuId) {
                $permisoIds = DB::table('permiso')->where('menu_id', $menuId)->pluck('id');
                if ($permisoIds->isNotEmpty()) {
                    DB::table('permiso_rol')->whereIn('permiso_id', $permisoIds)->delete();
                    DB::table('permiso')->whereIn('id', $permisoIds)->delete();
                }
                DB::table('menu_rol')->where('menu_id', $menuId)->delete();
                DB::table('menu')->where('id', $menuId)->delete();
            }
        }
        foreach (self::PERMISOS as $permiso) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $permiso['slug'])->value('id') ?? 0);
            if ($permisoId > 0) {
                DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
                DB::table('permiso')->where('id', $permisoId)->delete();
            }
        }
        SuitecrmPermiso::flushCachePermisos();
    }

    private function upsertMenu(string $url, string $nombre, int $padreId, string $icono): int
    {
        $id = (int) (DB::table('menu')->where('url', $url)->where('menu_id', $padreId)->value('id')
            ?? DB::table('menu')->where('url', $url)->orderBy('id')->value('id')
            ?? 0);
        if ($id > 0) {
            DB::table('menu')->where('id', $id)->update([
                'menu_id' => $padreId,
                'nombre' => $nombre,
                'icono' => $icono,
                'updated_at' => now(),
            ]);

            return $id;
        }

        return (int) DB::table('menu')->insertGetId([
            'menu_id' => $padreId,
            'nombre' => $nombre,
            'url' => $url,
            'orden' => $this->siguienteOrden($padreId),
            'icono' => $icono,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param list<int> $rolIds */
    private function upsertPermisoRol(string $slug, string $nombre, int $menuId, array $rolIds): void
    {
        $id = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($id <= 0) {
            $id = (int) DB::table('permiso')->insertGetId([
                'nombre' => $nombre,
                'slug' => $slug,
                'menu_id' => $menuId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('permiso')->where('id', $id)->update([
                'nombre' => $nombre,
                'menu_id' => $menuId,
                'updated_at' => now(),
            ]);
        }
        foreach ($rolIds as $rolId) {
            if (! DB::table('permiso_rol')->where('permiso_id', $id)->where('rol_id', $rolId)->exists()) {
                DB::table('permiso_rol')->insert(['permiso_id' => $id, 'rol_id' => $rolId]);
            }
        }
    }

    /** @param list<string> $nombres @return list<int> */
    private function resolverRolIds(array $nombres): array
    {
        return DB::table('rol')->whereIn('nombre', $nombres)->pluck('id')
            ->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
    }

    /** @param list<int> $rolIds */
    private function reemplazarMenuRoles(int $menuId, array $rolIds): void
    {
        DB::table('menu_rol')->where('menu_id', $menuId)->delete();
        foreach ($rolIds as $rolId) {
            DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
        }
    }

    /** @param list<int> $rolIds */
    private function asignarRolesMenu(int $menuId, array $rolIds): void
    {
        foreach ($rolIds as $rolId) {
            if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
            }
        }
    }

    private function siguienteOrden(int $padreId): int
    {
        return (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
    }
};
