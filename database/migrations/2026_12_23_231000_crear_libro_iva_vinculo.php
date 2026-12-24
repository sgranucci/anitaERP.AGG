<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Libro IVA Digital, V10: asiento manual vinculado al comprobante de tesorería que tiene el resto
 * (por ejemplo, el gasto en el asiento y el IVA en el ICO). Se valida el conjunto.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('libro_iva_vinculo')) {
            return;
        }
        Schema::create('libro_iva_vinculo', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('empresa_id');
            $table->unsignedBigInteger('asiento_id');
            $table->unsignedBigInteger('comprobante_proveedor_id');
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->timestamps();
            $table->unique(['asiento_id', 'comprobante_proveedor_id'], 'lid_vinculo_unico');
            $table->index('comprobante_proveedor_id', 'lid_vinculo_cp_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('libro_iva_vinculo');
    }
};
