<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crown: el cambio de banca tipo / vigencia queda en un permiso propio,
 * asignado a administrador y a op-administracion (Elizabeth Flores).
 * También abre jornada y mesas para que pueda llegar a esa pantalla.
 */
return new class extends Migration
{
    private const SLUG = 'cambiar-vigencia-tesoreria-crown-banca';

    /** @var list<string> */
    private const ROLES = [
        'administrador',
        'op-administracion',
    ];

    /** @var list<string> */
    private const PERMISOS_ACCESO = [
        'listar-tesoreria-crown-jornada',
        'listar-tesoreria-crown-mesa',
    ];

    /** @var list<string> */
    private const MENUS = [
        'caja/tesoreria-crown/jornada',
        'caja/tesoreria-crown/mesa',
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown() || ! Schema::hasTable('permiso')) {
            return;
        }

        $ahora = now();
        $menuMesa = (int) (DB::table('menu')->where('url', 'caja/tesoreria-crown/mesa')->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::SLUG)->value('id') ?? 0);
        if ($permisoId <= 0) {
            $permisoId = (int) DB::table('permiso')->insertGetId([
                'nombre' => 'Cambiar vigencia de la banca tipo de mesas',
                'slug' => self::SLUG,
                'menu_id' => $menuMesa > 0 ? $menuMesa : null,
                'ayuda' => 'Crear una vigencia nueva de la banca tipo de una mesa. El resto de tesorería confirma movimientos, pero no cambia la banca.',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }

        $rolIds = DB::table('rol')->whereIn('nombre', self::ROLES)->pluck('id');
        foreach ($rolIds as $rolId) {
            $this->asegurarPermisoRol((int) $rolId, $permisoId);
        }

        $rolEli = (int) (DB::table('rol')->where('nombre', 'op-administracion')->value('id') ?? 0);
        if ($rolEli > 0) {
            foreach (self::PERMISOS_ACCESO as $slug) {
                $accesoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
                if ($accesoId > 0) {
                    $this->asegurarPermisoRol($rolEli, $accesoId);
                }
            }
            if (Schema::hasTable('menu_rol')) {
                foreach (self::MENUS as $url) {
                    $menuId = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
                    if ($menuId <= 0) {
                        continue;
                    }
                    $existe = DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolEli)->exists();
                    if (! $existe) {
                        DB::table('menu_rol')->insert([
                            'menu_id' => $menuId,
                            'rol_id' => $rolEli,
                        ]);
                    }
                }
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown() || ! Schema::hasTable('permiso')) {
            return;
        }

        $permisoId = (int) (DB::table('permiso')->where('slug', self::SLUG)->value('id') ?? 0);
        if ($permisoId > 0) {
            DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
            DB::table('permiso')->where('id', $permisoId)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function asegurarPermisoRol(int $rolId, int $permisoId): void
    {
        $existe = DB::table('permiso_rol')
            ->where('rol_id', $rolId)
            ->where('permiso_id', $permisoId)
            ->exists();
        if ($existe) {
            return;
        }
        DB::table('permiso_rol')->insert([
            'rol_id' => $rolId,
            'permiso_id' => $permisoId,
        ]);
    }
};
