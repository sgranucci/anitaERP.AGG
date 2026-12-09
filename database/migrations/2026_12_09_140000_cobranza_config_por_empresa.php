<?php

use App\Support\Caja\CobranzaGrabacionConfigSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cobranza: al grabar, precarga o confirmada, por empresa.
 * AGG nace en precarga. El resto nace confirmada al grabar.
 * Se cambia por empresa en Configuración → Caja → Configuración de cobranzas.
 */
return new class extends Migration
{
    private const MENU_URL = 'caja/cobranza/configuracion';

    private const MENU_NOMBRE = 'Configuración de cobranzas';

    private const GRUPO_URL = '#configuracion-por-modulo';

    private const MODULO_URL = '#config-modulo-caja';

    /** @var list<array{nombre:string,slug:string}> */
    private const PERMISOS = [
        ['nombre' => 'Editar configuración cobranzas', 'slug' => 'editar-configuracion-cobranza'],
        ['nombre' => 'Actualizar configuración cobranzas', 'slug' => 'actualizar-configuracion-cobranza'],
    ];

    /** @var list<string> */
    private const ROLES = [
        'administrador',
        'Enc-admin',
        'Enc-contaduría',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('cobranza_config')) {
            Schema::create('cobranza_config', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id')->unique();
                $table->string('grabacion', 20)->default(CobranzaGrabacionConfigSupport::CON_PRECARGA);
                $table->timestamps();

                $table->foreign('empresa_id', 'fk_cobranza_cfg_empresa')
                    ->references('id')->on('empresa')->onDelete('restrict');
            });
        }

        $this->sembrarPrecarga();
        $this->sembrarMenu();
    }

    public function down(): void
    {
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

        Schema::dropIfExists('cobranza_config');
        SuitecrmPermiso::flushCachePermisos();
    }

    private function sembrarPrecarga(): void
    {
        if (! Schema::hasTable('empresa') || ! Schema::hasTable('cobranza_config')) {
            return;
        }

        $grabacion = EntornoEmpresaSupport::esAgg()
            ? CobranzaGrabacionConfigSupport::CON_PRECARGA
            : CobranzaGrabacionConfigSupport::SIN_PRECARGA;
        $existentes = DB::table('cobranza_config')->pluck('empresa_id')->map(static fn ($id) => (int) $id)->all();
        $ahora = now();
        foreach (DB::table('empresa')->pluck('id') as $empresaId) {
            $empresaId = (int) $empresaId;
            if ($empresaId <= 0 || in_array($empresaId, $existentes, true)) {
                continue;
            }
            DB::table('cobranza_config')->insert([
                'empresa_id' => $empresaId,
                'grabacion' => $grabacion,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    private function sembrarMenu(): void
    {
        if (! Schema::hasTable('menu') || ! Schema::hasTable('permiso')) {
            return;
        }

        $grupoId = (int) (DB::table('menu')->where('url', self::GRUPO_URL)->value('id') ?? 0);
        if ($grupoId <= 0) {
            return;
        }

        $moduloCajaId = (int) (DB::table('menu')->where('url', self::MODULO_URL)->value('id') ?? 0);
        if ($moduloCajaId <= 0) {
            $moduloCajaId = (int) DB::table('menu')->insertGetId([
                'menu_id' => $grupoId,
                'nombre' => 'Caja',
                'url' => self::MODULO_URL,
                'orden' => $this->siguienteOrden($grupoId),
                'icono' => 'fa-building',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $menuId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($menuId <= 0) {
            $menuId = (int) DB::table('menu')->insertGetId([
                'menu_id' => $moduloCajaId,
                'nombre' => self::MENU_NOMBRE,
                'url' => self::MENU_URL,
                'orden' => $this->siguienteOrden($moduloCajaId),
                'icono' => 'fa-cog',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('menu')->where('id', $menuId)->update([
                'menu_id' => $moduloCajaId,
                'nombre' => self::MENU_NOMBRE,
                'icono' => 'fa-cog',
                'updated_at' => now(),
            ]);
        }

        $rolIds = DB::table('rol')->whereIn('nombre', self::ROLES)->pluck('id')
            ->map(static fn ($id) => (int) $id)->unique()->values()->all();

        $this->asignarRoles($menuId, $rolIds);
        $this->asignarRoles($moduloCajaId, $rolIds);
        $this->asignarRoles($grupoId, $rolIds);

        $configRootId = (int) (DB::table('menu')->where('nombre', 'Configuración')->where(function ($q) {
            $q->where('menu_id', 0)->orWhereNull('menu_id');
        })->value('id') ?? 0);
        if ($configRootId > 0) {
            $this->asignarRoles($configRootId, $rolIds);
        }

        foreach (self::PERMISOS as $permiso) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $permiso['slug'])->value('id') ?? 0);
            if ($permisoId <= 0) {
                $permisoId = (int) DB::table('permiso')->insertGetId([
                    'nombre' => $permiso['nombre'],
                    'slug' => $permiso['slug'],
                    'menu_id' => $menuId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('permiso')->where('id', $permisoId)->update([
                    'nombre' => $permiso['nombre'],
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

        SuitecrmPermiso::flushCachePermisos();
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function asignarRoles(int $menuId, array $rolIds): void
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

    private function siguienteOrden(int $padreId): int
    {
        return (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
    }
};
