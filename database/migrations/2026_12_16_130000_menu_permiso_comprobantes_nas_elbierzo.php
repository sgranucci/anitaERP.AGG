<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: búsqueda de comprobantes PDF físicos en el NAS (CUIT + rango fechas).
 * Menú bajo Reportes de ventas.
 */
return new class extends Migration
{
    private const MENU_URL = 'ventas/comprobantes-nas';

    private const PERMISO = 'listar-comprobantes-nas';

    /** @var list<string> */
    private const ROLES = [
        'administrador',
        'Enc-admin',
        'Enc-contaduría',
        'Facturacion',
        'Despacho',
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (! Schema::hasTable('menu') || ! Schema::hasTable('permiso')) {
            return;
        }

        $padreId = $this->resolverMenuReportesVentasId();
        if ($padreId <= 0) {
            return;
        }

        $orden = (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
        $menuId = $this->upsertMenu(self::MENU_URL, 'Comprobantes en NAS', $padreId, $orden, 'fa-folder-open');
        $permisoId = $this->upsertPermiso('Listar comprobantes en NAS', self::PERMISO, $menuId);
        $rolIds = $this->resolverRolIds(self::ROLES);

        $this->asignarRolesMenu($menuId, $rolIds);
        $this->asignarPermisoRoles($permisoId, $rolIds);
        $this->propagarPadres($menuId, $rolIds);
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->orderBy('id')->value('id') ?? 0);
        if ($menuId > 0) {
            DB::table('menu_rol')->where('menu_id', $menuId)->delete();
            DB::table('menu')->where('id', $menuId)->delete();
        }

        $permisoId = (int) (DB::table('permiso')->where('slug', self::PERMISO)->value('id') ?? 0);
        if ($permisoId > 0) {
            DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
            DB::table('permiso')->where('id', $permisoId)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function resolverMenuReportesVentasId(): int
    {
        $ventasId = (int) (DB::table('menu')
            ->whereIn('nombre', ['Módulo de Ventas', 'Módulo Ventas'])
            ->where('url', '#')
            ->orderBy('id')
            ->value('id') ?? 0);

        if ($ventasId > 0) {
            $reportesId = (int) (DB::table('menu')
                ->where('menu_id', $ventasId)
                ->whereIn('nombre', ['Reportes de ventas', 'Reportes'])
                ->where('url', '#')
                ->orderByRaw("CASE WHEN nombre = 'Reportes de ventas' THEN 0 ELSE 1 END")
                ->value('id') ?? 0);
            if ($reportesId > 0) {
                return $reportesId;
            }
        }

        foreach (['ventas/iva-ventas', 'ventas/libro-viajantes', 'ventas/ventas-por-concepto'] as $url) {
            $padre = (int) (DB::table('menu')->where('url', $url)->value('menu_id') ?? 0);
            if ($padre > 0) {
                return $padre;
            }
        }

        return $ventasId;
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

        return (int) DB::table('menu')->insertGetId(array_merge($payload, [
            'created_at' => now(),
        ]));
    }

    private function upsertPermiso(string $nombre, string $slug, int $menuId): int
    {
        $id = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        $payload = [
            'nombre' => mb_substr($nombre, 0, 50),
            'menu_id' => $menuId > 0 ? $menuId : null,
            'updated_at' => now(),
        ];
        if ($id > 0) {
            DB::table('permiso')->where('id', $id)->update($payload);

            return $id;
        }

        return (int) DB::table('permiso')->insertGetId(array_merge($payload, [
            'slug' => $slug,
            'created_at' => now(),
        ]));
    }

    /**
     * @param  list<string>  $nombres
     * @return list<int>
     */
    private function resolverRolIds(array $nombres): array
    {
        $ids = [];
        foreach ($nombres as $nombre) {
            $id = (int) (DB::table('rol')->where('nombre', $nombre)->value('id') ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function asignarRolesMenu(int $menuId, array $rolIds): void
    {
        if ($menuId <= 0) {
            return;
        }
        foreach ($rolIds as $rolId) {
            if ($rolId <= 0) {
                continue;
            }
            if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert([
                    'menu_id' => $menuId,
                    'rol_id' => $rolId,
                ]);
            }
        }
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function asignarPermisoRoles(int $permisoId, array $rolIds): void
    {
        if ($permisoId <= 0) {
            return;
        }
        foreach ($rolIds as $rolId) {
            if ($rolId <= 0) {
                continue;
            }
            if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                DB::table('permiso_rol')->insert([
                    'permiso_id' => $permisoId,
                    'rol_id' => $rolId,
                ]);
            }
        }
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function propagarPadres(int $menuId, array $rolIds): void
    {
        $actual = $menuId;
        $guard = 0;
        while ($actual > 0 && $guard < 8) {
            $padre = (int) (DB::table('menu')->where('id', $actual)->value('menu_id') ?? 0);
            if ($padre <= 0) {
                break;
            }
            $this->asignarRolesMenu($padre, $rolIds);
            $actual = $padre;
            $guard++;
        }
    }
};
