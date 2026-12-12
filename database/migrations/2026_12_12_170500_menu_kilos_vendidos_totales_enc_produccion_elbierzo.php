<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: Kilos vendidos totales para Enc-Produccion (Maximiliano Torrente).
 * El rol no veía el módulo de Stock; se habilitan los padres del ítem y el permiso de listar.
 */
return new class extends Migration
{
    private const MENU_URL = 'stock/informes-de-stock/kilos-vendidos-totales';

    private const PERMISO = 'listar-reporte-movimientos-stock-agrupacion-int';

    private const ROL = 'Enc-Produccion';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('menu') || ! Schema::hasTable('permiso') || ! Schema::hasTable('rol')) {
            return;
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->orderBy('id')->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO)->value('id') ?? 0);
        if ($rolId <= 0 || $menuId <= 0 || $permisoId <= 0) {
            return;
        }

        $this->asignarMenuYPadres($menuId, $rolId);
        $this->asignarPermiso($permisoId, $rolId);
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->orderBy('id')->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO)->value('id') ?? 0);
        if ($rolId <= 0) {
            return;
        }

        if ($menuId > 0) {
            $ids = $this->idsMenuYPadres($menuId);
            DB::table('menu_rol')->where('rol_id', $rolId)->whereIn('menu_id', $ids)->delete();
        }

        if ($permisoId > 0) {
            DB::table('permiso_rol')->where('rol_id', $rolId)->where('permiso_id', $permisoId)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function asignarMenuYPadres(int $menuId, int $rolId): void
    {
        foreach ($this->idsMenuYPadres($menuId) as $id) {
            $existe = DB::table('menu_rol')->where('menu_id', $id)->where('rol_id', $rolId)->exists();
            if (! $existe) {
                DB::table('menu_rol')->insert([
                    'menu_id' => $id,
                    'rol_id' => $rolId,
                ]);
            }
        }
    }

    private function asignarPermiso(int $permisoId, int $rolId): void
    {
        $existe = DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists();
        if (! $existe) {
            DB::table('permiso_rol')->insert([
                'permiso_id' => $permisoId,
                'rol_id' => $rolId,
            ]);
        }
    }

    /**
     * @return list<int>
     */
    private function idsMenuYPadres(int $menuId): array
    {
        $ids = [];
        $actual = $menuId;
        $guard = 0;
        while ($actual > 0 && $guard < 8) {
            $ids[] = $actual;
            $actual = (int) (DB::table('menu')->where('id', $actual)->value('menu_id') ?? 0);
            $guard++;
        }

        return $ids;
    }
};
