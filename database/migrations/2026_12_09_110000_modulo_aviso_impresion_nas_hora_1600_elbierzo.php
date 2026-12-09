<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionNasVerificacionSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: pasa la verificación NAS al pico de facturación (16:00).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo() || ! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        DB::table('modulo_aviso_tipo')
            ->where('modulo', ComprobanteImpresionNasVerificacionSupport::MODULO)
            ->where('codigo', ComprobanteImpresionNasVerificacionSupport::CODIGO_AVISO)
            ->update([
                'programacion_hora' => ComprobanteImpresionNasVerificacionSupport::HORA_CRON,
                'descripcion' => ComprobanteImpresionNasVerificacionSupport::DESCRIPCION_AVISO,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo() || ! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        DB::table('modulo_aviso_tipo')
            ->where('modulo', ComprobanteImpresionNasVerificacionSupport::MODULO)
            ->where('codigo', ComprobanteImpresionNasVerificacionSupport::CODIGO_AVISO)
            ->update([
                'programacion_hora' => '06:35',
                'descripcion' => 'Todos los días, después del reintento de impresión pendiente, '
                    .'controla que el NAS esté montado y escribible, y que las copias ARCHIVO del día '
                    .'(facturas/remitos/pedidos) hayan quedado ok en disco. Solo manda mail si hay problemas.',
                'updated_at' => now(),
            ]);
    }
};
