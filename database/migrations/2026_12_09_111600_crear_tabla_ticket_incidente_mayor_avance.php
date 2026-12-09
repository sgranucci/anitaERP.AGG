<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora de avances de incidente mayor: hecho / pendiente / próximo aviso.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ticket_incidente_mayor_avance')) {
            return;
        }

        Schema::create('ticket_incidente_mayor_avance', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ticket_id');
            $table->text('hecho');
            $table->text('pendiente')->nullable();
            $table->dateTime('proximo_aviso_at')->nullable();
            $table->unsignedBigInteger('usuario_id');
            $table->timestamps();

            $table->index('ticket_id', 'ticket_im_avance_ticket_index');
            $table->index('proximo_aviso_at', 'ticket_im_avance_proximo_index');
            $table->foreign('ticket_id', 'fk_ticket_im_avance_ticket')
                ->references('id')
                ->on('ticket')
                ->cascadeOnDelete();
            $table->foreign('usuario_id', 'fk_ticket_im_avance_usuario')
                ->references('id')
                ->on('usuario')
                ->restrictOnDelete();

            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_incidente_mayor_avance');
    }
};
