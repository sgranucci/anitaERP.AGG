<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: movimientos de stock por agrupación (l-stkmov.c, totales).
 * Comprobantes que entran al saldo (FAC suma, NCD resta) editables en pantalla.
 */
return new class extends Migration
{
    private const TABLA = 'stkmov_agrupacion_comprobante';

    private const MENU_REPORTE = 'stock/informes-de-stock/movimientos-por-agrupacion';

    private const MENU_CONFIG = 'stock/configuracion-stkmov-agrupacion';

    private const GRUPO_URL = '#configuracion-por-modulo';

    private const MODULO_URL = '#config-modulo-stock';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $this->crearTabla();
        $this->sembrarComprobantes();
        $this->menuReporte();
        $this->menuConfiguracion();
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $this->bajarMenu(self::MENU_REPORTE, [
            'listar-reporte-movimientos-stock-agrupacion',
        ]);
        $this->bajarMenu(self::MENU_CONFIG, [
            'editar-stkmov-agrupacion-comprobante',
            'actualizar-stkmov-agrupacion-comprobante',
        ]);

        Schema::dropIfExists(self::TABLA);
        SuitecrmPermiso::flushCachePermisos();
    }

    private function crearTabla(): void
    {
        if (Schema::hasTable(self::TABLA)) {
            return;
        }

        Schema::create(self::TABLA, function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 3);
            $table->char('signo', 1);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
            $table->unique('codigo', 'stkmov_agr_comp_codigo_unique');
        });
    }

    private function sembrarComprobantes(): void
    {
        if (! Schema::hasTable(self::TABLA) || DB::table(self::TABLA)->exists()) {
            return;
        }

        $ahora = now();
        DB::table(self::TABLA)->insert([
            [
                'codigo' => 'FAC',
                'signo' => 'S',
                'orden' => 1,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
            [
                'codigo' => 'NCD',
                'signo' => 'R',
                'orden' => 2,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
        ]);
    }

    private function menuReporte(): void
    {
        $padreId = (int) (DB::table('menu')->where('nombre', 'Informes de stock')->where('url', '#')->orderBy('id')->value('id') ?? 0);
        if ($padreId <= 0) {
            return;
        }

        $orden = (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
        $menuId = $this->upsertMenu(self::MENU_REPORTE, 'Movimientos por agrupación', $padreId, $orden, 'fa-balance-scale');
        $permisoId = $this->upsertPermiso('Listar movimientos por agrupación', 'listar-reporte-movimientos-stock-agrupacion', $menuId);

        $rolIds = $this->rolesDelPermiso('listar-reporte-existencias-deposito');
        $adminId = (int) (DB::table('rol')->where('nombre', 'administrador')->value('id') ?? 0);
        if ($adminId > 0) {
            $rolIds[] = $adminId;
        }
        $rolIds = array_values(array_unique(array_filter($rolIds)));

        $this->asignarRolesMenu($menuId, $rolIds);
        $this->asignarPermisoRoles($permisoId, $rolIds);
        $this->propagarPadres($menuId, $rolIds);
    }

    private function menuConfiguracion(): void
    {
        $moduloId = (int) (DB::table('menu')->where('url', self::MODULO_URL)->orderBy('id')->value('id') ?? 0);
        if ($moduloId <= 0) {
            return;
        }

        $orden = (int) (DB::table('menu')->where('menu_id', $moduloId)->max('orden') ?? 0) + 1;
        $menuId = $this->upsertMenu(self::MENU_CONFIG, 'Comprobantes movimientos por agrupación', $moduloId, $orden, 'fa-list');
        $editarId = $this->upsertPermiso('Editar comprobantes mov. agrupación', 'editar-stkmov-agrupacion-comprobante', $menuId);
        $actualizarId = $this->upsertPermiso('Actualizar comprobantes mov. agrup.', 'actualizar-stkmov-agrupacion-comprobante', $menuId);

        $rolIds = $this->resolverRolIds(['administrador', 'Enc-sistemas', 'Enc-stock']);
        $this->asignarRolesMenu($menuId, $rolIds);
        $this->asignarRolesMenu($moduloId, $rolIds);
        $grupoId = (int) (DB::table('menu')->where('url', self::GRUPO_URL)->orderBy('id')->value('id') ?? 0);
        if ($grupoId > 0) {
            $this->asignarRolesMenu($grupoId, $rolIds);
        }
        $this->asignarPermisoRoles($editarId, $rolIds);
        $this->asignarPermisoRoles($actualizarId, $rolIds);
        $this->propagarPadres($menuId, $rolIds);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function bajarMenu(string $url, array $slugs): void
    {
        $menuId = (int) (DB::table('menu')->where('url', $url)->orderBy('id')->value('id') ?? 0);
        if ($menuId > 0) {
            DB::table('menu_rol')->where('menu_id', $menuId)->delete();
            DB::table('menu')->where('id', $menuId)->delete();
        }

        $permisoIds = DB::table('permiso')->whereIn('slug', $slugs)->pluck('id');
        if ($permisoIds->isNotEmpty()) {
            DB::table('permiso_rol')->whereIn('permiso_id', $permisoIds)->delete();
            DB::table('permiso')->whereIn('id', $permisoIds)->delete();
        }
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
     * @return list<int>
     */
    private function rolesDelPermiso(string $slug): array
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($permisoId <= 0) {
            return [];
        }

        $ids = [];
        foreach (DB::table('permiso_rol')->where('permiso_id', $permisoId)->pluck('rol_id') as $rolId) {
            $ids[] = (int) $rolId;
        }

        return $ids;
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
            $existe = DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists();
            if (! $existe) {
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
            $existe = DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists();
            if (! $existe) {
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
