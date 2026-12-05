<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E2 schema: documento CMP + líneas + archivos + flag litigio en CC.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('compensacion')) {
            Schema::create('compensacion', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('empresa_id');
                $table->unsignedInteger('numero');
                $table->date('fecha');
                $table->unsignedBigInteger('vinculo_id');
                $table->unsignedBigInteger('acuerdo_id')->nullable();
                $table->unsignedBigInteger('cliente_id');
                $table->unsignedBigInteger('proveedor_id');
                $table->unsignedBigInteger('moneda_id');
                $table->decimal('cotizacion', 18, 6)->default(1);
                $table->decimal('importe_compensado', 22, 4)->default(0);
                $table->decimal('importe_cxc_marcado', 22, 4)->default(0);
                $table->decimal('importe_cxp_marcado', 22, 4)->default(0);
                $table->string('modo_asiento', 16)->default('PUENTE');
                $table->string('estado', 16)->default('BORRADOR');
                $table->unsignedBigInteger('asiento_id')->nullable();
                $table->unsignedBigInteger('asiento_reverso_id')->nullable();
                $table->string('anita_estado', 16)->default('NA');
                $table->unsignedSmallInteger('anita_intentos')->default(0);
                $table->text('anita_ultimo_error')->nullable();
                $table->text('observaciones')->nullable();
                $table->unsignedBigInteger('usuario_id')->nullable();
                $table->timestamp('posteada_en')->nullable();
                $table->timestamp('revertida_en')->nullable();
                $table->timestamps();

                $table->unique(['empresa_id', 'numero'], 'uq_compensacion_emp_numero');
                $table->index(['empresa_id', 'estado', 'fecha'], 'ix_compensacion_emp_est_fec');
                $table->foreign('empresa_id', 'fk_comp_empresa')->references('id')->on('empresa')->onDelete('restrict');
                $table->foreign('vinculo_id', 'fk_comp_vinculo')->references('id')->on('compensacion_vinculo')->onDelete('restrict');
                $table->foreign('acuerdo_id', 'fk_comp_acuerdo')->references('id')->on('compensacion_acuerdo')->onDelete('restrict');
                $table->foreign('cliente_id', 'fk_comp_cliente')->references('id')->on('cliente')->onDelete('restrict');
                $table->foreign('proveedor_id', 'fk_comp_proveedor')->references('id')->on('proveedor')->onDelete('restrict');
                $table->foreign('moneda_id', 'fk_comp_moneda')->references('id')->on('moneda')->onDelete('restrict');
                $table->foreign('usuario_id', 'fk_comp_usuario')->references('id')->on('usuario')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('compensacion_linea_cliente')) {
            Schema::create('compensacion_linea_cliente', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('compensacion_id');
                $table->unsignedBigInteger('cliente_cuentacorriente_id');
                $table->decimal('importe_aplicado', 22, 4);
                $table->decimal('cotizacion', 18, 6)->nullable();
                $table->unsignedBigInteger('cliente_cuentacorriente_aplicacion_id')->nullable();
                $table->timestamps();

                $table->foreign('compensacion_id', 'fk_comp_lin_cli_comp')
                    ->references('id')->on('compensacion')->onDelete('cascade');
                $table->foreign('cliente_cuentacorriente_id', 'fk_comp_lin_cli_cc')
                    ->references('id')->on('cliente_cuentacorriente')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('compensacion_linea_proveedor')) {
            Schema::create('compensacion_linea_proveedor', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('compensacion_id');
                $table->unsignedBigInteger('proveedor_cuentacorriente_id');
                $table->decimal('importe_aplicado', 22, 4);
                $table->decimal('cotizacion', 18, 6)->nullable();
                $table->unsignedBigInteger('proveedor_cuentacorriente_aplicacion_id')->nullable();
                $table->timestamps();

                $table->foreign('compensacion_id', 'fk_comp_lin_prov_comp')
                    ->references('id')->on('compensacion')->onDelete('cascade');
                $table->foreign('proveedor_cuentacorriente_id', 'fk_comp_lin_prov_cc')
                    ->references('id')->on('proveedor_cuentacorriente')->onDelete('restrict');
            });
        }

        if (! Schema::hasTable('compensacion_archivo')) {
            Schema::create('compensacion_archivo', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('compensacion_id');
                $table->string('nombrearchivo', 255);
                $table->string('mime', 128)->nullable();
                $table->unsignedBigInteger('size')->nullable();
                $table->timestamps();

                $table->foreign('compensacion_id', 'fk_comp_arch')
                    ->references('id')->on('compensacion')->onDelete('cascade');
            });
        }

        if (Schema::hasTable('cliente_cuentacorriente') && ! Schema::hasColumn('cliente_cuentacorriente', 'en_litigio')) {
            Schema::table('cliente_cuentacorriente', function (Blueprint $table) {
                $table->boolean('en_litigio')->default(false);
            });
        }

        if (Schema::hasTable('proveedor_cuentacorriente') && ! Schema::hasColumn('proveedor_cuentacorriente', 'en_litigio')) {
            Schema::table('proveedor_cuentacorriente', function (Blueprint $table) {
                $table->boolean('en_litigio')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cliente_cuentacorriente') && Schema::hasColumn('cliente_cuentacorriente', 'en_litigio')) {
            Schema::table('cliente_cuentacorriente', function (Blueprint $table) {
                $table->dropColumn('en_litigio');
            });
        }
        if (Schema::hasTable('proveedor_cuentacorriente') && Schema::hasColumn('proveedor_cuentacorriente', 'en_litigio')) {
            Schema::table('proveedor_cuentacorriente', function (Blueprint $table) {
                $table->dropColumn('en_litigio');
            });
        }
        Schema::dropIfExists('compensacion_archivo');
        Schema::dropIfExists('compensacion_linea_proveedor');
        Schema::dropIfExists('compensacion_linea_cliente');
        Schema::dropIfExists('compensacion');
    }
};
