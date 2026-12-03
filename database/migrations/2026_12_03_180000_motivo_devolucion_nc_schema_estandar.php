<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schema estándar de NC con motivo (sin seed Ferli de depósitos/motivos).
 * Skip Ferli: allí ya corrieron las migraciones *_ferli.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (EntornoEmpresaSupport::esFerli()) {
            return;
        }

        if (! Schema::hasTable('motivo_devolucion')) {
            Schema::create('motivo_devolucion', function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 40)->unique();
                $table->string('nombre', 120);
                $table->boolean('vuelve_stock')->default(true);
                $table->boolean('activo')->default(true);
                $table->unsignedSmallInteger('orden')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('motivo_devolucion')) {
            if (! Schema::hasColumn('motivo_devolucion', 'aplica_fabrica')) {
                Schema::table('motivo_devolucion', function (Blueprint $table) {
                    $table->boolean('aplica_fabrica')->default(false);
                });
            }
            if (! Schema::hasColumn('motivo_devolucion', 'deposito_id')) {
                Schema::table('motivo_devolucion', function (Blueprint $table) {
                    $table->unsignedBigInteger('deposito_id')->nullable();
                    $table->foreign('deposito_id', 'fk_motivo_dev_deposito')
                        ->references('id')->on('depmae')->onDelete('restrict');
                });
            }
        }

        if (Schema::hasTable('venta') && ! Schema::hasColumn('venta', 'motivo_devolucion_id')) {
            Schema::table('venta', function (Blueprint $table) {
                $table->unsignedBigInteger('motivo_devolucion_id')->nullable();
                $table->foreign('motivo_devolucion_id', 'fk_venta_motivo_devolucion')
                    ->references('id')->on('motivo_devolucion')->onDelete('restrict');
            });
        }

        if (Schema::hasTable('depmae') && ! Schema::hasColumn('depmae', 'disponible_venta')) {
            Schema::table('depmae', function (Blueprint $table) {
                $table->boolean('disponible_venta')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (EntornoEmpresaSupport::esFerli()) {
            return;
        }

        if (Schema::hasTable('venta') && Schema::hasColumn('venta', 'motivo_devolucion_id')) {
            Schema::table('venta', function (Blueprint $table) {
                try {
                    $table->dropForeign('fk_venta_motivo_devolucion');
                } catch (\Throwable) {
                }
                $table->dropColumn('motivo_devolucion_id');
            });
        }

        if (Schema::hasTable('motivo_devolucion')) {
            if (Schema::hasColumn('motivo_devolucion', 'deposito_id')) {
                Schema::table('motivo_devolucion', function (Blueprint $table) {
                    try {
                        $table->dropForeign('fk_motivo_dev_deposito');
                    } catch (\Throwable) {
                    }
                    $table->dropColumn('deposito_id');
                });
            }
            if (Schema::hasColumn('motivo_devolucion', 'aplica_fabrica')) {
                Schema::table('motivo_devolucion', function (Blueprint $table) {
                    $table->dropColumn('aplica_fabrica');
                });
            }
        }

        if (Schema::hasTable('depmae') && Schema::hasColumn('depmae', 'disponible_venta')) {
            Schema::table('depmae', function (Blueprint $table) {
                $table->dropColumn('disponible_venta');
            });
        }

        // No dropear motivo_devolucion: puede haber datos cargados por ABM.
    }
};
