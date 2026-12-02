<?php

declare(strict_types=1);

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Libro diario: criterios de agrupación virtual por módulo (V/C/T/OTROS)
 * + menú reporte y config bajo Contable.
 */
return new class extends Migration
{
    private const URL_REPORTE = 'contable/libro-diario';

    private const URL_CONFIG = 'contable/libro-diario-agrupacion';

    private const MENU_REPORTES = 'Reportes Contables';

    private const MENU_CONFIG_MODULO = '#config-modulo-contable';

    /** @var list<string> */
    private const ROLES = ['administrador', 'Enc-contaduría'];

    /** @var list<array{0: string, 1: string}> */
    private const PERMISOS = [
        ['Listar libro diario', 'listar-libro-diario'],
        ['Listar agrupación libro diario', 'listar-libro-diario-agrupacion'],
        ['Editar agrupación libro diario', 'editar-libro-diario-agrupacion'],
        ['Actualizar agrupación libro diario', 'actualizar-libro-diario-agrupacion'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('libro_diario_agrupacion_config')) {
            Schema::create('libro_diario_agrupacion_config', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id')->nullable();
                $table->string('modulo', 10);
                $table->string('modo', 30)->default('por_operacion');
                $table->boolean('separar_por_moneda')->default(true);
                $table->timestamps();

                $table->unique(['empresa_id', 'modulo'], 'uk_libro_diario_agrup_emp_mod');
                $table->foreign('empresa_id', 'fk_libro_diario_agrup_empresa')
                    ->references('id')->on('empresa')->onDelete('cascade');
            });
        }

        $this->sembrarDefaultsGlobales();
        $this->altaMenuYPermisos();
    }

    public function down(): void
    {
        $permisoIds = DB::table('permiso')
            ->whereIn('slug', array_column(self::PERMISOS, 1))
            ->pluck('id');
        if ($permisoIds->isNotEmpty()) {
            DB::table('permiso_rol')->whereIn('permiso_id', $permisoIds)->delete();
            DB::table('permiso')->whereIn('id', $permisoIds)->delete();
        }

        foreach ([self::URL_REPORTE, self::URL_CONFIG] as $url) {
            $menuIds = DB::table('menu')->where('url', $url)->pluck('id');
            if ($menuIds->isNotEmpty()) {
                DB::table('menu_rol')->whereIn('menu_id', $menuIds)->delete();
                DB::table('menu')->whereIn('id', $menuIds)->delete();
            }
        }

        Schema::dropIfExists('libro_diario_agrupacion_config');
        SuitecrmPermiso::flushCachePermisos();
    }

    private function sembrarDefaultsGlobales(): void
    {
        $defaults = [
            ['modulo' => 'V', 'modo' => 'resumido_mensual', 'separar_por_moneda' => true],
            ['modulo' => 'C', 'modo' => 'resumido_mensual', 'separar_por_moneda' => true],
            ['modulo' => 'T', 'modo' => 'por_operacion', 'separar_por_moneda' => true],
            ['modulo' => 'OTROS', 'modo' => 'por_operacion', 'separar_por_moneda' => true],
        ];

        foreach ($defaults as $fila) {
            $existe = DB::table('libro_diario_agrupacion_config')
                ->whereNull('empresa_id')
                ->where('modulo', $fila['modulo'])
                ->exists();
            if ($existe) {
                continue;
            }
            DB::table('libro_diario_agrupacion_config')->insert([
                'empresa_id' => null,
                'modulo' => $fila['modulo'],
                'modo' => $fila['modo'],
                'separar_por_moneda' => $fila['separar_por_moneda'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function altaMenuYPermisos(): void
    {
        $rolIds = $this->resolverRolIds();
        if ($rolIds === []) {
            return;
        }

        $reportesId = $this->resolverMenuReportesId();
        $configModuloId = (int) (DB::table('menu')->where('url', self::MENU_CONFIG_MODULO)->value('id') ?? 0);

        $menuReporte = 0;
        if ($reportesId > 0) {
            $orden = (int) (DB::table('menu')->where('menu_id', $reportesId)->max('orden') ?? 0) + 1;
            $menuReporte = $this->upsertMenu(self::URL_REPORTE, 'Libro diario', $reportesId, $orden, 'fa-book');
            $this->propagarMenuRolAAncestros($menuReporte, $rolIds);
        }

        $menuConfig = 0;
        if ($configModuloId > 0) {
            $ordenCfg = (int) (DB::table('menu')->where('menu_id', $configModuloId)->max('orden') ?? 0) + 1;
            $menuConfig = $this->upsertMenu(
                self::URL_CONFIG,
                'Agrupación libro diario',
                $configModuloId,
                $ordenCfg,
                'fa-object-group'
            );
            $this->propagarMenuRolAAncestros($menuConfig, $rolIds);
        }

        foreach (self::PERMISOS as [$nombre, $slug]) {
            $menuRef = str_contains($slug, 'agrupacion') ? $menuConfig : $menuReporte;
            $permisoId = $this->upsertPermiso($nombre, $slug, $menuRef > 0 ? $menuRef : null);
            foreach ($rolIds as $rolId) {
                DB::table('permiso_rol')->updateOrInsert(
                    ['permiso_id' => $permisoId, 'rol_id' => $rolId],
                    []
                );
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function resolverMenuReportesId(): int
    {
        $id = (int) (DB::table('menu')
            ->where('nombre', self::MENU_REPORTES)
            ->where('url', '#')
            ->orderBy('id')
            ->value('id') ?? 0);
        if ($id > 0) {
            return $id;
        }

        return (int) (DB::table('menu')
            ->where('nombre', 'Módulo Contable')
            ->where('url', '#')
            ->orderBy('id')
            ->value('id') ?? 0);
    }

    /**
     * @return list<int>
     */
    private function resolverRolIds(): array
    {
        $ids = [];
        foreach (self::ROLES as $nombre) {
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
    private function propagarMenuRolAAncestros(int $menuId, array $rolIds): void
    {
        $actual = $menuId;
        $guardia = 0;
        while ($actual > 0 && $guardia < 10) {
            foreach ($rolIds as $rolId) {
                DB::table('menu_rol')->updateOrInsert(
                    ['menu_id' => $actual, 'rol_id' => $rolId],
                    []
                );
            }
            $actual = (int) (DB::table('menu')->where('id', $actual)->value('menu_id') ?? 0);
            $guardia++;
        }
    }

    private function upsertMenu(string $url, string $nombre, int $padre, int $orden, string $icono): int
    {
        $id = (int) (DB::table('menu')->where('url', $url)->where('menu_id', $padre)->value('id') ?? 0);
        if ($id === 0) {
            $id = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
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

    private function upsertPermiso(string $nombre, string $slug, ?int $menuId): int
    {
        $id = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        $payload = [
            'nombre' => $nombre,
            'updated_at' => now(),
        ];
        if ($menuId !== null && $menuId > 0 && Schema::hasColumn('permiso', 'menu_id')) {
            $payload['menu_id'] = $menuId;
        }

        if ($id > 0) {
            DB::table('permiso')->where('id', $id)->update($payload);

            return $id;
        }

        $payload['slug'] = $slug;
        $payload['created_at'] = now();

        return (int) DB::table('permiso')->insertGetId($payload);
    }
};
