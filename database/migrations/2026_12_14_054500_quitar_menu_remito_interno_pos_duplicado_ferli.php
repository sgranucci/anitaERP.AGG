<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El alta RIN/REX vive en el POS enganchado desde Remitos internos.
 * Se quita el ítem de menú duplicado «Remitos internos (nuevo)».
 * El permiso usar-remito-interno-pos queda (lo usa el index / POS).
 * Gate Ferli.
 */
return new class extends Migration
{
    private const MENU_URL = 'ventas/facturacion-local/remitos-internos-nuevo';

    private const MENU_LISTADO_URL = 'ventas/facturacion-local/remitos-internos';

    private const PERMISO_SLUG = 'usar-remito-interno-pos-facturacion-local';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        $menuIds = DB::table('menu')->where('url', self::MENU_URL)->pluck('id');
        if ($menuIds->isNotEmpty()) {
            DB::table('menu_rol')->whereIn('menu_id', $menuIds)->delete();
            // Reapuntar el permiso POS al menú del listado (entrada canónica).
            $listadoId = (int) (DB::table('menu')->where('url', self::MENU_LISTADO_URL)->orderBy('id')->value('id') ?? 0);
            if ($listadoId > 0) {
                DB::table('permiso')
                    ->where('slug', self::PERMISO_SLUG)
                    ->update([
                        'menu_id' => $listadoId,
                        'updated_at' => now(),
                    ]);
            }
            DB::table('menu')->whereIn('id', $menuIds)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        $padreId = (int) (DB::table('menu')->where('url', '#facturacion-local')->orderBy('id')->value('id') ?? 0);
        if ($padreId <= 0) {
            return;
        }

        $exists = DB::table('menu')->where('url', self::MENU_URL)->exists();
        if ($exists) {
            return;
        }

        $menuId = (int) DB::table('menu')->insertGetId([
            'menu_id' => $padreId,
            'nombre' => 'Remitos internos (nuevo)',
            'url' => self::MENU_URL,
            'orden' => 2,
            'icono' => 'fa-truck',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('permiso')
            ->where('slug', self::PERMISO_SLUG)
            ->update([
                'menu_id' => $menuId,
                'updated_at' => now(),
            ]);

        SuitecrmPermiso::flushCachePermisos();
    }
};
