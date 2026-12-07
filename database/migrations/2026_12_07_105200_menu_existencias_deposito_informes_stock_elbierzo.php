<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El Bierzo: el permiso listar-reporte-existencias-deposito quedó en Despacho
 * (y Enc-calidad) sin fila de menú. Informes de stock se veía vacío.
 */
return new class extends Migration
{
    private const MENU_URL = 'stock/informes-de-stock/existencias-por-deposito';

    private const PERMISO_SLUG = 'listar-reporte-existencias-deposito';

    private const MENU_NOMBRE = 'Existencias por depósito';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $padreId = $this->resolverInformesStockId();
        if ($padreId <= 0) {
            return;
        }

        $orden = (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
        $menuId = $this->upsertMenu($padreId, $orden);
        $permisoId = $this->vincularPermiso($menuId);
        $rolIds = $this->resolverRolIds($permisoId);

        foreach ($rolIds as $rolId) {
            $this->asignarMenu($menuId, $rolId);
            $this->asignarMenu($padreId, $rolId);
        }

        $this->propagarPadres($padreId, $rolIds);
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($menuId > 0) {
            DB::table('menu_rol')->where('menu_id', $menuId)->delete();
            DB::table('permiso')->where('slug', self::PERMISO_SLUG)->where('menu_id', $menuId)->update([
                'menu_id' => null,
                'updated_at' => now(),
            ]);
            DB::table('menu')->where('id', $menuId)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function resolverInformesStockId(): int
    {
        $stockId = (int) (DB::table('menu')
            ->where('url', '#')
            ->where('nombre', 'Módulo de Stock')
            ->orderBy('id')
            ->value('id') ?? 0);

        if ($stockId <= 0) {
            return 0;
        }

        $informesId = (int) (DB::table('menu')
            ->where('menu_id', $stockId)
            ->where('url', '#')
            ->whereIn('nombre', ['Informes de stock', 'Reportes Stock', 'Reportes de stock', 'Reportes'])
            ->orderByRaw("CASE nombre WHEN 'Informes de stock' THEN 0 WHEN 'Reportes de stock' THEN 1 WHEN 'Reportes Stock' THEN 2 ELSE 3 END")
            ->value('id') ?? 0);

        if ($informesId > 0) {
            return $informesId;
        }

        $orden = (int) (DB::table('menu')->where('menu_id', $stockId)->max('orden') ?? 0) + 1;

        return (int) DB::table('menu')->insertGetId([
            'menu_id' => $stockId,
            'nombre' => 'Informes de stock',
            'url' => '#',
            'orden' => $orden,
            'icono' => 'fa-chart-bar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function upsertMenu(int $padreId, int $orden): int
    {
        $id = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($id > 0) {
            DB::table('menu')->where('id', $id)->update([
                'menu_id' => $padreId,
                'nombre' => self::MENU_NOMBRE,
                'orden' => $orden,
                'icono' => 'fa-cubes',
                'updated_at' => now(),
            ]);

            return $id;
        }

        return (int) DB::table('menu')->insertGetId([
            'menu_id' => $padreId,
            'nombre' => self::MENU_NOMBRE,
            'url' => self::MENU_URL,
            'orden' => $orden,
            'icono' => 'fa-cubes',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function vincularPermiso(int $menuId): int
    {
        $id = (int) (DB::table('permiso')->where('slug', self::PERMISO_SLUG)->value('id') ?? 0);
        if ($id > 0) {
            DB::table('permiso')->where('id', $id)->update([
                'menu_id' => $menuId,
                'updated_at' => now(),
            ]);

            return $id;
        }

        return (int) DB::table('permiso')->insertGetId([
            'nombre' => 'Listar reporte existencias por depósito',
            'slug' => self::PERMISO_SLUG,
            'menu_id' => $menuId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return list<int>
     */
    private function resolverRolIds(int $permisoId): array
    {
        $ids = [];
        if ($permisoId > 0) {
            foreach (DB::table('permiso_rol')->where('permiso_id', $permisoId)->pluck('rol_id') as $rolId) {
                $ids[] = (int) $rolId;
            }
        }

        $adminId = (int) (DB::table('rol')->where('nombre', 'administrador')->value('id') ?? 0);
        if ($adminId > 0) {
            $ids[] = $adminId;
        }

        return array_values(array_unique(array_filter($ids, fn (int $id) => $id > 0)));
    }

    private function asignarMenu(int $menuId, int $rolId): void
    {
        if ($menuId <= 0 || $rolId <= 0) {
            return;
        }

        $existe = DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists();
        if (! $existe) {
            DB::table('menu_rol')->insert([
                'menu_id' => $menuId,
                'rol_id' => $rolId,
            ]);
        }
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function propagarPadres(int $menuId, array $rolIds): void
    {
        $actual = $menuId;
        $guard = 0;
        while ($actual > 0 && $guard < 8) {
            $padre = (int) (DB::table('menu')->where('id', $actual)->value('menu_id') ?? 0);
            if ($padre <= 0) {
                break;
            }
            foreach ($rolIds as $rolId) {
                $this->asignarMenu($padre, $rolId);
            }
            $actual = $padre;
            $guard++;
        }
    }
};
