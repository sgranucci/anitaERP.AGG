<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Maestro SENASA de importación por artículo (espejo Anita ventas.stkmimp).
 * Un registro por artículo; se actualiza al cambiar lote/certificado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('articulo_dato_importacion')) {
            return;
        }

        Schema::create('articulo_dato_importacion', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('articulo_id')->unique();
            $table->string('certificado', 30)->nullable();
            $table->string('procedencia', 80)->nullable();
            $table->string('codigo_senasa_texto', 20)->nullable();
            $table->string('lote', 10)->nullable();
            $table->date('fecha_elaboracion')->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->timestamps();

            $table->foreign('articulo_id')
                ->references('id')
                ->on('articulo')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articulo_dato_importacion');
    }
};
