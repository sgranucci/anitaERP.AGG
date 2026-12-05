<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E1: vínculo cliente↔proveedor + acuerdo con vigencia y archivos.
 * Sin SoftDeletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('compensacion_vinculo')) {
            Schema::create('compensacion_vinculo', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedBigInteger('cliente_id');
                $table->unsignedBigInteger('proveedor_id');
                $table->boolean('activo')->default(true);
                $table->text('observaciones')->nullable();
                $table->timestamps();

                $table->unique(['empresa_id', 'cliente_id', 'proveedor_id'], 'uq_comp_vinculo_emp_cli_prov');
                $table->foreign('empresa_id', 'fk_comp_vinculo_empresa')
                    ->references('id')->on('empresa')->onDelete('restrict');
                $table->foreign('cliente_id', 'fk_comp_vinculo_cliente')
                    ->references('id')->on('cliente')->onDelete('restrict');
                $table->foreign('proveedor_id', 'fk_comp_vinculo_proveedor')
                    ->references('id')->on('proveedor')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('compensacion_acuerdo')) {
            Schema::create('compensacion_acuerdo', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vinculo_id');
                $table->unsignedBigInteger('empresa_id');
                $table->string('estado', 16)->default('BORRADOR');
                $table->date('vigente_desde');
                $table->date('vigente_hasta')->nullable();
                $table->boolean('permite_no_vencidas')->nullable();
                $table->text('observaciones')->nullable();
                $table->unsignedBigInteger('usuario_alta_id')->nullable();
                $table->unsignedBigInteger('usuario_activa_id')->nullable();
                $table->timestamp('activado_en')->nullable();
                $table->timestamps();

                $table->index(['empresa_id', 'estado'], 'ix_comp_acuerdo_emp_estado');
                $table->foreign('vinculo_id', 'fk_comp_acuerdo_vinculo')
                    ->references('id')->on('compensacion_vinculo')->onDelete('restrict');
                $table->foreign('empresa_id', 'fk_comp_acuerdo_empresa')
                    ->references('id')->on('empresa')->onDelete('restrict');
                $table->foreign('usuario_alta_id', 'fk_comp_acuerdo_usu_alta')
                    ->references('id')->on('usuario')->onDelete('restrict');
                $table->foreign('usuario_activa_id', 'fk_comp_acuerdo_usu_act')
                    ->references('id')->on('usuario')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('compensacion_acuerdo_archivo')) {
            Schema::create('compensacion_acuerdo_archivo', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('acuerdo_id');
                $table->string('nombrearchivo', 255);
                $table->string('mime', 128)->nullable();
                $table->unsignedBigInteger('size')->nullable();
                $table->timestamps();

                $table->foreign('acuerdo_id', 'fk_comp_acuerdo_arch')
                    ->references('id')->on('compensacion_acuerdo')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('compensacion_acuerdo_archivo');
        Schema::dropIfExists('compensacion_acuerdo');
        Schema::dropIfExists('compensacion_vinculo');
    }
};
