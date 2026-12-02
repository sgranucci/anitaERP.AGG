<?php

declare(strict_types=1);

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Libro diario: sumar roles de contaduría (Op / Sup) a menú y permisos.
 * Enc-contaduría y administrador ya estaban en la migración base.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const ROLES = ['Op-contaduria', 'Sup-contaduria', 'Enc-contaduría'];

    /** @var list<string> */
    private const PERMISOS = [
        'listar-libro-diario',
        'listar-libro-diario-agrupacion',
        'editar-libro-diario-agrupacion',
        'actualizar-libro-diario-agrupacion',
    ];

    /** @var list<string> */
    private const MENU_URLS = [
        'contable/libro-diario',
        'contable/libro-diario-agrupacion',
    ];

    public function up(): void
    {
        $rolIds = $this->resolverRolIds();
        if ($rolIds === []) {
            return;
        }

        $permisoIds = DB::table('permiso')->whereIn('slug', self::PERMISOS)->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($permisoIds as $permisoId) {
            foreach ($rolIds as $rolId) {
                DB::table('permiso_rol')->updateOrInsert(
                    ['permiso_id' => $permisoId, 'rol_id' => $rolId],
                    []
                );
            }
        }

        $menuIds = DB::table('menu')->whereIn('url', self::MENU_URLS)->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($menuIds as $menuId) {
            $this->propagarMenuRolAAncestros($menuId, $rolIds);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        $rolIds = DB::table('rol')
            ->whereIn('nombre', ['Op-contaduria', 'Sup-contaduria'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if ($rolIds === []) {
            return;
        }

        $permisoIds = DB::table('permiso')->whereIn('slug', self::PERMISOS)->pluck('id');
        if ($permisoIds->isNotEmpty()) {
            DB::table('permiso_rol')
                ->whereIn('permiso_id', $permisoIds)
                ->whereIn('rol_id', $rolIds)
                ->delete();
        }

        $menuIds = DB::table('menu')->whereIn('url', self::MENU_URLS)->pluck('id');
        if ($menuIds->isNotEmpty()) {
            DB::table('menu_rol')
                ->whereIn('menu_id', $menuIds)
                ->whereIn('rol_id', $rolIds)
                ->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    /**
     * @return list<int>
     */
    private function resolverRolIds(): array
    {
        $ids = [];
        foreach (self::ROLES as $nombre) {
            $id = (int) (DB::table('rol')->where('nombre', $nombre)->value('id') ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function propagarMenuRolAAncestros(int $menuId, array $rolIds): void
    {
        $actual = $menuId;
        $guardia = 0;
        while ($actual > 0 && $guardia < 10) {
            foreach ($rolIds as $rolId) {
                DB::table('menu_rol')->updateOrInsert(
                    ['menu_id' => $actual, 'rol_id' => $rolId],
                    []
                );
            }
            $actual = (int) (DB::table('menu')->where('id', $actual)->value('menu_id') ?? 0);
            $guardia++;
        }
    }
};
