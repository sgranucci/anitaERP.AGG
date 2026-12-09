<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: el ABM de Cobranzas (caja/cobranza) no tenía menú ni permisos.
 * En Ferli los cargó 2026_09_17_170000; en AGG venían del dump.
 * Acá solo existían el reporte «Facturación y cobranzas» y la config de mostrador.
 *
 * Queda bajo Módulo de Caja, inmediatamente después de Ingresos y Egresos.
 */
return new class extends Migration
{
    private const MENU_URL = 'caja/cobranza';

    private const MENU_NOMBRE = 'Cobranzas';

    private const MODULO_CAJA_NOMBRE = 'Módulo de Caja';

    /** @var list<array{nombre: string, slug: string}> */
    private const PERMISOS = [
        ['nombre' => 'Listar cobranzas', 'slug' => 'listar-cobranza'],
        ['nombre' => 'Crear cobranzas', 'slug' => 'crear-cobranza'],
        ['nombre' => 'Editar cobranzas', 'slug' => 'editar-cobranza'],
        ['nombre' => 'Actualizar cobranzas', 'slug' => 'actualizar-cobranza'],
        ['nombre' => 'Borrar cobranzas', 'slug' => 'borrar-cobranza'],
        ['nombre' => 'Emitir cobranzas', 'slug' => 'emitir-cobranza'],
        ['nombre' => 'Confirmar cobranzas', 'slug' => 'confirmar-cobranza'],
        ['nombre' => 'Revertir cobranzas', 'slug' => 'revertir-cobranza'],
    ];

    /** Quienes ya operan caja o facturan en El Bierzo. */
    private const ROLES = [
        'administrador',
        'Enc-admin',
        'Enc-contaduría',
        'Op-contaduria',
        'Op-administracion',
        'Facturacion',
        'Cobranzas',
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('menu') || ! Schema::hasTable('permiso') || ! Schema::hasTable('rol')) {
            return;
        }

        $padreId = (int) (DB::table('menu')
            ->where('nombre', self::MODULO_CAJA_NOMBRE)
            ->where(function ($q) {
                $q->where('menu_id', 0)->orWhereNull('menu_id');
            })
            ->value('id') ?? 0);
        if ($padreId <= 0) {
            return;
        }

        $rolIds = $this->resolverRolIds(self::ROLES);
        $menuId = $this->upsertMenu($padreId);
        $this->asignarRolesMenu($menuId, $rolIds);
        $this->asignarRolesMenu($padreId, $rolIds);

        foreach (self::PERMISOS as $permiso) {
            $this->upsertPermisoRol($permiso['slug'], $permiso['nombre'], $menuId, $rolIds);
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        $slugs = array_column(self::PERMISOS, 'slug');
        $permisoIds = DB::table('permiso')->whereIn('slug', $slugs)->pluck('id');
        if ($permisoIds->isNotEmpty()) {
            DB::table('permiso_rol')->whereIn('permiso_id', $permisoIds)->delete();
            DB::table('permiso')->whereIn('id', $permisoIds)->delete();
        }
        if ($menuId > 0) {
            DB::table('menu_rol')->where('menu_id', $menuId)->delete();
            DB::table('menu')->where('id', $menuId)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function upsertMenu(int $padreId): int
    {
        $ordenIngresos = (int) (DB::table('menu')->where('url', 'caja/ingresoegreso')->where('menu_id', $padreId)->value('orden') ?? 0);
        $orden = $ordenIngresos > 0 ? $ordenIngresos + 1 : $this->siguienteOrden($padreId);

        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($menuId > 0) {
            DB::table('menu')->where('id', $menuId)->update([
                'menu_id' => $padreId,
                'nombre' => self::MENU_NOMBRE,
                'orden' => $orden,
                'icono' => 'fa-hand-holding-usd',
                'updated_at' => now(),
            ]);

            return $menuId;
        }

        DB::table('menu')
            ->where('menu_id', $padreId)
            ->where('orden', '>=', $orden)
            ->increment('orden');

        return (int) DB::table('menu')->insertGetId([
            'menu_id' => $padreId,
            'nombre' => self::MENU_NOMBRE,
            'url' => self::MENU_URL,
            'orden' => $orden,
            'icono' => 'fa-hand-holding-usd',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function upsertPermisoRol(string $slug, string $nombre, int $menuId, array $rolIds): void
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($permisoId <= 0) {
            $permisoId = (int) DB::table('permiso')->insertGetId([
                'nombre' => mb_substr($nombre, 0, 50),
                'slug' => $slug,
                'menu_id' => $menuId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('permiso')->where('id', $permisoId)->update([
                'nombre' => mb_substr($nombre, 0, 50),
                'menu_id' => $menuId,
                'updated_at' => now(),
            ]);
        }

        foreach ($rolIds as $rolId) {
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

    /**
     * @param  list<string>  $nombres
     * @return list<int>
     */
    private function resolverRolIds(array $nombres): array
    {
        return DB::table('rol')->whereIn('nombre', $nombres)->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function siguienteOrden(int $padreId): int
    {
        return (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
    }
};
