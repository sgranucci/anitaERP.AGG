<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: menú Saldo Multicheque + Configuración IE (cuenta Multicheque).
 * Canónica config: Configuración → por módulo → Caja.
 * Atajo config bajo Módulo de Caja: solo administrador.
 */
return new class extends Migration
{
    private const MENU_SALDO_URL = 'caja/multicheque/saldo';

    private const MENU_SALDO_NOMBRE = 'Saldo Multicheque';

    private const CONFIG_URL = 'caja/ingresoegreso/configuracion';

    private const CONFIG_NOMBRE = 'Configuración de ingresos y egresos';

    private const GRUPO_URL = '#configuracion-por-modulo';

    private const MODULO_URL = '#config-modulo-caja';

    /** @var list<array{nombre:string,slug:string}> */
    private const PERMISOS_SALDO = [
        ['nombre' => 'Listar saldo Multicheque', 'slug' => 'listar-saldo-multicheque'],
    ];

    /** @var list<array{nombre:string,slug:string}> */
    private const PERMISOS_CONFIG = [
        ['nombre' => 'Editar configuración ingresos y egresos', 'slug' => 'editar-configuracion-ingresoegreso'],
        ['nombre' => 'Actualizar configuración ingresos y egresos', 'slug' => 'actualizar-configuracion-ingresoegreso'],
    ];

    private const ROLES = [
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

        $rolIds = $this->resolverRolIds(self::ROLES);

        $padreCajaId = (int) (DB::table('menu')->where('id', 104)->value('id')
            ?? DB::table('menu')->where('nombre', 'Módulo de Caja')->where(function ($q) {
                $q->where('menu_id', 0)->orWhereNull('menu_id');
            })->value('id')
            ?? 0);

        if ($padreCajaId > 0) {
            $menuSaldoId = $this->upsertMenu(
                self::MENU_SALDO_URL,
                self::MENU_SALDO_NOMBRE,
                $padreCajaId,
                'fa-balance-scale'
            );
            $this->reemplazarMenuRoles($menuSaldoId, $rolIds);
            $this->asignarRolesMenu($padreCajaId, $rolIds);
            foreach (self::PERMISOS_SALDO as $permiso) {
                $this->upsertPermisoRol($permiso['slug'], $permiso['nombre'], $menuSaldoId, $rolIds);
            }
        }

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
        $this->reemplazarMenuRoles($menuCfgId, $rolIds);
        $this->asignarRolesMenu($moduloCajaId, $rolIds);
        $this->asignarRolesMenu($grupoId, $rolIds);

        $configRootId = (int) (DB::table('menu')->where('nombre', 'Configuración')->where(function ($q) {
            $q->where('menu_id', 0)->orWhereNull('menu_id');
        })->value('id') ?? 0);
        if ($configRootId > 0) {
            $this->asignarRolesMenu($configRootId, $rolIds);
        }

        foreach (self::PERMISOS_CONFIG as $permiso) {
            $this->upsertPermisoRol($permiso['slug'], $permiso['nombre'], $menuCfgId, $rolIds);
        }

        $adminId = (int) (DB::table('rol')->where('nombre', 'administrador')->value('id') ?? 0);
        if ($adminId > 0 && $padreCajaId > 0) {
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

        $ids = DB::table('menu')->where('url', self::MENU_SALDO_URL)->pluck('id');
        foreach ($ids as $menuId) {
            $permisoIds = DB::table('permiso')->where('menu_id', $menuId)->pluck('id');
            if ($permisoIds->isNotEmpty()) {
                DB::table('permiso_rol')->whereIn('permiso_id', $permisoIds)->delete();
                DB::table('permiso')->whereIn('id', $permisoIds)->delete();
            }
            DB::table('menu_rol')->where('menu_id', $menuId)->delete();
            DB::table('menu')->where('id', $menuId)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function upsertMenu(string $url, string $nombre, int $padreId, string $icono): int
    {
        $menuId = (int) (DB::table('menu')->where('url', $url)->orderBy('id')->value('id') ?? 0);
        if ($menuId > 0) {
            DB::table('menu')->where('id', $menuId)->update([
                'menu_id' => $padreId,
                'nombre' => $nombre,
                'icono' => $icono,
                'updated_at' => now(),
            ]);

            return $menuId;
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

    /**
     * @param  list<int>  $rolIds
     */
    private function upsertPermisoRol(string $slug, string $nombre, int $menuId, array $rolIds): void
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($permisoId <= 0) {
            $permisoId = (int) DB::table('permiso')->insertGetId([
                'nombre' => $nombre,
                'slug' => $slug,
                'menu_id' => $menuId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('permiso')->where('id', $permisoId)->update([
                'nombre' => $nombre,
                'menu_id' => $menuId,
                'updated_at' => now(),
            ]);
        }

        foreach ($rolIds as $rolId) {
            if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                DB::table('permiso_rol')->insert(['permiso_id' => $permisoId, 'rol_id' => $rolId]);
            }
        }
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function reemplazarMenuRoles(int $menuId, array $rolIds): void
    {
        DB::table('menu_rol')->where('menu_id', $menuId)->delete();
        foreach ($rolIds as $rolId) {
            DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
        }
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function asignarRolesMenu(int $menuId, array $rolIds): void
    {
        foreach ($rolIds as $rolId) {
            if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
            }
        }
    }

    /**
     * @param  list<string>  $nombres
     * @return list<int>
     */
    private function resolverRolIds(array $nombres): array
    {
        return DB::table('rol')->whereIn('nombre', $nombres)->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function siguienteOrden(int $padreId): int
    {
        return (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
    }
};
