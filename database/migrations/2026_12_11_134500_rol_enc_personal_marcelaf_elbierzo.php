<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: rol Enc-personal para Marcela Fernandez (marcelaf).
 * Todo el módulo de Sueldos (operación y configuración del módulo)
 * y el informe Movimientos por agrupación. Conserva Enc-contaduría.
 */
return new class extends Migration
{
    private const ROL = 'Enc-personal';

    private const USUARIO = 'marcelaf';

    private const MENU_SUELDOS = 'Módulo Sueldos y Jornales';

    private const MENU_CONFIG_SUELDOS = '#config-modulo-sueldos';

    private const MENU_REPORTE = 'stock/informes-de-stock/movimientos-por-agrupacion';

    private const PERMISO_REPORTE = 'listar-reporte-movimientos-stock-agrupacion';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('rol') || ! Schema::hasTable('menu_rol') || ! Schema::hasTable('permiso_rol') || ! Schema::hasTable('usuario_rol')) {
            return;
        }

        $rolId = $this->asegurarRol();
        if ($rolId <= 0) {
            return;
        }

        $menusSueldos = array_merge(
            $this->idsArbol($this->menuRaizSueldos()),
            $this->idsArbol($this->menuPorUrl(self::MENU_CONFIG_SUELDOS)),
        );
        $menusSueldos = array_values(array_unique(array_filter($menusSueldos)));

        $menuReporteId = $this->menuPorUrl(self::MENU_REPORTE);
        $menusVisibles = array_values(array_unique(array_filter(array_merge(
            $menusSueldos,
            $this->idsAncestros($this->menuPorUrl(self::MENU_CONFIG_SUELDOS)),
            $menuReporteId > 0 ? [$menuReporteId] : [],
            $this->idsAncestros($menuReporteId),
        ))));

        foreach ($menusVisibles as $menuId) {
            $this->asegurarMenuRol($rolId, $menuId);
        }

        if ($menusSueldos !== []) {
            $permisoIds = DB::table('permiso')->whereIn('menu_id', $menusSueldos)->pluck('id');
            foreach ($permisoIds as $permisoId) {
                $this->asegurarPermisoRol($rolId, (int) $permisoId);
            }
        }

        $this->asegurarPermisoRol(
            $rolId,
            (int) (DB::table('permiso')->where('slug', self::PERMISO_REPORTE)->value('id') ?? 0),
        );

        $this->asignarUsuario($rolId);
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('rol')) {
            return;
        }

        $rolId = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($rolId <= 0) {
            return;
        }

        $usuarioId = (int) (DB::table('usuario')->where('usuario', self::USUARIO)->value('id') ?? 0);
        if ($usuarioId > 0 && Schema::hasTable('usuario_rol')) {
            DB::table('usuario_rol')->where('usuario_id', $usuarioId)->where('rol_id', $rolId)->delete();
        }

        if (Schema::hasTable('menu_rol')) {
            DB::table('menu_rol')->where('rol_id', $rolId)->delete();
        }
        if (Schema::hasTable('permiso_rol')) {
            DB::table('permiso_rol')->where('rol_id', $rolId)->delete();
        }
        if (Schema::hasTable('usuario_rol')) {
            DB::table('usuario_rol')->where('rol_id', $rolId)->delete();
        }
        DB::table('rol')->where('id', $rolId)->delete();

        SuitecrmPermiso::flushCachePermisos();
    }

    private function asegurarRol(): int
    {
        $existente = (int) (DB::table('rol')->where('nombre', self::ROL)->value('id') ?? 0);
        if ($existente > 0) {
            return $existente;
        }

        $ahora = now();

        return (int) DB::table('rol')->insertGetId([
            'nombre' => self::ROL,
            'centrocosto_id' => null,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    private function asignarUsuario(int $rolId): void
    {
        $usuarioId = (int) (DB::table('usuario')->where('usuario', self::USUARIO)->value('id') ?? 0);
        if ($usuarioId <= 0) {
            return;
        }
        if (DB::table('usuario_rol')->where('usuario_id', $usuarioId)->where('rol_id', $rolId)->exists()) {
            return;
        }
        DB::table('usuario_rol')->insert([
            'usuario_id' => $usuarioId,
            'rol_id' => $rolId,
        ]);
    }

    private function menuRaizSueldos(): int
    {
        return (int) (DB::table('menu')
            ->where('menu_id', 0)
            ->where('nombre', self::MENU_SUELDOS)
            ->orderBy('id')
            ->value('id') ?? 0);
    }

    private function menuPorUrl(string $url): int
    {
        if ($url === '') {
            return 0;
        }

        return (int) (DB::table('menu')->where('url', $url)->orderBy('id')->value('id') ?? 0);
    }

    /**
     * @return list<int>
     */
    private function idsArbol(int $raizId): array
    {
        if ($raizId <= 0) {
            return [];
        }

        $ids = [$raizId];
        $pendientes = [$raizId];
        while ($pendientes !== []) {
            $hijos = DB::table('menu')->whereIn('menu_id', $pendientes)->pluck('id');
            $pendientes = [];
            foreach ($hijos as $hijoId) {
                $hijoId = (int) $hijoId;
                if (in_array($hijoId, $ids, true)) {
                    continue;
                }
                $ids[] = $hijoId;
                $pendientes[] = $hijoId;
            }
        }

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function idsAncestros(int $menuId): array
    {
        $ids = [];
        $actual = $menuId;
        while ($actual > 0) {
            $padre = (int) (DB::table('menu')->where('id', $actual)->value('menu_id') ?? 0);
            if ($padre <= 0 || in_array($padre, $ids, true)) {
                break;
            }
            $ids[] = $padre;
            $actual = $padre;
        }

        return $ids;
    }

    private function asegurarMenuRol(int $rolId, int $menuId): void
    {
        if ($rolId <= 0 || $menuId <= 0) {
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
        if ($rolId <= 0 || $permisoId <= 0) {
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
};
