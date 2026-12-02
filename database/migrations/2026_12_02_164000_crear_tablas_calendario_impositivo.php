<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tablas del módulo Calendario impositivo y KPI (sector Impuestos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendario_impositivo_config', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 64)->unique();
            $table->text('valor')->nullable();
            $table->timestamps();
        });

        Schema::create('calendario_impositivo_colaboradora', function (Blueprint $table) {
            $table->id();
            $table->string('hoja_nombre', 80);
            $table->unsignedBigInteger('usuario_id');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique('hoja_nombre');
            $table->foreign('usuario_id')->references('id')->on('usuario');
        });

        Schema::create('calendario_impositivo_perfil', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usuario_id');
            $table->string('perfil', 20); // colaboradora | responsable | gerencia
            $table->timestamps();

            $table->unique(['usuario_id', 'perfil']);
            $table->foreign('usuario_id')->references('id')->on('usuario');
        });

        Schema::create('calendario_impositivo_carga', function (Blueprint $table) {
            $table->id();
            $table->char('periodo', 7); // MM-YYYY
            $table->string('archivo_nombre', 255)->nullable();
            $table->unsignedBigInteger('usuario_id');
            $table->timestamps();

            $table->unique('periodo');
            $table->foreign('usuario_id')->references('id')->on('usuario');
        });

        Schema::create('calendario_impositivo_tarea', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('carga_id');
            $table->char('periodo', 7);
            $table->unsignedBigInteger('usuario_id');
            $table->date('dia_asignado');
            $table->string('nombre', 500);
            $table->decimal('horas', 5, 2)->default(0);
            $table->date('vencimiento')->nullable();
            $table->string('estado', 20)->default('pending'); // pending | done
            $table->dateTime('cerrado_at')->nullable();
            $table->string('tipo_cierre', 20)->nullable(); // payment | filing
            $table->string('nro_presentacion', 120)->nullable();
            $table->text('observaciones')->nullable();
            $table->unsignedBigInteger('cerrado_por_usuario_id')->nullable();
            $table->timestamps();

            $table->index(['periodo', 'usuario_id']);
            $table->index(['periodo', 'dia_asignado']);
            $table->foreign('carga_id')->references('id')->on('calendario_impositivo_carga')->cascadeOnDelete();
            $table->foreign('usuario_id')->references('id')->on('usuario');
            $table->foreign('cerrado_por_usuario_id')->references('id')->on('usuario');
        });

        Schema::create('calendario_impositivo_dia_no_laborable', function (Blueprint $table) {
            $table->id();
            $table->date('fecha');
            $table->string('tipo', 30); // feriado | empresa_cerrada | no_trabaja
            $table->unsignedBigInteger('usuario_id')->nullable(); // null = todo el sector
            $table->timestamps();

            $table->unique(['fecha', 'tipo', 'usuario_id'], 'cal_imp_dia_unique');
            $table->foreign('usuario_id')->references('id')->on('usuario');
        });

        Schema::create('calendario_impositivo_motivo', function (Blueprint $table) {
            $table->id();
            $table->char('periodo', 7);
            $table->string('tipo_desvio', 40); // pago_fuera_termino | sp_dia_vto | tarea_fuera_plan
            $table->string('caso_tipo', 20); // tarea | sp
            $table->string('caso_id', 64);
            $table->text('motivo')->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->timestamps();

            $table->unique(['periodo', 'tipo_desvio', 'caso_tipo', 'caso_id'], 'cal_imp_motivo_unique');
            $table->foreign('usuario_id')->references('id')->on('usuario');
        });

        Schema::create('calendario_impositivo_sp_parametro', function (Blueprint $table) {
            $table->id();
            $table->string('concepto_patron', 255);
            $table->boolean('es_excepcion')->default(false);
            $table->unsignedBigInteger('usuario_id')->nullable(); // null = sin responsable (no cuenta)
            $table->unsignedInteger('orden')->default(100);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->foreign('usuario_id')->references('id')->on('usuario');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendario_impositivo_sp_parametro');
        Schema::dropIfExists('calendario_impositivo_motivo');
        Schema::dropIfExists('calendario_impositivo_dia_no_laborable');
        Schema::dropIfExists('calendario_impositivo_tarea');
        Schema::dropIfExists('calendario_impositivo_carga');
        Schema::dropIfExists('calendario_impositivo_perfil');
        Schema::dropIfExists('calendario_impositivo_colaboradora');
        Schema::dropIfExists('calendario_impositivo_config');
    }
};
