<?php

use App\Support\Cache\PermisoCacheSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Crown: Ventas → Transferencias → Facturas PXSOL (API) para el rol Enc-cuentasapagar
 * (usuario opoblete / Oreste Poblete). Solo agrega filas; no borra nada.
 */
return new class extends Migration
{
    private const URL = 'ventas/transferencia-pxsol-api';

    private const PERMISO = 'transferir-facturas-pxsol-api-crown';

    private const ROL = 'Enc-cuentasapagar';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        $menuId = (int) (DB::table('menu')->where('url', self::URL)->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO)->value('id') ?? 0);
        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($menuId <= 0 || $permisoId <= 0 || $rolId <= 0) {
            return;
        }

        if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
            DB::table('permiso_rol')->insert(['permiso_id' => $permisoId, 'rol_id' => $rolId]);
        }

        // Menú hoja + padres (Transferencias, Módulo de Ventas) para que el árbol sea visible.
        $id = $menuId;
        $visitados = [];
        while ($id > 0 && ! in_array($id, $visitados, true)) {
            $visitados[] = $id;
            if (! DB::table('menu_rol')->where('menu_id', $id)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert(['menu_id' => $id, 'rol_id' => $rolId]);
            }
            $id = (int) (DB::table('menu')->where('id', $id)->value('menu_id') ?? 0);
        }

        PermisoCacheSupport::forgetRol($rolId);
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        $menuId = (int) (DB::table('menu')->where('url', self::URL)->value('id') ?? 0);
        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO)->value('id') ?? 0);
        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($menuId <= 0 || $permisoId <= 0 || $rolId <= 0) {
            return;
        }

        // Solo la hoja y el permiso; los padres quedan (los usan otras pantallas del rol).
        DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->delete();
        DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->delete();

        PermisoCacheSupport::forgetRol($rolId);
        SuitecrmPermiso::flushCachePermisos();
    }
};
