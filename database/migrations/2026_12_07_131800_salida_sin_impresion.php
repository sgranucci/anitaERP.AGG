<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salida que no envía a cola. Se asigna en Configura salida; el código no conoce vendedores.
 * La fila «Sin impresión» solo se crea en El Bierzo.
 */
return new class extends Migration
{
    private const NOMBRE = 'Sin impresión';

    public function up(): void
    {
        if (! Schema::hasTable('salida')) {
            return;
        }

        if (! Schema::hasColumn('salida', 'sin_impresion')) {
            Schema::table('salida', function (Blueprint $table) {
                $table->boolean('sin_impresion')->default(false)->after('comando');
            });
        }

        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (DB::table('salida')->where('nombre', self::NOMBRE)->exists()) {
            return;
        }

        DB::table('salida')->insert([
            'nombre' => self::NOMBRE,
            'ubicacion_impresora_id' => null,
            'comando' => '',
            'sin_impresion' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('salida') || ! Schema::hasColumn('salida', 'sin_impresion')) {
            return;
        }

        $id = DB::table('salida')->where('nombre', self::NOMBRE)->where('sin_impresion', true)->value('id');
        if ($id && Schema::hasTable('seteosalida') && ! DB::table('seteosalida')->where('salida_id', $id)->exists()) {
            DB::table('salida')->where('id', $id)->delete();
        }

        Schema::table('salida', function (Blueprint $table) {
            $table->dropColumn('sin_impresion');
        });
    }
};
