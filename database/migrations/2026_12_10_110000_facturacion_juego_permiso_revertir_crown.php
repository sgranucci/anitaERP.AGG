<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Crown: permiso para revertir facturación juego (venta + asiento + liberar flash).
 */
return new class extends Migration
{
    private const SLUG = 'revertir-facturacion-juego';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        $ahora = now();
        $menuProceso = (int) (DB::table('menu')->where('url', 'ventas/facturacion-juego')->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::SLUG)->value('id') ?? 0);
        if ($permisoId <= 0) {
            $permisoId = (int) DB::table('permiso')->insertGetId([
                'nombre' => 'Revertir facturación juego',
                'slug' => self::SLUG,
                'menu_id' => $menuProceso > 0 ? $menuProceso : null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        } elseif ($menuProceso > 0) {
            DB::table('permiso')->where('id', $permisoId)->where(function ($q) use ($menuProceso) {
                $q->whereNull('menu_id')->orWhere('menu_id', '!=', $menuProceso);
            })->update([
                'menu_id' => $menuProceso,
                'updated_at' => $ahora,
            ]);
        }

        $rolIds = DB::table('rol')
            ->whereIn('nombre', ['administrador', 'Enc-sistemas', 'Enc-contaduría', 'Sup-contaduria'])
            ->pluck('id');
        if ($menuProceso > 0) {
            $rolIds = $rolIds->merge(
                DB::table('menu_rol')->where('menu_id', $menuProceso)->pluck('rol_id')
            )->unique()->values();
        }

        foreach ($rolIds as $rolId) {
            $existe = DB::table('permiso_rol')
                ->where('rol_id', $rolId)
                ->where('permiso_id', $permisoId)
                ->exists();
            if ($existe) {
                continue;
            }
            DB::table('permiso_rol')->insert([
                'rol_id' => $rolId,
                'permiso_id' => $permisoId,
            ]);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        $permisoId = (int) (DB::table('permiso')->where('slug', self::SLUG)->value('id') ?? 0);
        if ($permisoId > 0) {
            DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
            DB::table('permiso')->where('id', $permisoId)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }
};
