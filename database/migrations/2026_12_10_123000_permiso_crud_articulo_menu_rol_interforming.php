<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * INTERFORMING: permisos CRUD de Artículos (stock/articulo) mal armados para Menú Rol.
 *
 * - Faltaban crear/editar/actualizar-articulos (solo existían en El Bierzo).
 * - listar/borrar/imprimir tenían menu_id NULL → la llave de Menú Rol solo
 *   mostraba "Recalcular transferencias fórmula artículo".
 * - Rol Ingenieria: menú tildado sin listar-articulos → abaez veía el ítem vacío.
 */
return new class extends Migration
{
    private const MENU_URL = 'stock/articulo';

    private const ROL_INGENIERIA = 'Ingenieria';

    /** @var list<array{nombre: string, slug: string}> */
    private const PERMISOS = [
        ['nombre' => 'Listar articulos', 'slug' => 'listar-articulos'],
        ['nombre' => 'Ingresar articulos', 'slug' => 'crear-articulos'],
        ['nombre' => 'Editar articulos', 'slug' => 'editar-articulos'],
        ['nombre' => 'Actualizar articulos', 'slug' => 'actualizar-articulos'],
        ['nombre' => 'Borrar articulos', 'slug' => 'borrar-articulos'],
        ['nombre' => 'Imprimir articulos QR', 'slug' => 'imprimir-articulos-qr'],
    ];

    /** Slugs CRUD a asignar al rol Ingenieria (alta operativa). */
    private const SLUGS_INGENIERIA = [
        'listar-articulos',
        'crear-articulos',
        'editar-articulos',
        'actualizar-articulos',
    ];

    /** Slugs creados por esta migración (solo esos se borran en down). */
    private const SLUGS_NUEVOS = [
        'crear-articulos',
        'editar-articulos',
        'actualizar-articulos',
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esInterforming()) {
            return;
        }

        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($menuId <= 0) {
            return;
        }

        $permisoIds = $this->upsertPermisos($menuId);
        $this->asegurarMenuRolIngenieria($menuId);
        $this->asignarPermisosIngenieria($permisoIds);

        SuitecrmPermiso::flushCachePermisos();
        $this->forgetPermisoRolCache([
            (int) (DB::table('rol')->where('nombre', self::ROL_INGENIERIA)->value('id') ?? 0),
        ]);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esInterforming()) {
            return;
        }

        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL_INGENIERIA)->value('id') ?? 0);

        if ($rolId > 0) {
            $slugsQuitar = self::SLUGS_INGENIERIA;
            $ids = DB::table('permiso')->whereIn('slug', $slugsQuitar)->pluck('id');
            if ($ids->isNotEmpty()) {
                DB::table('permiso_rol')
                    ->where('rol_id', $rolId)
                    ->whereIn('permiso_id', $ids)
                    ->delete();
            }
        }

        $idsNuevos = DB::table('permiso')->whereIn('slug', self::SLUGS_NUEVOS)->pluck('id');
        if ($idsNuevos->isNotEmpty()) {
            DB::table('permiso_rol')->whereIn('permiso_id', $idsNuevos)->delete();
            DB::table('permiso')->whereIn('id', $idsNuevos)->delete();
        }

        // Devolver menu_id NULL solo a los históricos que esta migración re-ligó.
        if ($menuId > 0) {
            DB::table('permiso')
                ->where('menu_id', $menuId)
                ->whereIn('slug', ['listar-articulos', 'borrar-articulos', 'imprimir-articulos-qr'])
                ->update([
                    'menu_id' => null,
                    'updated_at' => now(),
                ]);
        }

        SuitecrmPermiso::flushCachePermisos();
        $this->forgetPermisoRolCache([$rolId]);
    }

    /** @return list<int> */
    private function upsertPermisos(int $menuId): array
    {
        $ids = [];
        $now = now();

        foreach (self::PERMISOS as $perm) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $perm['slug'])->value('id') ?? 0);
            if ($permisoId === 0) {
                $permisoId = (int) DB::table('permiso')->insertGetId([
                    'nombre' => $perm['nombre'],
                    'slug' => $perm['slug'],
                    'menu_id' => $menuId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('permiso')->where('id', $permisoId)->update([
                    'nombre' => $perm['nombre'],
                    'menu_id' => $menuId,
                    'updated_at' => $now,
                ]);
            }
            $ids[$perm['slug']] = $permisoId;
        }

        return $ids;
    }

    private function asegurarMenuRolIngenieria(int $menuId): void
    {
        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL_INGENIERIA)->value('id') ?? 0);
        if ($rolId <= 0) {
            return;
        }

        $menuIds = [$menuId];
        $padreId = (int) (DB::table('menu')->where('id', $menuId)->value('menu_id') ?? 0);
        while ($padreId > 0) {
            $menuIds[] = $padreId;
            $padreId = (int) (DB::table('menu')->where('id', $padreId)->value('menu_id') ?? 0);
        }

        foreach (array_unique($menuIds) as $mid) {
            $existe = DB::table('menu_rol')
                ->where('menu_id', $mid)
                ->where('rol_id', $rolId)
                ->exists();
            if (! $existe) {
                DB::table('menu_rol')->insert([
                    'menu_id' => $mid,
                    'rol_id' => $rolId,
                ]);
            }
        }
    }

    /** @param array<string, int> $permisoIds */
    private function asignarPermisosIngenieria(array $permisoIds): void
    {
        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL_INGENIERIA)->value('id') ?? 0);
        if ($rolId <= 0) {
            return;
        }

        foreach (self::SLUGS_INGENIERIA as $slug) {
            $permisoId = (int) ($permisoIds[$slug] ?? 0);
            if ($permisoId <= 0) {
                continue;
            }
            $existe = DB::table('permiso_rol')
                ->where('permiso_id', $permisoId)
                ->where('rol_id', $rolId)
                ->exists();
            if (! $existe) {
                DB::table('permiso_rol')->insert([
                    'permiso_id' => $permisoId,
                    'rol_id' => $rolId,
                ]);
            }
        }
    }

    /** @param list<int> $rolIds */
    private function forgetPermisoRolCache(array $rolIds): void
    {
        foreach ($rolIds as $rolId) {
            if ($rolId <= 0) {
                continue;
            }
            try {
                cache()->tags('Permiso')->forget("Permiso.rolid.$rolId");
            } catch (\Throwable) {
            }
        }
    }
};
