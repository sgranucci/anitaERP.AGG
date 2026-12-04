<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Config cobranza al contado en facturación mostrador + menú Configuración por módulo → Ventas.
 * Defaults ON en El Bierzo (uso Mostrador, tipo COB/COA).
 */
return new class extends Migration
{
    private const MENU_URL = 'ventas/facturacion-mostrador-configuracion';

    private const MENU_NOMBRE = 'Cobranza contado mostrador';

    private const GRUPO_URL = '#configuracion-por-modulo';

    private const MODULO_URL = '#config-modulo-ventas';

    private const VENTAS_ROOT_NOMBRE = 'Módulo de Ventas';

    private const USO_NOMBRE = 'Mostrador';

    /** @var list<array{nombre: string, slug: string}> */
    private const PERMISOS = [
        ['nombre' => 'Editar cobranza contado mostrador', 'slug' => 'editar-facturacion-mostrador-configuracion'],
        ['nombre' => 'Actualizar cobranza contado mostrador', 'slug' => 'actualizar-facturacion-mostrador-configuracion'],
    ];

    /** @var list<string> */
    private const ROLES_CONFIG = [
        'administrador',
        'Enc-sistemas',
        'Tecnico de Tecnología',
        'op-Gerencia de Tecnologia',
        'Enc-facturacion',
        'facturacion',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('facturacion_mostrador_config')) {
            Schema::create('facturacion_mostrador_config', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id')->unique();
                $table->boolean('cobranza_contado_habilitada')->default(false);
                $table->boolean('contado_genera_cc_climov')->default(false);
                $table->unsignedBigInteger('usocuentacaja_id')->nullable();
                $table->unsignedBigInteger('tipotransaccion_caja_id')->nullable();
                $table->timestamps();
            });
        }

        $this->asegurarMenuYPermisos();
        $this->defaultsBierzo();
    }

    public function down(): void
    {
        $this->quitarMenuYPermisos();
        Schema::dropIfExists('facturacion_mostrador_config');
    }

    private function defaultsBierzo(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo() || ! Schema::hasTable('facturacion_mostrador_config')) {
            return;
        }

        $usoId = $this->asegurarUsoMostrador();
        $tipoCajaId = $this->asegurarTipoCobranza();
        $this->vincularCuentasEfectivoAlUso($usoId);

        $empresaIds = DB::table('empresa')->orderBy('id')->pluck('id');
        if ($empresaIds->isEmpty()) {
            $empresaIds = collect([1]);
        }

        foreach ($empresaIds as $empresaId) {
            $existe = DB::table('facturacion_mostrador_config')
                ->where('empresa_id', (int) $empresaId)
                ->exists();
            if ($existe) {
                DB::table('facturacion_mostrador_config')
                    ->where('empresa_id', (int) $empresaId)
                    ->update([
                        'cobranza_contado_habilitada' => true,
                        'contado_genera_cc_climov' => true,
                        'usocuentacaja_id' => $usoId > 0 ? $usoId : null,
                        'tipotransaccion_caja_id' => $tipoCajaId > 0 ? $tipoCajaId : null,
                        'updated_at' => now(),
                    ]);
            } else {
                DB::table('facturacion_mostrador_config')->insert([
                    'empresa_id' => (int) $empresaId,
                    'cobranza_contado_habilitada' => true,
                    'contado_genera_cc_climov' => true,
                    'usocuentacaja_id' => $usoId > 0 ? $usoId : null,
                    'tipotransaccion_caja_id' => $tipoCajaId > 0 ? $tipoCajaId : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function asegurarUsoMostrador(): int
    {
        if (! Schema::hasTable('usocuentacaja')) {
            return 0;
        }

        $id = (int) (DB::table('usocuentacaja')->where('nombre', self::USO_NOMBRE)->value('id') ?? 0);
        if ($id > 0) {
            return $id;
        }

        return (int) DB::table('usocuentacaja')->insertGetId([
            'nombre' => self::USO_NOMBRE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function asegurarTipoCobranza(): int
    {
        if (! Schema::hasTable('tipotransaccion_caja')) {
            return 0;
        }

        $cobId = (int) (DB::table('tipotransaccion_caja')->where('abreviatura', 'COB')->value('id') ?? 0);
        if ($cobId > 0) {
            return $cobId;
        }

        $coaId = (int) (DB::table('tipotransaccion_caja')->where('abreviatura', 'COA')->value('id') ?? 0);

        $cols = Schema::getColumnListing('tipotransaccion_caja');
        $payload = [
            'nombre' => 'Cobranza',
            'abreviatura' => 'COB',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (in_array('signo', $cols, true)) {
            $payload['signo'] = 'I';
        }
        if (in_array('estado', $cols, true)) {
            $payload['estado'] = 'A';
        }
        if (in_array('operacion', $cols, true)) {
            $payload['operacion'] = 'C';
        }

        try {
            return (int) DB::table('tipotransaccion_caja')->insertGetId($payload);
        } catch (\Throwable $e) {
            return $coaId;
        }
    }

    private function vincularCuentasEfectivoAlUso(int $usoId): void
    {
        if ($usoId <= 0 || ! Schema::hasTable('cuentacaja_usocuentacaja') || ! Schema::hasTable('cuentacaja')) {
            return;
        }

        // Mostrador: efectivo despacho (101/102) + cheques (341). No todas las "Efectivo*".
        $cuentaIds = DB::table('cuentacaja')
            ->where(function ($q) {
                $q->where('nombre', 'like', 'Efectivo Despacho%')
                    ->orWhereIn('codigo', ['101', '102', '341']);
            })
            ->pluck('id');

        foreach ($cuentaIds as $cuentaId) {
            $existe = DB::table('cuentacaja_usocuentacaja')
                ->where('usocuentacaja_id', $usoId)
                ->where('cuentacaja_id', (int) $cuentaId)
                ->exists();
            if (! $existe) {
                $orden = (int) (DB::table('cuentacaja_usocuentacaja')
                    ->where('usocuentacaja_id', $usoId)
                    ->max('orden') ?? 0) + 1;
                DB::table('cuentacaja_usocuentacaja')->insert([
                    'usocuentacaja_id' => $usoId,
                    'cuentacaja_id' => (int) $cuentaId,
                    'orden' => $orden,
                ]);
            }
        }
    }

    private function asegurarMenuYPermisos(): void
    {
        $configRootId = $this->resolverMenuConfiguracionId();
        $grupoId = (int) (DB::table('menu')->where('url', self::GRUPO_URL)->value('id') ?? 0);
        $moduloVentasId = (int) (DB::table('menu')->where('url', self::MODULO_URL)->value('id') ?? 0);
        if ($configRootId === 0 || $grupoId === 0 || $moduloVentasId === 0) {
            return;
        }

        $orden = (int) (DB::table('menu')->where('menu_id', $moduloVentasId)->max('orden') ?? 0) + 1;
        $menuCanonicoId = $this->upsertMenu(
            self::MENU_URL,
            self::MENU_NOMBRE,
            $moduloVentasId,
            $orden,
            'fa-cash-register'
        );

        $rolIds = $this->resolverRolIds(self::ROLES_CONFIG);
        $this->reemplazarMenuRoles($menuCanonicoId, $rolIds);
        $this->asignarRolesMenu($moduloVentasId, $rolIds);
        $this->asignarRolesMenu($grupoId, $rolIds);
        $this->asignarRolesMenu($configRootId, $rolIds);

        foreach (self::PERMISOS as $permiso) {
            $permisoId = $this->upsertPermiso($permiso['nombre'], $permiso['slug'], $menuCanonicoId);
            foreach ($rolIds as $rolId) {
                if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                    DB::table('permiso_rol')->insert([
                        'permiso_id' => $permisoId,
                        'rol_id' => $rolId,
                    ]);
                }
            }
        }

        $ventasRootId = $this->resolverModuloVentasId();
        $adminId = (int) (DB::table('rol')->where('nombre', 'administrador')->value('id') ?? 0);
        if ($ventasRootId > 0 && $adminId > 0) {
            $atajoId = (int) (DB::table('menu')
                ->where('menu_id', $ventasRootId)
                ->where('url', self::MENU_URL)
                ->where('id', '!=', $menuCanonicoId)
                ->value('id') ?? 0);
            if ($atajoId === 0) {
                $ordenAtajo = (int) (DB::table('menu')->where('menu_id', $ventasRootId)->max('orden') ?? 0) + 1;
                $atajoId = (int) DB::table('menu')->insertGetId([
                    'menu_id' => $ventasRootId,
                    'nombre' => self::MENU_NOMBRE,
                    'url' => self::MENU_URL,
                    'orden' => $ordenAtajo,
                    'icono' => 'fa-cash-register',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->reemplazarMenuRoles($atajoId, [$adminId]);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function quitarMenuYPermisos(): void
    {
        $menuCanonicoId = (int) (DB::table('menu')->where('url', self::MENU_URL)->orderBy('id')->value('id') ?? 0);
        $ventasRootId = $this->resolverModuloVentasId();
        if ($ventasRootId > 0) {
            $atajos = DB::table('menu')
                ->where('menu_id', $ventasRootId)
                ->where('url', self::MENU_URL)
                ->when($menuCanonicoId > 0, fn ($q) => $q->where('id', '!=', $menuCanonicoId))
                ->pluck('id');
            foreach ($atajos as $atajoId) {
                DB::table('menu_rol')->where('menu_id', $atajoId)->delete();
                DB::table('menu')->where('id', $atajoId)->delete();
            }
        }
        foreach (self::PERMISOS as $permiso) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $permiso['slug'])->value('id') ?? 0);
            if ($permisoId > 0) {
                DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
                DB::table('permiso')->where('id', $permisoId)->delete();
            }
        }
        if ($menuCanonicoId > 0) {
            DB::table('menu_rol')->where('menu_id', $menuCanonicoId)->delete();
            DB::table('menu')->where('id', $menuCanonicoId)->delete();
        }
        SuitecrmPermiso::flushCachePermisos();
    }

    private function resolverMenuConfiguracionId(): int
    {
        $id = (int) (DB::table('menu')->where('url', 'configuracion/empresa')->value('menu_id') ?? 0);
        if ($id > 0) {
            return $id;
        }

        return (int) (DB::table('menu')->where('menu_id', 0)->where('nombre', 'Configuración')->value('id') ?? 0);
    }

    private function resolverModuloVentasId(): int
    {
        return (int) (DB::table('menu')
            ->where('menu_id', 0)
            ->where('nombre', self::VENTAS_ROOT_NOMBRE)
            ->orderBy('id')
            ->value('id') ?? 0);
    }

    private function upsertMenu(string $url, string $nombre, int $padre, int $orden, string $icono): int
    {
        $id = (int) (DB::table('menu')->where('url', $url)->where('menu_id', $padre)->value('id') ?? 0);
        if ($id === 0) {
            $id = (int) (DB::table('menu')->where('url', $url)->orderBy('id')->value('id') ?? 0);
        }
        if ($id === 0) {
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
            'menu_id' => $padre,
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
            'nombre' => $nombre,
            'slug' => $slug,
            'menu_id' => $menuId,
            'updated_at' => now(),
        ];
        if ($id === 0) {
            $payload['created_at'] = now();

            return (int) DB::table('permiso')->insertGetId($payload);
        }
        DB::table('permiso')->where('id', $id)->update($payload);

        return $id;
    }

    /**
     * @param  list<string>  $nombres
     * @return list<int>
     */
    private function resolverRolIds(array $nombres): array
    {
        return DB::table('rol')
            ->whereIn('nombre', $nombres)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function reemplazarMenuRoles(int $menuId, array $rolIds): void
    {
        DB::table('menu_rol')->where('menu_id', $menuId)->delete();
        foreach ($rolIds as $rolId) {
            DB::table('menu_rol')->insert([
                'menu_id' => $menuId,
                'rol_id' => $rolId,
            ]);
        }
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
            if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert([
                    'menu_id' => $menuId,
                    'rol_id' => $rolId,
                ]);
            }
        }
    }
};
