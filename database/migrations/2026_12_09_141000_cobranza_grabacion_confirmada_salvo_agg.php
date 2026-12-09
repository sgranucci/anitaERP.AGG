<?php

use App\Support\Caja\CobranzaGrabacionConfigSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alinea la grabación de cobranza con lo que ya venía por instalación:
 * AGG sigue en precarga; el resto queda confirmada al grabar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cobranza_config')) {
            return;
        }

        $grabacion = EntornoEmpresaSupport::esAgg()
            ? CobranzaGrabacionConfigSupport::CON_PRECARGA
            : CobranzaGrabacionConfigSupport::SIN_PRECARGA;

        DB::table('cobranza_config')->update([
            'grabacion' => $grabacion,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('cobranza_config')) {
            return;
        }

        DB::table('cobranza_config')->update([
            'grabacion' => CobranzaGrabacionConfigSupport::CON_PRECARGA,
            'updated_at' => now(),
        ]);
    }
};
