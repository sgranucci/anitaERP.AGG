<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crown: CC y caja propios del online (Del Río / Betsur / Apuestas).
 *
 * Hasta ahora FOL/COL tomaban centrocosto_id y cuentacaja de la primera sala
 * activa (CIP → CC 210 + efectivo CIP). Ese par es de slots/tesoro de sala;
 * no aplica a online.
 *
 * Semilla inicial (códigos de negocio ya cargados en maestros):
 * CC 1101 / 1701 / 2001 y caja 902 → 310415000.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        if (! Schema::hasTable('facturacion_juego_parametro')) {
            return;
        }

        Schema::table('facturacion_juego_parametro', function (Blueprint $table) {
            if (! Schema::hasColumn('facturacion_juego_parametro', 'cuentacaja_online_id')) {
                $table->unsignedBigInteger('cuentacaja_online_id')->nullable()->after('sucursal_apuestas');
            }
            if (! Schema::hasColumn('facturacion_juego_parametro', 'centrocosto_del_rio_id')) {
                $table->unsignedBigInteger('centrocosto_del_rio_id')->nullable()->after('cuentacaja_online_id');
            }
            if (! Schema::hasColumn('facturacion_juego_parametro', 'centrocosto_betsur_id')) {
                $table->unsignedBigInteger('centrocosto_betsur_id')->nullable()->after('centrocosto_del_rio_id');
            }
            if (! Schema::hasColumn('facturacion_juego_parametro', 'centrocosto_apuestas_id')) {
                $table->unsignedBigInteger('centrocosto_apuestas_id')->nullable()->after('centrocosto_betsur_id');
            }
        });

        $cajaOnlineId = DB::table('cuentacaja')->where('codigo', '902')->value('id');
        $ccDelRio = DB::table('centrocosto')->where('codigo', '1101')->value('id');
        $ccBetsur = DB::table('centrocosto')->where('codigo', '1701')->value('id');
        $ccApuestas = DB::table('centrocosto')->where('codigo', '2001')->value('id');

        $update = array_filter([
            'cuentacaja_online_id' => $cajaOnlineId ? (int) $cajaOnlineId : null,
            'centrocosto_del_rio_id' => $ccDelRio ? (int) $ccDelRio : null,
            'centrocosto_betsur_id' => $ccBetsur ? (int) $ccBetsur : null,
            'centrocosto_apuestas_id' => $ccApuestas ? (int) $ccApuestas : null,
            'updated_at' => now(),
        ], static fn ($v) => $v !== null);

        if ($update !== []) {
            DB::table('facturacion_juego_parametro')->orderBy('id')->limit(1)->update($update);
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        if (! Schema::hasTable('facturacion_juego_parametro')) {
            return;
        }

        $cols = array_values(array_filter([
            'centrocosto_apuestas_id',
            'centrocosto_betsur_id',
            'centrocosto_del_rio_id',
            'cuentacaja_online_id',
        ], static fn (string $col): bool => Schema::hasColumn('facturacion_juego_parametro', $col)));

        if ($cols !== []) {
            Schema::table('facturacion_juego_parametro', function (Blueprint $table) use ($cols) {
                $table->dropColumn($cols);
            });
        }
    }
};
