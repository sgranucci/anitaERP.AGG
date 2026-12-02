<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mapeo actividad ARCA → código de retención de ganancias (RG 830).
 * Fuente operativa: Excel de Impuestos; importable vía artisan (dry-run primero).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('actividad_arca_retencion_ganancia')) {
            return;
        }

        Schema::create('actividad_arca_retencion_ganancia', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('actividad_id');
            $table->string('nombre', 255);
            // A=Ambos, H=Persona humana, J=Persona jurídica
            $table->string('tipo_persona', 1)->default('A');
            $table->string('retiene', 1)->nullable();
            $table->string('condicion_ganancia', 1)->nullable();
            $table->unsignedBigInteger('retencionganancia_id')->nullable();
            // normal | alta_pendiente
            $table->string('accion', 30)->default('normal');
            $table->boolean('activo')->default(true);
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(['actividad_id', 'tipo_persona'], 'uq_act_arca_ret_gan_act_tipo');
            $table->index('actividad_id', 'idx_act_arca_ret_gan_actividad');
            $table->index('retencionganancia_id', 'idx_act_arca_ret_gan_ret');

            $table->foreign('retencionganancia_id', 'fk_act_arca_ret_gan_retencion')
                ->references('id')
                ->on('retencionganancia')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actividad_arca_retencion_ganancia');
    }
};
