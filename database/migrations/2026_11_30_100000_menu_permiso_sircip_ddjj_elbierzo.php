<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menú y permisos de «SIRCIP — DDJJ» (Módulo Contable → Presentaciones a organismos).
 * Roles: los mismos que ya tienen «Listar Libro IVA Digital» (sin nombres fijos).
 * Solo El Bierzo (único cliente con SIRCIP por ahora).
 */
return new class extends Migration
{
    private const URL = 'contable/sircip-ddjj';

    private const URL_REFERENCIA = 'contable/libro-iva-digital';

    private const SLUG_REFERENCIA = 'listar-libro-iva-digital';

    private const PERMISOS = [
        ['Listar SIRCIP DDJJ', 'listar-sircip-ddjj'],
        ['Exportar SIRCIP DDJJ', 'exportar-sircip-ddjj'],
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        $padreId = (int) (DB::table('menu')->where('url', self::URL_REFERENCIA)->value('menu_id') ?? 0);
        if ($padreId <= 0) {
            return;
        }

        $menuId = (int) (DB::table('menu')->where('url', self::URL)->value('id') ?? 0);
        $payload = [
            'nombre' => 'SIRCIP DDJJ',
            'url' => self::URL,
            'menu_id' => $padreId,
            'orden' => (int) DB::table('menu')->where('menu_id', $padreId)->max('orden') + 1,
            'icono' => 'fa-file-text-o',
            'updated_at' => now(),
        ];
        if ($menuId > 0) {
            DB::table('menu')->where('id', $menuId)->update($payload);
        } else {
            $menuId = (int) DB::table('menu')->insertGetId($payload + ['created_at' => now()]);
        }

        $rolIds = array_values(array_unique(array_map('intval', DB::table('permiso_rol')
            ->join('permiso', 'permiso.id', '=', 'permiso_rol.permiso_id')
            ->where('permiso.slug', self::SLUG_REFERENCIA)
            ->pluck('permiso_rol.rol_id')->all())));

        foreach ($rolIds as $rolId) {
            DB::table('menu_rol')->updateOrInsert(['menu_id' => $menuId, 'rol_id' => $rolId], []);
            DB::table('menu_rol')->updateOrInsert(['menu_id' => $padreId, 'rol_id' => $rolId], []);
        }

        foreach (self::PERMISOS as [$nombre, $slug]) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
            $datos = ['nombre' => $nombre, 'slug' => $slug, 'menu_id' => $menuId, 'updated_at' => now()];
            if ($permisoId > 0) {
                DB::table('permiso')->where('id', $permisoId)->update($datos);
            } else {
                $permisoId = (int) DB::table('permiso')->insertGetId($datos + ['created_at' => now()]);
            }
            foreach ($rolIds as $rolId) {
                DB::table('permiso_rol')->updateOrInsert(['permiso_id' => $permisoId, 'rol_id' => $rolId], []);
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        $permisoIds = DB::table('permiso')->whereIn('slug', array_column(self::PERMISOS, 1))->pluck('id')->all();
        if ($permisoIds !== []) {
            DB::table('permiso_rol')->whereIn('permiso_id', $permisoIds)->delete();
            DB::table('permiso')->whereIn('id', $permisoIds)->delete();
        }
        $menuId = (int) (DB::table('menu')->where('url', self::URL)->value('id') ?? 0);
        if ($menuId > 0) {
            DB::table('menu_rol')->where('menu_id', $menuId)->delete();
            DB::table('menu')->where('id', $menuId)->delete();
        }
        SuitecrmPermiso::flushCachePermisos();
    }
};
