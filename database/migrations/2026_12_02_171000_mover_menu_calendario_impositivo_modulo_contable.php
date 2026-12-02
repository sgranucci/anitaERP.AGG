<?php

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mueve «Calendario impositivo» de Configuración por módulo → Contable
 * a Módulo Contable → Presentaciones a organismos (donde están SICORE, IIBB, etc.).
 */
return new class extends Migration
{
    private const MENU_URL = 'contable/calendario-impositivo';

    /** @var list<string> */
    private const HIJOS = [
        'contable/calendario-impositivo/mis-tareas',
        'contable/calendario-impositivo/cargar',
        'contable/calendario-impositivo/tablero',
    ];

    /** @var list<string> */
    private const ROLES = [
        'administrador',
        'Enc-contaduría',
        'Enc-impuestos',
        'Op-impuestos',
        'Enc-admin',
    ];

    public function up(): void
    {
        $moduloId = (int) (DB::table('menu')
            ->where('nombre', 'Módulo Contable')
            ->where('url', '#')
            ->orderBy('id')
            ->value('id') ?? 0);

        $organismosId = (int) (DB::table('menu')
            ->where('menu_id', $moduloId)
            ->where('nombre', 'Presentaciones a organismos')
            ->where('url', '#')
            ->value('id') ?? 0);

        if ($moduloId <= 0 || $organismosId <= 0) {
            return;
        }

        $padreId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($padreId <= 0) {
            return;
        }

        $orden = (int) (DB::table('menu')->where('menu_id', $organismosId)->max('orden') ?? 0) + 1;
        DB::table('menu')->where('id', $padreId)->update([
            'menu_id' => $organismosId,
            'orden' => $orden,
            'icono' => 'fa-calendar-alt',
            'updated_at' => now(),
        ]);

        // Asegurar hijos bajo el padre
        $ordenHijo = 1;
        foreach (self::HIJOS as $url) {
            $hijoId = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
            if ($hijoId <= 0) {
                continue;
            }
            DB::table('menu')->where('id', $hijoId)->update([
                'menu_id' => $padreId,
                'orden' => $ordenHijo++,
                'updated_at' => now(),
            ]);
        }

        $rolIds = DB::table('rol')
            ->whereIn('nombre', self::ROLES)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Propagar menú a Presentaciones + Módulo Contable
        foreach ([$padreId, $organismosId, $moduloId] as $menuId) {
            foreach ($rolIds as $rolId) {
                if ($rolId <= 0) {
                    continue;
                }
                // Enc-admin solo necesita ver el tablero; igual le damos el padre del módulo
                if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                    DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
                }
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        $configId = (int) (DB::table('menu')->where('url', '#config-modulo-contable')->value('id') ?? 0);
        $padreId = (int) (DB::table('menu')->where('url', self::MENU_URL)->value('id') ?? 0);
        if ($configId <= 0 || $padreId <= 0) {
            return;
        }

        DB::table('menu')->where('id', $padreId)->update([
            'menu_id' => $configId,
            'updated_at' => now(),
        ]);

        SuitecrmPermiso::flushCachePermisos();
    }
};
