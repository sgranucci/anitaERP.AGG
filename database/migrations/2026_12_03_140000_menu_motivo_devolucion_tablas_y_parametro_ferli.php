<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ferli: Motivos de devolución visibles en Tablas de ventas + flag en Configuración general (Ventas).
 */
return new class extends Migration
{
    private const MENU_URL = 'ventas/facturacion-local/motivos-devolucion';

    private const MENU_NOMBRE = 'Motivos de devolución';

    /** @var list<string> */
    private const ROLES_TABLAS = [
        'administrador',
        'Enc-admin',
        'Enc-contaduría',
        'Admin-ventas',
        'Ventas',
        'Oficina',
        'Enc-sistemas',
    ];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        $this->asegurarMenuEnTablasVentas();
        $this->sembrarParametro();
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        if (Schema::hasTable('parametro_sistema')) {
            DB::table('parametro_sistema')
                ->where('clave', ParametroSistemaSupport::CLAVE_NC_MOTIVO_DEVOLUCION_FABRICA)
                ->delete();
            Cache::forget('parametro_sistema.mapa');
        }

        $tablasId = (int) (DB::table('menu')
            ->where('nombre', 'Tablas de ventas')
            ->where('url', '#')
            ->value('id') ?? 0);
        if ($tablasId > 0) {
            $menuId = (int) (DB::table('menu')
                ->where('url', self::MENU_URL)
                ->where('menu_id', $tablasId)
                ->value('id') ?? 0);
            if ($menuId > 0) {
                $configId = (int) (DB::table('menu')->where('url', '#config-modulo-ventas')->value('id') ?? 0);
                if ($configId > 0) {
                    DB::table('menu')->where('id', $menuId)->update([
                        'menu_id' => $configId,
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function asegurarMenuEnTablasVentas(): void
    {
        $tablasId = (int) (DB::table('menu')
            ->where('nombre', 'Tablas de ventas')
            ->where('url', '#')
            ->value('id') ?? 0);
        if ($tablasId <= 0) {
            return;
        }

        $yaEnTablas = (int) (DB::table('menu')
            ->where('url', self::MENU_URL)
            ->where('menu_id', $tablasId)
            ->value('id') ?? 0);

        $orden = (int) (DB::table('menu')->where('menu_id', $tablasId)->max('orden') ?? 0) + 1;

        if ($yaEnTablas > 0) {
            DB::table('menu')->where('id', $yaEnTablas)->update([
                'nombre' => self::MENU_NOMBRE,
                'orden' => $orden,
                'updated_at' => now(),
            ]);
            $this->asignarRolesMenu($yaEnTablas);
            $this->asignarRolesMenu($tablasId);

            return;
        }

        // Preferir reubicar el ítem canónico de Configuración → Ventas (no el atajo FL).
        $configId = (int) (DB::table('menu')->where('url', '#config-modulo-ventas')->value('id') ?? 0);
        $canonicoId = 0;
        if ($configId > 0) {
            $canonicoId = (int) (DB::table('menu')
                ->where('url', self::MENU_URL)
                ->where('menu_id', $configId)
                ->value('id') ?? 0);
        }

        if ($canonicoId > 0) {
            DB::table('menu')->where('id', $canonicoId)->update([
                'menu_id' => $tablasId,
                'nombre' => self::MENU_NOMBRE,
                'orden' => $orden,
                'updated_at' => now(),
            ]);
            $this->asignarRolesMenu($canonicoId);
            $this->asignarRolesMenu($tablasId);

            return;
        }

        $menuId = (int) DB::table('menu')->insertGetId([
            'menu_id' => $tablasId,
            'nombre' => self::MENU_NOMBRE,
            'url' => self::MENU_URL,
            'orden' => $orden,
            'icono' => 'fa-undo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->asignarRolesMenu($menuId);
        $this->asignarRolesMenu($tablasId);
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

    private function asignarRolesMenu(int $menuId): void
    {
        if ($menuId <= 0) {
            return;
        }
        foreach (self::ROLES_TABLAS as $nombre) {
            $rolId = (int) (DB::table('rol')->where('nombre', $nombre)->value('id') ?? 0);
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
};
