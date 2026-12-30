<?php

use App\Support\Cache\PermisoCacheSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El Bierzo: ABM de grupos de centros de costo bajo Tablas Contable.
 * Los roles son los mismos que ya ven Centros de Costo.
 */
return new class extends Migration
{
    private const URL = 'contable/centrocosto-grupo';

    /** @var list<array{0: string, 1: string}> */
    private const PERMISOS = [
        ['Listar grupos de centros de costo', 'listar-centrocosto-grupo'],
        ['Crear grupos de centros de costo', 'crear-centrocosto-grupo'],
        ['Editar grupos de centros de costo', 'editar-centrocosto-grupo'],
        ['Actualizar grupos de centros de costo', 'actualizar-centrocosto-grupo'],
        ['Borrar grupos de centros de costo', 'borrar-centrocosto-grupo'],
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $ccMenu = DB::table('menu')->where('url', 'contable/centrocosto')->first();
        if (! $ccMenu || (int) $ccMenu->menu_id <= 0) {
            return;
        }

        $padreId = (int) $ccMenu->menu_id;
        $orden = (int) ($ccMenu->orden ?? 2) + 1;
        $yaExistia = DB::table('menu')->where('url', self::URL)->exists();
        $menuId = $this->upsertMenu($padreId, $orden);
        if (! $yaExistia) {
            $this->correrOrdenHermanos($padreId, $menuId, $orden);
        }

        $permisoIds = $this->asegurarPermisos($menuId);
        $rolIds = $this->rolIdsDelMenu((int) $ccMenu->id);

        foreach ($permisoIds as $permisoId) {
            foreach ($rolIds as $rolId) {
                $this->asignarPermiso($permisoId, $rolId);
            }
        }

        foreach ($rolIds as $rolId) {
            $this->asignarMenuConPadres($menuId, $rolId);
            PermisoCacheSupport::forgetRol($rolId);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $slugs = array_column(self::PERMISOS, 1);
        $permisoIds = DB::table('permiso')->whereIn('slug', $slugs)->pluck('id');
        if ($permisoIds->isNotEmpty()) {
            DB::table('permiso_rol')->whereIn('permiso_id', $permisoIds)->delete();
            DB::table('permiso')->whereIn('id', $permisoIds)->delete();
        }

        $menuIds = DB::table('menu')->where('url', self::URL)->pluck('id');
        if ($menuIds->isNotEmpty()) {
            DB::table('menu_rol')->whereIn('menu_id', $menuIds)->delete();
            DB::table('menu')->whereIn('id', $menuIds)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    /**
     * @return array<string, int>
     */
    private function asegurarPermisos(int $menuId): array
    {
        $ids = [];
        foreach (self::PERMISOS as [$nombre, $slug]) {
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
                    'menu_id' => $menuId,
                    'updated_at' => now(),
                ]);
            }
            $ids[$slug] = $id;
        }

        return $ids;
    }

    private function upsertMenu(int $padreId, int $orden): int
    {
        $existente = DB::table('menu')->where('url', self::URL)->first();
        if ($existente) {
            DB::table('menu')->where('id', $existente->id)->update([
                'menu_id' => $padreId,
                'nombre' => 'Grupos de centros de costo',
                'orden' => $orden,
                'icono' => 'fa-object-group',
                'updated_at' => now(),
            ]);

            return (int) $existente->id;
        }

        return (int) DB::table('menu')->insertGetId([
            'menu_id' => $padreId,
            'nombre' => 'Grupos de centros de costo',
            'url' => self::URL,
            'orden' => $orden,
            'icono' => 'fa-object-group',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function correrOrdenHermanos(int $padreId, int $menuId, int $ordenNuevo): void
    {
        $hermanos = DB::table('menu')
            ->where('menu_id', $padreId)
            ->where('id', '!=', $menuId)
            ->where('orden', '>=', $ordenNuevo)
            ->orderByDesc('orden')
            ->get(['id', 'orden']);

        foreach ($hermanos as $h) {
            DB::table('menu')->where('id', $h->id)->update([
                'orden' => ((int) $h->orden) + 1,
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @return list<int>
     */
    private function rolIdsDelMenu(int $menuId): array
    {
        return DB::table('menu_rol')
            ->where('menu_id', $menuId)
            ->pluck('rol_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    private function asignarPermiso(int $permisoId, int $rolId): void
    {
        if ($permisoId <= 0 || $rolId <= 0) {
            return;
        }
        if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
            DB::table('permiso_rol')->insert(['permiso_id' => $permisoId, 'rol_id' => $rolId]);
        }
    }

    private function asignarMenuConPadres(int $menuId, int $rolId): void
    {
        $id = $menuId;
        $visitados = [];
        while ($id > 0 && ! in_array($id, $visitados, true)) {
            $visitados[] = $id;
            if (! DB::table('menu_rol')->where('menu_id', $id)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert(['menu_id' => $id, 'rol_id' => $rolId]);
            }
            $id = (int) (DB::table('menu')->where('id', $id)->value('menu_id') ?? 0);
        }
    }
};
