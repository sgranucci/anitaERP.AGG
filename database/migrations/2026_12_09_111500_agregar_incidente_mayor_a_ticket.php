<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marca nativa de incidente mayor sobre ticket.
 * Migra la convención manual "[IM]" del título.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ticket')) {
            return;
        }

        Schema::table('ticket', function (Blueprint $table) {
            if (! Schema::hasColumn('ticket', 'es_incidente_mayor')) {
                $table->boolean('es_incidente_mayor')->default(false)->after('estado_ticket');
                $table->index('es_incidente_mayor', 'ticket_es_incidente_mayor_index');
            }
            if (! Schema::hasColumn('ticket', 'im_marcado_at')) {
                $table->dateTime('im_marcado_at')->nullable()->after('es_incidente_mayor');
            }
            if (! Schema::hasColumn('ticket', 'im_marcado_por_usuario_id')) {
                $table->unsignedBigInteger('im_marcado_por_usuario_id')->nullable()->after('im_marcado_at');
                $table->foreign('im_marcado_por_usuario_id', 'fk_ticket_im_marcado_por')
                    ->references('id')
                    ->on('usuario')
                    ->nullOnDelete();
            }
        });

        $this->backfillDesdeTitulo();
    }

    public function down(): void
    {
        if (! Schema::hasTable('ticket')) {
            return;
        }

        Schema::table('ticket', function (Blueprint $table) {
            if (Schema::hasColumn('ticket', 'im_marcado_por_usuario_id')) {
                try {
                    $table->dropForeign('fk_ticket_im_marcado_por');
                } catch (\Throwable $e) {
                    // FK ausente en algún entorno
                }
            }
            if (Schema::hasColumn('ticket', 'es_incidente_mayor')) {
                try {
                    $table->dropIndex('ticket_es_incidente_mayor_index');
                } catch (\Throwable $e) {
                    // índice ausente
                }
            }

            $cols = array_values(array_filter([
                Schema::hasColumn('ticket', 'es_incidente_mayor') ? 'es_incidente_mayor' : null,
                Schema::hasColumn('ticket', 'im_marcado_at') ? 'im_marcado_at' : null,
                Schema::hasColumn('ticket', 'im_marcado_por_usuario_id') ? 'im_marcado_por_usuario_id' : null,
            ]));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }

    private function backfillDesdeTitulo(): void
    {
        if (! Schema::hasColumn('ticket', 'es_incidente_mayor')) {
            return;
        }

        $ahora = now();
        $filas = DB::table('ticket')
            ->where('titulo', 'like', '[IM]%')
            ->where(function ($q) {
                $q->whereNull('es_incidente_mayor')->orWhere('es_incidente_mayor', 0);
            })
            ->get(['id', 'titulo', 'usuario_id', 'created_at']);

        foreach ($filas as $fila) {
            $tituloLimpio = preg_replace('/^\s*\[IM\]\s*/i', '', (string) ($fila->titulo ?? ''));
            $tituloLimpio = trim((string) $tituloLimpio);
            if ($tituloLimpio === '') {
                $tituloLimpio = (string) ($fila->titulo ?? '');
            }

            DB::table('ticket')->where('id', (int) $fila->id)->update([
                'es_incidente_mayor' => 1,
                'im_marcado_at' => $fila->created_at ?: $ahora,
                'im_marcado_por_usuario_id' => ((int) ($fila->usuario_id ?? 0)) ?: null,
                'titulo' => $tituloLimpio,
                'updated_at' => $ahora,
            ]);
        }
    }
};
