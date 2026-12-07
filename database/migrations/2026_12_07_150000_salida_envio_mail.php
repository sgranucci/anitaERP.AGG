<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salida que envía el PDF por mail al cliente (sin cola ni NAS).
 * La fila «Mail cliente» solo se crea en El Bierzo.
 */
return new class extends Migration
{
    private const NOMBRE = 'Mail cliente';

    public function up(): void
    {
        if (! Schema::hasTable('salida')) {
            return;
        }

        if (! Schema::hasColumn('salida', 'envio_mail')) {
            Schema::table('salida', function (Blueprint $table) {
                $table->boolean('envio_mail')->default(false)->after('sin_impresion');
            });
        }

        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (DB::table('salida')->where('nombre', self::NOMBRE)->exists()) {
            return;
        }

        $fila = [
            'nombre' => self::NOMBRE,
            'ubicacion_impresora_id' => null,
            'comando' => '',
            'sin_impresion' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('salida', 'envio_mail')) {
            $fila['envio_mail'] = true;
        }

        DB::table('salida')->insert($fila);
    }

    public function down(): void
    {
        if (! Schema::hasTable('salida')) {
            return;
        }

        if (Schema::hasColumn('salida', 'envio_mail')) {
            $id = DB::table('salida')->where('nombre', self::NOMBRE)->where('envio_mail', true)->value('id');
            if ($id && Schema::hasTable('seteosalida') && ! DB::table('seteosalida')->where('salida_id', $id)->exists()) {
                $enUsoCopia = Schema::hasTable('comprobante_impresion_copia')
                    && DB::table('comprobante_impresion_copia')->where('salida_id', $id)->exists();
                if (! $enUsoCopia) {
                    DB::table('salida')->where('id', $id)->delete();
                }
            }

            Schema::table('salida', function (Blueprint $table) {
                $table->dropColumn('envio_mail');
            });
        }
    }
};
