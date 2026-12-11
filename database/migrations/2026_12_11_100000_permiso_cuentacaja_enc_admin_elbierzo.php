<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El Bierzo: Enc-admin ve el menú Cuentas de caja pero no tenía los permisos
 * del ABM, así que can('listar-cuentas-de-caja') lo devolvía al inicio.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const SLUGS = [
        'listar-cuentas-de-caja',
        'crear-cuentas-de-caja',
        'editar-cuentas-de-caja',
        'actualizar-cuentas-de-caja',
        'borrar-cuentas-de-caja',
    ];

    private const ROL = 'Enc-admin';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($rolId <= 0) {
            return;
        }

        $permisoIds = DB::table('permiso')->whereIn('slug', self::SLUGS)->pluck('id');
        foreach ($permisoIds as $permisoId) {
            $permisoId = (int) $permisoId;
            if (DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                continue;
            }
            DB::table('permiso_rol')->insert([
                'permiso_id' => $permisoId,
                'rol_id' => $rolId,
            ]);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($rolId <= 0) {
            return;
        }

        $permisoIds = DB::table('permiso')->whereIn('slug', self::SLUGS)->pluck('id');
        if ($permisoIds->isEmpty()) {
            return;
        }

        DB::table('permiso_rol')
            ->where('rol_id', $rolId)
            ->whereIn('permiso_id', $permisoIds)
            ->delete();

        SuitecrmPermiso::flushCachePermisos();
    }
};
