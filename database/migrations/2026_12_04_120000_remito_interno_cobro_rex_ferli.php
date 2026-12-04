<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * REX con cobro: precios en líneas, total, medios de pago y vínculo a caja_movimiento.
 * Solo Ferli (Facturación Local). Sin venta ni asiento contable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        if (Schema::hasTable('remito_interno')) {
            Schema::table('remito_interno', function (Blueprint $table) {
                if (! Schema::hasColumn('remito_interno', 'total')) {
                    $table->decimal('total', 18, 2)->default(0)->after('observacion');
                }
                if (! Schema::hasColumn('remito_interno', 'caja_movimiento_id')) {
                    $table->unsignedBigInteger('caja_movimiento_id')->nullable()->after('movimientostock_id');
                    $table->index('caja_movimiento_id', 'idx_ri_caja_movimiento');
                }
            });

            if (Schema::hasColumn('remito_interno', 'caja_movimiento_id')) {
                try {
                    Schema::table('remito_interno', function (Blueprint $table) {
                        $table->foreign('caja_movimiento_id', 'fk_ri_caja_movimiento')
                            ->references('id')->on('caja_movimiento')->onDelete('restrict');
                    });
                } catch (\Throwable $e) {
                    // FK ya existe en re-runs.
                }
            }
        }

        if (Schema::hasTable('remito_interno_linea')) {
            Schema::table('remito_interno_linea', function (Blueprint $table) {
                if (! Schema::hasColumn('remito_interno_linea', 'precio')) {
                    $table->decimal('precio', 18, 4)->default(0)->after('cantidad');
                }
                if (! Schema::hasColumn('remito_interno_linea', 'importe')) {
                    $table->decimal('importe', 18, 2)->default(0)->after('precio');
                }
            });
        }

        if (! Schema::hasTable('remito_interno_medio')) {
            Schema::create('remito_interno_medio', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('remito_interno_id');
                $table->unsignedSmallInteger('orden')->default(1);
                $table->unsignedBigInteger('cuentacaja_id');
                $table->unsignedBigInteger('moneda_id')->default(1);
                $table->decimal('monto', 18, 2)->default(0);
                $table->decimal('cotizacion', 18, 4)->default(1);
                $table->string('observacion', 255)->nullable();
                $table->timestamps();

                $table->foreign('remito_interno_id', 'fk_rim_remito')
                    ->references('id')->on('remito_interno')->onDelete('cascade');
                $table->foreign('cuentacaja_id', 'fk_rim_cuentacaja')
                    ->references('id')->on('cuentacaja')->onDelete('restrict');
                $table->index(['remito_interno_id', 'orden'], 'idx_rim_remito_orden');
            });
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        Schema::dropIfExists('remito_interno_medio');

        if (Schema::hasTable('remito_interno_linea')) {
            Schema::table('remito_interno_linea', function (Blueprint $table) {
                if (Schema::hasColumn('remito_interno_linea', 'importe')) {
                    $table->dropColumn('importe');
                }
                if (Schema::hasColumn('remito_interno_linea', 'precio')) {
                    $table->dropColumn('precio');
                }
            });
        }

        if (Schema::hasTable('remito_interno') && Schema::hasColumn('remito_interno', 'caja_movimiento_id')) {
            try {
                Schema::table('remito_interno', function (Blueprint $table) {
                    $table->dropForeign('fk_ri_caja_movimiento');
                });
            } catch (\Throwable $e) {
                // ignore
            }
            Schema::table('remito_interno', function (Blueprint $table) {
                if (Schema::hasColumn('remito_interno', 'caja_movimiento_id')) {
                    $table->dropIndex('idx_ri_caja_movimiento');
                    $table->dropColumn('caja_movimiento_id');
                }
                if (Schema::hasColumn('remito_interno', 'total')) {
                    $table->dropColumn('total');
                }
            });
        }
    }
};
