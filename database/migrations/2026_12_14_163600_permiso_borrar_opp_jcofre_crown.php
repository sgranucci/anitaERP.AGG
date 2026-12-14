<?php

use App\Support\Cache\PermisoCacheSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crown: José Cofre (jcofre) puede borrar OPP en pago a proveedores.
 * El permiso no va a Enc-cuentasapagar porque ese rol lo comparte Oreste Poblete.
 * El rol nuevo es una copia del de cuentas a pagar más anular y borrar.
 */
return new class extends Migration
{
    private const ROL_BASE = 'Enc-cuentasapagar';

    private const ROL_NUEVO = 'Enc-cuentasapagar OPP';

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

        $rolBaseId = $this->rolId(self::ROL_BASE);
        $usuarioId = $this->usuarioId(self::USUARIO);
        if ($rolBaseId <= 0 || $usuarioId <= 0) {
            return;
        }

        $rolId = $this->asegurarRol($rolBaseId);
        if ($rolId <= 0) {
            return;
        }

        $this->copiarMenuYPermisoDesde($rolBaseId, $rolId);
        foreach (self::PERMISOS as $slug) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
            $this->asegurarPermisoRol($rolId, $permisoId);
        }

        if (! DB::table('usuario_rol')->where('usuario_id', $usuarioId)->where('rol_id', $rolId)->exists()) {
            DB::table('usuario_rol')->insert([
                'usuario_id' => $usuarioId,
                'rol_id' => $rolId,
            ]);
        }

        DB::table('usuario_rol')
            ->where('usuario_id', $usuarioId)
            ->where('rol_id', $rolBaseId)
            ->delete();

        PermisoCacheSupport::forgetRol($rolBaseId);
        PermisoCacheSupport::forgetRol($rolId);
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        if (! Schema::hasTable('rol') || ! Schema::hasTable('usuario_rol')) {
            return;
        }

        $rolId = $this->rolId(self::ROL_NUEVO);
        $rolBaseId = $this->rolId(self::ROL_BASE);
        $usuarioId = $this->usuarioId(self::USUARIO);

        if ($usuarioId > 0 && $rolBaseId > 0
            && ! DB::table('usuario_rol')->where('usuario_id', $usuarioId)->where('rol_id', $rolBaseId)->exists()
        ) {
            DB::table('usuario_rol')->insert([
                'usuario_id' => $usuarioId,
                'rol_id' => $rolBaseId,
            ]);
        }

        if ($rolId <= 0) {
            SuitecrmPermiso::flushCachePermisos();

            return;
        }

        if ($usuarioId > 0) {
            DB::table('usuario_rol')->where('usuario_id', $usuarioId)->where('rol_id', $rolId)->delete();
        }
        if (Schema::hasTable('menu_rol')) {
            DB::table('menu_rol')->where('rol_id', $rolId)->delete();
        }
        if (Schema::hasTable('permiso_rol')) {
            DB::table('permiso_rol')->where('rol_id', $rolId)->delete();
        }
        DB::table('rol')->where('id', $rolId)->delete();

        if ($rolBaseId > 0) {
            PermisoCacheSupport::forgetRol($rolBaseId);
        }
        PermisoCacheSupport::forgetRol($rolId);
        SuitecrmPermiso::flushCachePermisos();
    }

    private function asegurarRol(int $rolBaseId): int
    {
        $existente = $this->rolId(self::ROL_NUEVO);
        if ($existente > 0) {
            return $existente;
        }

        $centrocostoId = DB::table('rol')->where('id', $rolBaseId)->value('centrocosto_id');
        $now = now();

        return (int) DB::table('rol')->insertGetId([
            'nombre' => self::ROL_NUEVO,
            'centrocosto_id' => $centrocostoId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function copiarMenuYPermisoDesde(int $desdeRolId, int $haciaRolId): void
    {
        if (Schema::hasTable('menu_rol')) {
            foreach (DB::table('menu_rol')->where('rol_id', $desdeRolId)->pluck('menu_id') as $menuId) {
                $menuId = (int) $menuId;
                if ($menuId <= 0) {
                    continue;
                }
                $existe = DB::table('menu_rol')->where('rol_id', $haciaRolId)->where('menu_id', $menuId)->exists();
                if (! $existe) {
                    DB::table('menu_rol')->insert([
                        'rol_id' => $haciaRolId,
                        'menu_id' => $menuId,
                    ]);
                }
            }
        }

        foreach (DB::table('permiso_rol')->where('rol_id', $desdeRolId)->pluck('permiso_id') as $permisoId) {
            $this->asegurarPermisoRol($haciaRolId, (int) $permisoId);
        }
    }

    private function asegurarPermisoRol(int $rolId, int $permisoId): void
    {
        if ($permisoId <= 0) {
            return;
        }
        if (DB::table('permiso_rol')->where('rol_id', $rolId)->where('permiso_id', $permisoId)->exists()) {
            return;
        }
        DB::table('permiso_rol')->insert([
            'rol_id' => $rolId,
            'permiso_id' => $permisoId,
        ]);
    }

    private function rolId(string $nombre): int
    {
        return (int) (DB::table('rol')->where('nombre', $nombre)->value('id') ?? 0);
    }

    private function usuarioId(string $usuario): int
    {
        return (int) (DB::table('usuario')->where('usuario', $usuario)->value('id') ?? 0);
    }
};
