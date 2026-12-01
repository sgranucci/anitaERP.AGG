<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: Andrés Caneda (andresc) no veía el botón «Artículo sin cargo» (regalo)
 * en pedidos porque su rol Vendedor no tiene entregar-articulo-sin-cargo-pedido-venta.
 *
 * Crea el rol «Vendedor sin cargo» copiando menús y permisos de Vendedor, más el
 * permiso de sin cargo, y lo asigna solo a andresc (reemplaza Vendedor para ese usuario).
 * El resto de los usuarios con Vendedor no cambia.
 */
return new class extends Migration
{
    private const ROL_NUEVO = 'Vendedor sin cargo';

    private const ROL_BASE = 'Vendedor';

    private const USUARIO = 'andresc';

    private const SLUG_SIN_CARGO = 'entregar-articulo-sin-cargo-pedido-venta';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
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

        foreach (DB::table('menu_rol')->where('rol_id', $rolBaseId)->pluck('menu_id') as $menuId) {
            $this->asegurarMenuRol($rolId, (int) $menuId);
        }

        foreach (DB::table('permiso_rol')->where('rol_id', $rolBaseId)->pluck('permiso_id') as $permisoId) {
            $this->asegurarPermisoRol($rolId, (int) $permisoId);
        }

        $permisoSinCargoId = (int) (DB::table('permiso')->where('slug', self::SLUG_SIN_CARGO)->value('id') ?? 0);
        $this->asegurarPermisoRol($rolId, $permisoSinCargoId);

        $this->asignarUsuario($rolId, $rolBaseId);

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('rol') || ! Schema::hasTable('menu_rol') || ! Schema::hasTable('permiso_rol')) {
            return;
        }

        $rolId = $this->rolId(self::ROL_NUEVO);
        if ($rolId <= 0) {
            return;
        }

        $rolBaseId = $this->rolId(self::ROL_BASE);
        $usuarioId = $this->usuarioId(self::USUARIO);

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
