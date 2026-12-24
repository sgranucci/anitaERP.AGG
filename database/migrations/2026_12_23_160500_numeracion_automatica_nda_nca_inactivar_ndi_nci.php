<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tipotransaccion_compra', 'numeracion_automatica')) {
            Schema::table('tipotransaccion_compra', function (Blueprint $table) {
                $table->boolean('numeracion_automatica')
                    ->default(false)
                    ->after('es_factura_importacion');
            });
        }

        DB::table('tipotransaccion_compra')
            ->whereIn('abreviatura', ['NDA', 'NCA'])
            ->update([
                'numeracion_automatica' => true,
                'estado' => 'A',
            ]);

        DB::table('tipotransaccion_compra')
            ->whereIn('abreviatura', ['NDI', 'NCI'])
            ->update([
                'estado' => 'I',
            ]);
    }

    public function down(): void
    {
        DB::table('tipotransaccion_compra')
            ->where('abreviatura', 'NDI')
            ->update(['estado' => 'A']);

        if (Schema::hasColumn('tipotransaccion_compra', 'numeracion_automatica')) {
            Schema::table('tipotransaccion_compra', function (Blueprint $table) {
                $table->dropColumn('numeracion_automatica');
            });
        }
    }
};
