<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Caja I/E: el importe de la cuenta queda en la moneda de la cuenta.
 * En dólares hacen falta 6 decimales para que, al pasar a pesos con la cotización,
 * el cruce contra el asiento en pesos cierre al centavo.
 * asiento_movimiento.monto sigue en 4 decimales: el asiento se graba en pesos,
 * salvo una operación nativa toda en moneda extranjera.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('caja_movimiento_cuentacaja')
            || ! Schema::hasColumn('caja_movimiento_cuentacaja', 'monto')) {
            return;
        }

        Schema::table('caja_movimiento_cuentacaja', function (Blueprint $table) {
            $table->decimal('monto', 24, 6)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('caja_movimiento_cuentacaja')
            || ! Schema::hasColumn('caja_movimiento_cuentacaja', 'monto')) {
            return;
        }

        Schema::table('caja_movimiento_cuentacaja', function (Blueprint $table) {
            $table->decimal('monto', 24, 4)->change();
        });
    }
};
