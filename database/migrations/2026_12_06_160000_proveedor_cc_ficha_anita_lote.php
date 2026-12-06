<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lote de import historial de ficha Anita → proveedor_cuentacorriente.
 * Permite revertir todo lo creado por una corrida sin tocar la deuda previa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('proveedor_cc_ficha_anita_lote')) {
            Schema::create('proveedor_cc_ficha_anita_lote', function (Blueprint $table) {
                $table->id();
                $table->string('csv_path', 512)->nullable();
                $table->date('desde')->nullable();
                $table->date('hasta')->nullable();
                $table->unsignedBigInteger('empresa_id')->nullable();
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->string('estado', 20)->default('dry_run');
                $table->unsignedInteger('cc_creadas')->default(0);
                $table->unsignedInteger('apps_creadas')->default(0);
                $table->json('stats')->nullable();
                $table->timestamp('ejecutado_at')->nullable();
                $table->timestamp('revertido_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('proveedor_cc_ficha_anita_lote_item')) {
            Schema::create('proveedor_cc_ficha_anita_lote_item', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lote_id');
                $table->string('tipo', 20); // cc | aplicacion
                $table->unsignedBigInteger('record_id');
                $table->string('proveedor_codigo', 20)->nullable();
                $table->string('clave', 120)->nullable();
                $table->timestamps();

                $table->foreign('lote_id', 'fk_ficha_anita_lote_item_lote')
                    ->references('id')->on('proveedor_cc_ficha_anita_lote')
                    ->onDelete('cascade');
                $table->index(['lote_id', 'tipo'], 'idx_ficha_anita_lote_item_tipo');
                $table->index(['tipo', 'record_id'], 'idx_ficha_anita_lote_item_record');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedor_cc_ficha_anita_lote_item');
        Schema::dropIfExists('proveedor_cc_ficha_anita_lote');
    }
};
