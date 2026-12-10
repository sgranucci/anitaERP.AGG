<?php

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demoras / fallos, presencialidad, historial e import Actualizar del calendario impositivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('calendario_impositivo_tarea')) {
            Schema::table('calendario_impositivo_tarea', function (Blueprint $table) {
                if (! Schema::hasColumn('calendario_impositivo_tarea', 'anulada')) {
                    $table->boolean('anulada')->default(false)->after('observaciones');
                }
                if (! Schema::hasColumn('calendario_impositivo_tarea', 'dia_asignado_original')) {
                    $table->date('dia_asignado_original')->nullable()->after('dia_asignado');
                }
                if (! Schema::hasColumn('calendario_impositivo_tarea', 'motivo_demora_id')) {
                    $table->unsignedBigInteger('motivo_demora_id')->nullable()->after('anulada');
                }
                if (! Schema::hasColumn('calendario_impositivo_tarea', 'motivo_demora_obs')) {
                    $table->text('motivo_demora_obs')->nullable()->after('motivo_demora_id');
                }
                if (! Schema::hasColumn('calendario_impositivo_tarea', 'demora_estado')) {
                    $table->string('demora_estado', 20)->nullable()->after('motivo_demora_obs');
                }
                if (! Schema::hasColumn('calendario_impositivo_tarea', 'demora_aprobado_por_usuario_id')) {
                    $table->unsignedBigInteger('demora_aprobado_por_usuario_id')->nullable()->after('demora_estado');
                }
                if (! Schema::hasColumn('calendario_impositivo_tarea', 'demora_aprobado_at')) {
                    $table->dateTime('demora_aprobado_at')->nullable()->after('demora_aprobado_por_usuario_id');
                }
            });
        }

        if (! Schema::hasTable('calendario_impositivo_motivo_demora')) {
            Schema::create('calendario_impositivo_motivo_demora', function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 40)->unique();
                $table->string('nombre', 255);
                $table->boolean('cuenta_fallo_inmediato')->default(false);
                $table->boolean('requiere_obs')->default(false);
                $table->boolean('activo')->default(true);
                $table->unsignedInteger('orden')->default(100);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('calendario_impositivo_tarea_historial')) {
            Schema::create('calendario_impositivo_tarea_historial', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tarea_id')->nullable();
                $table->char('periodo', 7);
                $table->unsignedBigInteger('usuario_id');
                $table->string('cambio', 255);
                $table->text('valor_antes')->nullable();
                $table->text('valor_despues')->nullable();
                $table->string('motivo', 500);
                $table->timestamps();

                $table->index(['periodo', 'created_at']);
                $table->foreign('tarea_id')->references('id')->on('calendario_impositivo_tarea')->nullOnDelete();
                $table->foreign('usuario_id')->references('id')->on('usuario');
            });
        }

        if (Schema::hasTable('calendario_impositivo_tarea')
            && Schema::hasColumn('calendario_impositivo_tarea', 'motivo_demora_id')
            && Schema::hasTable('calendario_impositivo_motivo_demora')) {
            try {
                Schema::table('calendario_impositivo_tarea', function (Blueprint $table) {
                    $table->foreign('motivo_demora_id', 'cal_imp_tarea_motivo_demora_fk')
                        ->references('id')->on('calendario_impositivo_motivo_demora');
                    $table->foreign('demora_aprobado_por_usuario_id', 'cal_imp_tarea_demora_aprob_fk')
                        ->references('id')->on('usuario');
                });
            } catch (\Throwable) {
                // FK ya existe en re-runs parciales
            }
        }

        $this->seedMotivosDemora();
        $this->seedConfig();
        $this->seedMenuPresencialidad();
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', 'ver-presencialidad-calendario-impositivo')->value('id') ?? 0);
        if ($permisoId > 0) {
            DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
            DB::table('permiso')->where('id', $permisoId)->delete();
        }
        $menuId = (int) (DB::table('menu')->where('url', 'contable/calendario-impositivo/presencialidad')->value('id') ?? 0);
        if ($menuId > 0) {
            DB::table('menu_rol')->where('menu_id', $menuId)->delete();
            DB::table('menu')->where('id', $menuId)->delete();
        }

        Schema::dropIfExists('calendario_impositivo_tarea_historial');

        if (Schema::hasTable('calendario_impositivo_tarea')) {
            try {
                Schema::table('calendario_impositivo_tarea', function (Blueprint $table) {
                    $table->dropForeign('cal_imp_tarea_motivo_demora_fk');
                    $table->dropForeign('cal_imp_tarea_demora_aprob_fk');
                });
            } catch (\Throwable) {
            }
            Schema::table('calendario_impositivo_tarea', function (Blueprint $table) {
                foreach ([
                    'anulada', 'dia_asignado_original', 'motivo_demora_id', 'motivo_demora_obs',
                    'demora_estado', 'demora_aprobado_por_usuario_id', 'demora_aprobado_at',
                ] as $col) {
                    if (Schema::hasColumn('calendario_impositivo_tarea', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('calendario_impositivo_motivo_demora');

        foreach ([
            'presencialidad_rango_base',
            'presencialidad_rango_medio',
            'presencialidad_rango_alto',
            'presencialidad_aplica_desde',
            'alertas_referente_emails',
        ] as $clave) {
            DB::table('calendario_impositivo_config')->where('clave', $clave)->delete();
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function seedMotivosDemora(): void
    {
        if (! Schema::hasTable('calendario_impositivo_motivo_demora')) {
            return;
        }
        $now = now();
        $motivos = [
            ['arca_caida', 'ARCA caída', false, false, 10],
            ['erp_caido', 'ERP caído', false, false, 20],
            ['sin_respuesta_programador', 'Sin respuesta del programador', false, false, 30],
            ['info_no_enviada', 'Información no enviada a tiempo por quien la suministra', false, false, 40],
            ['demora_propia', 'Demora propia (sin justificar)', true, false, 50],
            ['otro', 'Otro (detallar en observación)', false, true, 60],
        ];
        foreach ($motivos as [$codigo, $nombre, $inmediato, $obs, $orden]) {
            if (DB::table('calendario_impositivo_motivo_demora')->where('codigo', $codigo)->exists()) {
                continue;
            }
            DB::table('calendario_impositivo_motivo_demora')->insert([
                'codigo' => $codigo,
                'nombre' => $nombre,
                'cuenta_fallo_inmediato' => $inmediato ? 1 : 0,
                'requiere_obs' => $obs ? 1 : 0,
                'activo' => 1,
                'orden' => $orden,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function seedConfig(): void
    {
        if (! Schema::hasTable('calendario_impositivo_config')) {
            return;
        }
        $now = now();
        $configs = [
            'presencialidad_rango_base' => '0-1',
            'presencialidad_rango_medio' => '2-3',
            'presencialidad_rango_alto' => '4+',
            'presencialidad_aplica_desde' => '2027-01',
            'alertas_referente_emails' => '',
        ];
        foreach ($configs as $clave => $valor) {
            if (DB::table('calendario_impositivo_config')->where('clave', $clave)->exists()) {
                continue;
            }
            DB::table('calendario_impositivo_config')->insert([
                'clave' => $clave,
                'valor' => $valor,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function seedMenuPresencialidad(): void
    {
        $padreId = (int) (DB::table('menu')->where('url', 'contable/calendario-impositivo')->value('id') ?? 0);
        if ($padreId <= 0) {
            return;
        }

        $url = 'contable/calendario-impositivo/presencialidad';
        $menuId = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
        if ($menuId === 0) {
            $orden = (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
            $menuId = (int) DB::table('menu')->insertGetId([
                'menu_id' => $padreId,
                'nombre' => 'Presencialidad',
                'url' => $url,
                'orden' => $orden,
                'icono' => 'fa-building',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $slug = 'ver-presencialidad-calendario-impositivo';
        $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($permisoId === 0) {
            $permisoId = (int) DB::table('permiso')->insertGetId([
                'nombre' => 'Ver presencialidad calendario impositivo',
                'slug' => $slug,
                'menu_id' => $padreId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $rolesFull = DB::table('rol')
            ->whereIn('nombre', ['administrador', 'Enc-contaduría', 'Enc-impuestos'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $opId = (int) (DB::table('rol')->where('nombre', 'Op-impuestos')->value('id') ?? 0);

        foreach (array_filter(array_merge($rolesFull, [$opId])) as $rolId) {
            if ($rolId <= 0) {
                continue;
            }
            if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
            }
            if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                DB::table('permiso_rol')->insert(['permiso_id' => $permisoId, 'rol_id' => $rolId]);
            }
        }

        // Op-impuestos: quitar menú Cargar/Tablero del rol genérico (solo responsable por Access).
        // Se dejan los permisos; el controller aborta 403. Menú se filtra en nav por Access.
        // No borramos menu_rol de Op para Cargar/Tablero: el nav ya oculta sin puedeCargar.
    }
};
