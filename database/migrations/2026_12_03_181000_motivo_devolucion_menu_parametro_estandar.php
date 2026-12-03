<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menú/permisos ABM motivos + flag NC con motivo para empresas no Ferli.
 * Skip Ferli: ya sembrados por migraciones *_ferli.
 */
return new class extends Migration
{
    private const MENU_URL = 'ventas/facturacion-local/motivos-devolucion';

    private const MENU_NOMBRE = 'Motivos de devolución';

    private const GRUPO_URL = '#configuracion-por-modulo';

    private const MODULO_URL = '#config-modulo-ventas';

    /** @var list<array{nombre:string,slug:string}> */
    private const PERMISOS_MOTIVO = [
        ['nombre' => 'Listar motivos devolución FL', 'slug' => 'listar-motivo-devolucion-facturacion-local'],
        ['nombre' => 'Crear motivo devolución FL', 'slug' => 'crear-motivo-devolucion-facturacion-local'],
        ['nombre' => 'Editar motivo devolución FL', 'slug' => 'editar-motivo-devolucion-facturacion-local'],
        ['nombre' => 'Actualizar motivo devolución FL', 'slug' => 'actualizar-motivo-devolucion-facturacion-local'],
        ['nombre' => 'Eliminar motivo devolución FL', 'slug' => 'eliminar-motivo-devolucion-facturacion-local'],
    ];

    /** @var list<string> */
    private const ROLES_CONFIG = [
        'administrador',
        'Enc-sistemas',
        'Admin-ventas',
        'Enc-admin',
    ];

    /** @var list<string> */
    private const ROLES_TABLAS = [
        'administrador',
        'Enc-admin',
        'Enc-contaduría',
        'Enc-contaduria',
        'Admin-ventas',
        'Ventas',
        'Oficina',
        'Enc-sistemas',
    ];

    public function up(): void
    {
        if (EntornoEmpresaSupport::esFerli()) {
            return;
        }

        $this->asegurarMenuYPermisos();
        $this->sembrarParametro();
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (EntornoEmpresaSupport::esFerli()) {
            return;
        }

        if (Schema::hasTable('parametro_sistema')) {
            DB::table('parametro_sistema')
                ->where('clave', ParametroSistemaSupport::CLAVE_NC_MOTIVO_DEVOLUCION_FABRICA)
                ->delete();
            Cache::forget('parametro_sistema.mapa');
        }

        $slugs = array_column(self::PERMISOS_MOTIVO, 'slug');
        $permisoIds = DB::table('permiso')->whereIn('slug', $slugs)->pluck('id');
        if ($permisoIds->isNotEmpty()) {
            DB::table('permiso_rol')->whereIn('permiso_id', $permisoIds)->delete();
            DB::table('permiso')->whereIn('id', $permisoIds)->delete();
        }

        $menuIds = DB::table('menu')->where('url', self::MENU_URL)->pluck('id');
        if ($menuIds->isNotEmpty()) {
            DB::table('menu_rol')->whereIn('menu_id', $menuIds)->delete();
            DB::table('menu')->whereIn('id', $menuIds)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function asegurarMenuYPermisos(): void
    {
        $configRootId = $this->resolverMenuConfiguracionId();
        $grupoId = (int) (DB::table('menu')->where('url', self::GRUPO_URL)->value('id') ?? 0);
        $moduloVentasId = (int) (DB::table('menu')->where('url', self::MODULO_URL)->value('id') ?? 0);
        $tablasId = (int) (DB::table('menu')
            ->where('nombre', 'Tablas de ventas')
            ->where('url', '#')
            ->value('id') ?? 0);

        $padreId = $tablasId > 0 ? $tablasId : $moduloVentasId;
        if ($padreId <= 0) {
            return;
        }

        $orden = (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
        $menuId = $this->upsertMenu(self::MENU_URL, self::MENU_NOMBRE, $padreId, $orden, 'fa-undo');

        $rolIds = $this->resolverRolIds(
            $tablasId > 0 ? self::ROLES_TABLAS : self::ROLES_CONFIG
        );
        $this->asignarRolesMenu($menuId, $rolIds);
        $this->asignarRolesMenu($padreId, $rolIds);
        if ($moduloVentasId > 0 && $moduloVentasId !== $padreId) {
            $this->asignarRolesMenu($moduloVentasId, $rolIds);
        }
        if ($grupoId > 0) {
            $this->asignarRolesMenu($grupoId, $rolIds);
        }
        if ($configRootId > 0) {
            $this->asignarRolesMenu($configRootId, $rolIds);
        }

        foreach (self::PERMISOS_MOTIVO as $permiso) {
            $permisoId = $this->upsertPermiso($permiso['nombre'], $permiso['slug'], $menuId);
            foreach ($rolIds as $rolId) {
                if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                    DB::table('permiso_rol')->insert(['permiso_id' => $permisoId, 'rol_id' => $rolId]);
                }
            }
        }
    }

    private function sembrarParametro(): void
    {
        if (! Schema::hasTable('parametro_sistema')) {
            return;
        }

        $clave = ParametroSistemaSupport::CLAVE_NC_MOTIVO_DEVOLUCION_FABRICA;
        $def = ParametroSistemaSupport::definiciones()[$clave] ?? null;
        if (! is_array($def)) {
            return;
        }
        if (DB::table('parametro_sistema')->where('clave', $clave)->exists()) {
            return;
        }

        DB::table('parametro_sistema')->insert([
            'clave' => $clave,
            'grupo' => $def['grupo'],
            'etiqueta' => $def['etiqueta'],
            'ayuda' => $def['ayuda'],
            'tipo' => $def['tipo'],
            'valor' => '0',
            'orden' => $def['orden'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::forget('parametro_sistema.mapa');
    }

    private function resolverMenuConfiguracionId(): int
    {
        $id = (int) (DB::table('menu')->where('menu_id', 0)->where('nombre', 'Configuración')->orderBy('id')->value('id') ?? 0);
        if ($id > 0) {
            return $id;
        }

        return (int) (DB::table('menu')->where('menu_id', 0)->where('nombre', 'Configuracion')->orderBy('id')->value('id') ?? 0);
    }

    private function upsertMenu(string $url, string $nombre, int $padre, int $orden, string $icono): int
    {
        $id = (int) (DB::table('menu')->where('url', $url)->where('menu_id', $padre)->value('id') ?? 0);
        if ($id === 0) {
            $existente = (int) (DB::table('menu')->where('url', $url)->orderBy('id')->value('id') ?? 0);
            if ($existente > 0) {
                DB::table('menu')->where('id', $existente)->update([
                    'menu_id' => $padre,
                    'nombre' => $nombre,
                    'orden' => $orden,
                    'icono' => $icono,
                    'updated_at' => now(),
                ]);

                return $existente;
            }

            return (int) DB::table('menu')->insertGetId([
                'menu_id' => $padre,
                'nombre' => $nombre,
                'url' => $url,
                'orden' => $orden,
                'icono' => $icono,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('menu')->where('id', $id)->update([
            'nombre' => $nombre,
            'orden' => $orden,
            'icono' => $icono,
            'updated_at' => now(),
        ]);

        return $id;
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
                DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
            }
        }
    }
};
