<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sistema donde nació el pedido (ERP / ANITA). Nullable: sin valor se deduce de la
 * auditoría de alta (PedidoOrigenSupport). Corre en todos los clientes; sin default de negocio.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pedido') || Schema::hasColumn('pedido', 'origen')) {
            return;
        }

        Schema::table('pedido', function (Blueprint $table) {
            $table->string('origen', 10)->nullable()->after('codigo');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pedido') || ! Schema::hasColumn('pedido', 'origen')) {
            return;
        }

        Schema::table('pedido', function (Blueprint $table) {
            $table->dropColumn('origen');
        });
    }
};
