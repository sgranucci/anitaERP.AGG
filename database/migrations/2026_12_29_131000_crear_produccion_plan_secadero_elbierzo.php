<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Secaderos que completa la producción de cada día en la planilla de producción y venta de secos. */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo() || Schema::hasTable('produccion_plan_secadero')) {
            return;
        }

        Schema::create('produccion_plan_secadero', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('semana_id');
            $table->date('fecha');
            $table->string('bloque', 20);
            $table->string('secaderos', 40);
            $table->timestamps();
            $table->unique(['semana_id', 'fecha', 'bloque'], 'uq_plan_secadero');
        });
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        Schema::dropIfExists('produccion_plan_secadero');
    }
};
