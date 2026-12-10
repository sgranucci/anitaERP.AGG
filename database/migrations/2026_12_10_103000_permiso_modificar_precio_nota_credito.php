<?php

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Permiso modificar-precio-nota-credito (todas las instalaciones).
 * Permite editar precios al emitir notas de crédito en facturación mostrador.
 * La asignación a roles es por cliente (p. ej. El Bierzo).
 */
return new class extends Migration
{
    private const MENU_URL = 'ventas/factura';

    private const PERMISO_SLUG = 'modificar-precio-nota-credito';

    private const PERMISO_NOMBRE = 'Modificar precio en notas de crédito';

    public function up(): void
    {
        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO_SLUG)->value('id') ?? 0);
        $now = now();

        if ($permisoId > 0) {
            DB::table('permiso')->where('id', $permisoId)->update([
                'nombre' => self::PERMISO_NOMBRE,
                'menu_id' => $menuId > 0 ? $menuId : null,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('permiso')->insert([
                'nombre' => self::PERMISO_NOMBRE,
                'slug' => self::PERMISO_SLUG,
                'menu_id' => $menuId > 0 ? $menuId : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO_SLUG)->value('id') ?? 0);
        if ($permisoId <= 0) {
            return;
        }

        DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
        DB::table('permiso')->where('id', $permisoId)->delete();

        SuitecrmPermiso::flushCachePermisos();
    }
};
