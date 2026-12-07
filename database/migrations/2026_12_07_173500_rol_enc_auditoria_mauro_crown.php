<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crown: rol Enc-auditoría = copia de Enc-tesorería + Anexo I formato contable
 * (día/mes/anual, l-anexo1.c). Se asigna a mpaez (Mauro Paez) en lugar de Enc-tesorería.
 */
return new class extends Migration
{
    private const ROL_NUEVO = 'Enc-auditoría';

    private const ROL_BASE = 'Enc-tesorería';

    private const USUARIO = 'mpaez';

    private const PERMISO_ANEXO1_CONTABLE = 'listar-tesoreria-crown-anexo1-contable';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        if (! Schema::hasTable('rol') || ! Schema::hasTable('menu_rol') || ! Schema::hasTable('permiso_rol')) {
            return;
        }

        $rolBaseId = $this->rolId(self::ROL_BASE);
        if ($rolBaseId <= 0) {
            return;
        }

        $rolId = $this->asegurarRol($rolBaseId);
        if ($rolId <= 0) {
            return;
        }

        $this->copiarMenuYPermisoDesde($rolBaseId, $rolId);
        $this->agregarPermisoAnexo1Contable($rolId);
        $this->asignarUsuario($rolId, $rolBaseId);

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        if (! Schema::hasTable('rol') || ! Schema::hasTable('menu_rol') || ! Schema::hasTable('permiso_rol')) {
            return;
        }

        $rolId = $this->rolId(self::ROL_NUEVO);
        if ($rolId <= 0) {
            return;
        }

        $usuarioId = $this->usuarioId(self::USUARIO);
        $rolBaseId = $this->rolId(self::ROL_BASE);

        if ($usuarioId > 0) {
            DB::table('usuario_rol')->where('usuario_id', $usuarioId)->where('rol_id', $rolId)->delete();
            if ($rolBaseId > 0
                && ! DB::table('usuario_rol')->where('usuario_id', $usuarioId)->where('rol_id', $rolBaseId)->exists()
            ) {
                DB::table('usuario_rol')->insert([
                    'usuario_id' => $usuarioId,
                    'rol_id' => $rolBaseId,
                ]);
            }
        }

        DB::table('menu_rol')->where('rol_id', $rolId)->delete();
        DB::table('permiso_rol')->where('rol_id', $rolId)->delete();
        DB::table('usuario_rol')->where('rol_id', $rolId)->delete();
        DB::table('rol')->where('id', $rolId)->delete();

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
        foreach (DB::table('menu_rol')->where('rol_id', $desdeRolId)->pluck('menu_id') as $menuId) {
            $this->asegurarMenuRol($haciaRolId, (int) $menuId);
        }

        foreach (DB::table('permiso_rol')->where('rol_id', $desdeRolId)->pluck('permiso_id') as $permisoId) {
            $this->asegurarPermisoRol($haciaRolId, (int) $permisoId);
        }
    }

    private function agregarPermisoAnexo1Contable(int $rolId): void
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO_ANEXO1_CONTABLE)->value('id') ?? 0);
        if ($permisoId <= 0) {
            return;
        }

        $this->asegurarPermisoRol($rolId, $permisoId);

        $menuId = (int) (DB::table('permiso')->where('id', $permisoId)->value('menu_id') ?? 0);
        if ($menuId > 0) {
            $this->asegurarMenuRol($rolId, $menuId);
            $this->asegurarAncestrosMenu($rolId, $menuId);
        }
    }

    private function asignarUsuario(int $rolNuevoId, int $rolBaseId): void
    {
        if (! Schema::hasTable('usuario_rol')) {
            return;
        }

        $usuarioId = $this->usuarioId(self::USUARIO);
        if ($usuarioId <= 0) {
            return;
        }

        if (! DB::table('usuario_rol')->where('usuario_id', $usuarioId)->where('rol_id', $rolNuevoId)->exists()) {
            DB::table('usuario_rol')->insert([
                'usuario_id' => $usuarioId,
                'rol_id' => $rolNuevoId,
            ]);
        }

        DB::table('usuario_rol')
            ->where('usuario_id', $usuarioId)
            ->where('rol_id', $rolBaseId)
            ->delete();
    }

    private function asegurarAncestrosMenu(int $rolId, int $menuId): void
    {
        $padreId = (int) (DB::table('menu')->where('id', $menuId)->value('menu_id') ?? 0);
        while ($padreId > 0) {
            $this->asegurarMenuRol($rolId, $padreId);
            $padreId = (int) (DB::table('menu')->where('id', $padreId)->value('menu_id') ?? 0);
        }
    }

    private function asegurarMenuRol(int $rolId, int $menuId): void
    {
        if ($menuId <= 0) {
            return;
        }
        if (DB::table('menu_rol')->where('rol_id', $rolId)->where('menu_id', $menuId)->exists()) {
            return;
        }
        DB::table('menu_rol')->insert([
            'rol_id' => $rolId,
            'menu_id' => $menuId,
        ]);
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
