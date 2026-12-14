<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crown: el botón de borrar OPP sale con el rol de la sesión.
 * José seguía en Enc-cuentasapagar (la sesión no toma un rol nuevo hasta
 * volver a entrar). El permiso queda en ese rol. Oreste Poblete lo comparte.
 */
return new class extends Migration
{
    private const ROL = 'Enc-cuentasapagar';

    private const ROL_EXTRA = 'Enc-cuentasapagar OPP';

    private const USUARIO = 'jcofre';

    private const PERMISOS = [
        'anular-pagoproveedor',
        'borrar-pagoproveedor',
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        if (! Schema::hasTable('rol') || ! Schema::hasTable('permiso_rol') || ! Schema::hasTable('usuario_rol')) {
            return;
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($rolId <= 0) {
            return;
        }

        foreach (self::PERMISOS as $slug) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
            if ($permisoId <= 0) {
                continue;
            }
            $existe = DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists();
            if (! $existe) {
                DB::table('permiso_rol')->insert([
                    'permiso_id' => $permisoId,
                    'rol_id' => $rolId,
                ]);
            }
        }

        $this->volverUsuarioAlRolBase($rolId);
        $this->borrarRolExtra();

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($rolId <= 0) {
            return;
        }

        $permisoIds = DB::table('permiso')->whereIn('slug', self::PERMISOS)->pluck('id');
        if ($permisoIds->isNotEmpty()) {
            DB::table('permiso_rol')->where('rol_id', $rolId)->whereIn('permiso_id', $permisoIds)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function volverUsuarioAlRolBase(int $rolBaseId): void
    {
        $usuarioId = (int) (DB::table('usuario')->where('usuario', self::USUARIO)->value('id') ?? 0);
        if ($usuarioId <= 0) {
            return;
        }

        if (! DB::table('usuario_rol')->where('usuario_id', $usuarioId)->where('rol_id', $rolBaseId)->exists()) {
            DB::table('usuario_rol')->insert([
                'usuario_id' => $usuarioId,
                'rol_id' => $rolBaseId,
            ]);
        }
    }

    private function borrarRolExtra(): void
    {
        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL_EXTRA)->value('id') ?? 0);
        if ($rolId <= 0) {
            return;
        }

        DB::table('usuario_rol')->where('rol_id', $rolId)->delete();
        if (Schema::hasTable('menu_rol')) {
            DB::table('menu_rol')->where('rol_id', $rolId)->delete();
        }
        DB::table('permiso_rol')->where('rol_id', $rolId)->delete();
        DB::table('rol')->where('id', $rolId)->delete();
    }
};
