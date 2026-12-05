<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: menú Compensación cliente-proveedor + config.
 * Operar: Enc-contaduría (Claudia), Op-administracion (Diego Fernandez).
 * Vínculos/config: + Enc-admin (Oscar).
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
    private const PERMISOS_OPERAR = [
        ['nombre' => 'Listar compensación cliente-proveedor', 'slug' => 'listar-compensacion-cliente-proveedor'],
        ['nombre' => 'Crear compensación cliente-proveedor', 'slug' => 'crear-compensacion-cliente-proveedor'],
        ['nombre' => 'Postear compensación cliente-proveedor', 'slug' => 'postear-compensacion-cliente-proveedor'],
        ['nombre' => 'Anular compensación cliente-proveedor', 'slug' => 'anular-compensacion-cliente-proveedor'],
        ['nombre' => 'Aprobar compensación cliente-proveedor', 'slug' => 'aprobar-compensacion-cliente-proveedor'],
        ['nombre' => 'Administrar vínculo compensación', 'slug' => 'administrar-vinculo-compensacion'],
    ];

    /** @var list<array{nombre:string,slug:string}> */
    private const PERMISOS_CONFIG = [
        ['nombre' => 'Editar configuración compensación', 'slug' => 'editar-configuracion-compensacion'],
        ['nombre' => 'Actualizar configuración compensación', 'slug' => 'actualizar-configuracion-compensacion'],
        ['nombre' => 'Configurar compensación cliente-proveedor', 'slug' => 'configurar-compensacion-cliente-proveedor'],
    ];

    /** Operar CMP: Claudia + Diego. */
    private const ROLES_OPERAR = [
        'administrador',
        'Enc-contaduría',
        'Op-administracion',
    ];

    /** Vínculos + config: + Oscar (Enc-admin). */
    private const ROLES_VINCULO_CONFIG = [
        'administrador',
        'Enc-contaduría',
        'Enc-admin',
        'Op-administracion',
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('menu') || ! Schema::hasTable('permiso')) {
            return;
        }

        $padreCajaId = (int) (DB::table('menu')->where('id', 104)->value('id')
            ?? DB::table('menu')->where('nombre', 'Módulo de Caja')->where(function ($q) {
                $q->where('menu_id', 0)->orWhereNull('menu_id');
            })->value('id')
            ?? 0);
        if ($padreCajaId <= 0) {
            return;
        }

        $menuOpId = $this->upsertMenu(self::MENU_URL, self::MENU_NOMBRE, $padreCajaId, 'fa-exchange-alt');
        $rolOperar = $this->resolverRolIds(self::ROLES_OPERAR);
        $rolVinculo = $this->resolverRolIds(self::ROLES_VINCULO_CONFIG);
        $this->reemplazarMenuRoles($menuOpId, $rolOperar);
        $this->asignarRolesMenu($padreCajaId, $rolOperar);

        foreach (self::PERMISOS_OPERAR as $permiso) {
            $this->upsertPermisoRol($permiso['slug'], $permiso['nombre'], $menuOpId, $rolVinculo);
        }
        // Operar sin vínculo: roles operar (sin Enc-admin en crear/postear si preferimos — Enc-admin queda en vínculo)
        foreach ([['slug' => 'listar-compensacion-cliente-proveedor'], ['slug' => 'crear-compensacion-cliente-proveedor'], ['slug' => 'postear-compensacion-cliente-proveedor'], ['slug' => 'anular-compensacion-cliente-proveedor'], ['slug' => 'aprobar-compensacion-cliente-proveedor']] as $p) {
            $this->asegurarPermisoRoles($p['slug'], $rolOperar);
        }
        $this->asegurarPermisoRoles('administrar-vinculo-compensacion', $rolVinculo);

        $grupoId = (int) (DB::table('menu')->where('url', self::GRUPO_URL)->value('id') ?? 0);
        if ($grupoId <= 0) {
            SuitecrmPermiso::flushCachePermisos();

            return;
        }
        $moduloCajaId = (int) (DB::table('menu')->where('url', self::MODULO_URL)->value('id') ?? 0);
        if ($moduloCajaId <= 0) {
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

        $menuCfgId = $this->upsertMenu(self::CONFIG_URL, self::CONFIG_NOMBRE, $moduloCajaId, 'fa-cog');
        $this->reemplazarMenuRoles($menuCfgId, $rolVinculo);
        $this->asignarRolesMenu($moduloCajaId, $rolVinculo);
        $this->asignarRolesMenu($grupoId, $rolVinculo);
        $configRootId = (int) (DB::table('menu')->where('nombre', 'Configuración')->where(function ($q) {
            $q->where('menu_id', 0)->orWhereNull('menu_id');
        })->value('id') ?? 0);
        if ($configRootId > 0) {
            $this->asignarRolesMenu($configRootId, $rolVinculo);
        }

        foreach (self::PERMISOS_CONFIG as $permiso) {
            $this->upsertPermisoRol($permiso['slug'], $permiso['nombre'], $menuCfgId, $rolVinculo);
        }

        // Atajo config solo administrador bajo módulo operativo
        $adminId = (int) (DB::table('rol')->where('nombre', 'administrador')->value('id') ?? 0);
        if ($adminId > 0) {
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
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        foreach ([self::MENU_URL, self::CONFIG_URL] as $url) {
            $ids = DB::table('menu')->where('url', $url)->pluck('id');
            foreach ($ids as $menuId) {
                $permisoIds = DB::table('permiso')->where('menu_id', $menuId)->pluck('id');
                if ($permisoIds->isNotEmpty()) {
                    DB::table('permiso_rol')->whereIn('permiso_id', $permisoIds)->delete();
                    DB::table('permiso')->whereIn('id', $permisoIds)->delete();
                }
                DB::table('menu_rol')->where('menu_id', $menuId)->delete();
                DB::table('menu')->where('id', $menuId)->delete();
            }
        }
        $slugs = array_merge(
            array_column(self::PERMISOS_OPERAR, 'slug'),
            array_column(self::PERMISOS_CONFIG, 'slug'),
        );
        foreach ($slugs as $slug) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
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
        $this->asegurarPermisoRoles($slug, $rolIds);
    }

    /** @param list<int> $rolIds */
    private function asegurarPermisoRoles(string $slug, array $rolIds): void
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($permisoId <= 0) {
            return;
        }
        foreach ($rolIds as $rolId) {
            if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                DB::table('permiso_rol')->insert(['permiso_id' => $permisoId, 'rol_id' => $rolId]);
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
