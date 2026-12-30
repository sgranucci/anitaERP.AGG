<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ROLES = ['administrador', 'Enc-Produccion', 'Produccion'];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('menu') || ! Schema::hasTable('permiso')) {
            return;
        }

        $prodId = (int) (DB::table('menu')->where('nombre', 'Módulo de Producción')->where('url', '#')->orderBy('id')->value('id') ?? 0);
        if ($prodId <= 0) {
            return;
        }
        $orden = (int) (DB::table('menu')->where('menu_id', $prodId)->max('orden') ?? 0) + 1;
        $menuId = $this->upsertMenu('produccion/planificacion', 'Planificación semanal', $prodId, $orden, 'fa-industry');

        $permisos = [
            ['Listar planificación de producción', 'listar-plan-produccion'],
            ['Crear planificación de producción', 'crear-plan-produccion'],
            ['Editar planificación de producción', 'editar-plan-produccion'],
        ];
        $rolIds = $this->rolIds(self::ROLES);
        foreach ($permisos as [$nombre, $slug]) {
            $permisoId = $this->upsertPermiso($nombre, $slug, $menuId);
            $this->asignarPermiso($permisoId, $rolIds);
        }
        $this->asignarMenu($menuId, $rolIds);
        $this->propagarPadres($menuId, $rolIds);

        $grupoId = (int) (DB::table('menu')->where('url', '#configuracion-por-modulo')->value('id') ?? 0);
        if ($grupoId > 0) {
            $moduloCfg = $this->asegurarNodo($grupoId, 'Producción', '#config-modulo-produccion', 20, 'fa-industry');
            $cfgId = $this->upsertMenu('produccion/configuracion-planificacion', 'Planificación', $moduloCfg, 1, 'fa-cog');
            $cfgPermiso = $this->upsertPermiso('Configurar planificación de producción', 'configurar-plan-produccion', $cfgId);
            $rolesCfg = $this->rolIds(['administrador', 'Enc-Produccion']);
            $this->asignarPermiso($cfgPermiso, $rolesCfg);
            $this->asignarMenu($cfgId, $rolesCfg);
            $this->propagarPadres($cfgId, $rolesCfg);
            $this->asignarMenu($moduloCfg, $rolesCfg);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        foreach (['produccion/planificacion', 'produccion/configuracion-planificacion'] as $url) {
            $menuId = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
            if ($menuId > 0) {
                DB::table('menu_rol')->where('menu_id', $menuId)->delete();
                DB::table('menu')->where('id', $menuId)->delete();
            }
        }
        foreach (['listar-plan-produccion', 'crear-plan-produccion', 'editar-plan-produccion', 'configurar-plan-produccion'] as $slug) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
            if ($permisoId > 0) {
                DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
                DB::table('permiso')->where('id', $permisoId)->delete();
            }
        }
        SuitecrmPermiso::flushCachePermisos();
    }

    private function upsertMenu(string $url, string $nombre, int $padre, int $orden, string $icono): int
    {
        $id = (int) (DB::table('menu')->where('url', $url)->orderBy('id')->value('id') ?? 0);
        $payload = [
            'menu_id' => $padre,
            'nombre' => $nombre,
            'url' => $url,
            'orden' => $orden,
            'icono' => $icono,
            'updated_at' => now(),
        ];
        if ($id > 0) {
            DB::table('menu')->where('id', $id)->update($payload);

            return $id;
        }

        return (int) DB::table('menu')->insertGetId($payload + ['created_at' => now()]);
    }

    private function asegurarNodo(int $padreId, string $nombre, string $url, int $orden, string $icono): int
    {
        $id = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
        if ($id > 0) {
            return $id;
        }

        return (int) DB::table('menu')->insertGetId([
            'menu_id' => $padreId,
            'nombre' => $nombre,
            'url' => $url,
            'orden' => $orden,
            'icono' => $icono,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function upsertPermiso(string $nombre, string $slug, int $menuId): int
    {
        $id = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        $payload = ['nombre' => mb_substr($nombre, 0, 50), 'menu_id' => $menuId, 'updated_at' => now()];
        if ($id > 0) {
            DB::table('permiso')->where('id', $id)->update($payload);

            return $id;
        }

        return (int) DB::table('permiso')->insertGetId($payload + ['slug' => $slug, 'created_at' => now()]);
    }

    /** @param  list<string>  $nombres @return list<int> */
    private function rolIds(array $nombres): array
    {
        $ids = [];
        foreach ($nombres as $nombre) {
            $id = (int) (DB::table('rol')->where('nombre', $nombre)->value('id') ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** @param  list<int>  $rolIds */
    private function asignarMenu(int $menuId, array $rolIds): void
    {
        foreach ($rolIds as $rolId) {
            if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
            }
        }
    }

    /** @param  list<int>  $rolIds */
    private function asignarPermiso(int $permisoId, array $rolIds): void
    {
        foreach ($rolIds as $rolId) {
            if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                DB::table('permiso_rol')->insert(['permiso_id' => $permisoId, 'rol_id' => $rolId]);
            }
        }
    }

    /** @param  list<int>  $rolIds */
    private function propagarPadres(int $menuId, array $rolIds): void
    {
        $actual = $menuId;
        for ($i = 0; $i < 8 && $actual > 0; $i++) {
            $padre = (int) (DB::table('menu')->where('id', $actual)->value('menu_id') ?? 0);
            if ($padre <= 0) {
                break;
            }
            $this->asignarMenu($padre, $rolIds);
            $actual = $padre;
        }
    }
};
