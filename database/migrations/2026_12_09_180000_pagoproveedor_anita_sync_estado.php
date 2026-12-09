<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estado de la réplica ERP → Anita de la orden de pago.
 * PENDIENTE: el ERP ya asentó y la cola / el barrido todavía no grabó el bridge.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pagoproveedor')) {
            return;
        }
        if (Schema::hasColumn('pagoproveedor', 'anita_sync_estado')) {
            return;
        }

        Schema::table('pagoproveedor', function (Blueprint $table) {
            $table->string('anita_sync_estado', 30)->nullable()->after('detalle');
            $table->text('anita_sync_error')->nullable()->after('anita_sync_estado');
            $table->timestamp('anita_sync_at')->nullable()->after('anita_sync_error');
            $table->unsignedInteger('anita_sync_marca')->default(0)->after('anita_sync_at');
            $table->index('anita_sync_estado', 'pagoproveedor_anita_sync_estado_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pagoproveedor')) {
            return;
        }
        if (! Schema::hasColumn('pagoproveedor', 'anita_sync_estado')) {
            return;
        }

        Schema::table('pagoproveedor', function (Blueprint $table) {
            $table->dropIndex('pagoproveedor_anita_sync_estado_idx');
            $table->dropColumn([
                'anita_sync_estado',
                'anita_sync_error',
                'anita_sync_at',
                'anita_sync_marca',
            ]);
        });
    }
};
