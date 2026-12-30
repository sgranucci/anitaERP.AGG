<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ordencompra_novedad')) {
            return;
        }

        Schema::create('ordencompra_novedad', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ordencompra_id');
            $table->foreign('ordencompra_id', 'fk_oc_novedad_oc')
                ->references('id')->on('ordencompra')->onDelete('cascade');
            $table->unsignedBigInteger('ordencompra_articulo_id')->nullable();
            $table->string('tipo', 30);
            $table->string('valor_anterior', 120)->nullable();
            $table->string('valor_nuevo', 120)->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->foreign('usuario_id', 'fk_oc_novedad_usuario')
                ->references('id')->on('usuario')->nullOnDelete();
            $table->dateTime('fecha');
            $table->timestamps();
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->index(['ordencompra_id', 'tipo'], 'idx_oc_novedad_oc_tipo');
            $table->index(['tipo', 'ordencompra_id'], 'idx_oc_novedad_tipo_oc');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordencompra_novedad');
    }
};
