<?php

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deja Cargar/Tablero/Admin solo a Enc-impuestos (y admin/contaduría).
 * Asigna Enc-impuestos a gsurace (responsable) para el menú.
 * Op-impuestos conserva Mis tareas + cerrar.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const SLUGS_RESP = [
        'cargar-calendario-impositivo',
        'administrar-calendario-impositivo',
        'ver-tablero-calendario-impositivo',
    ];

    public function up(): void
    {
        $opId = (int) (DB::table('rol')->where('nombre', 'Op-impuestos')->value('id') ?? 0);
        if ($opId > 0) {
            foreach (self::SLUGS_RESP as $slug) {
                $pid = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
                if ($pid > 0) {
                    DB::table('permiso_rol')->where('permiso_id', $pid)->where('rol_id', $opId)->delete();
                }
            }
            foreach ([
                'contable/calendario-impositivo/cargar',
                'contable/calendario-impositivo/tablero',
            ] as $url) {
                $mid = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
                if ($mid > 0) {
                    DB::table('menu_rol')->where('menu_id', $mid)->where('rol_id', $opId)->delete();
                }
            }
        }

        $encId = (int) (DB::table('rol')->where('nombre', 'Enc-impuestos')->value('id') ?? 0);
        $gsuraceId = (int) (DB::table('usuario')->where('usuario', 'gsurace')->value('id') ?? 0);
        if ($encId > 0 && $gsuraceId > 0) {
            if (! DB::table('usuario_rol')->where('usuario_id', $gsuraceId)->where('rol_id', $encId)->exists()) {
                DB::table('usuario_rol')->insert([
                    'usuario_id' => $gsuraceId,
                    'rol_id' => $encId,
                ]);
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        // no-op: no quitamos Enc-impuestos a gsurace al revertir
    }
};
