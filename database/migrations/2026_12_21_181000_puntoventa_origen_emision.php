<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Origen de emisión del punto de venta: erp (anitaERP) o externo.
 * El control de huecos ARCA solo recorre origen ERP.
 * Default erp en todas las instalaciones. En Crown, PXSOL y Havanna quedan externos.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const CODIGOS_EXTERNOS_CROWN = [
        '00127',
        '00128',
        '00130',
        '00131',
        '00132',
        '00133',
        '00134',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('puntoventa')) {
            return;
        }

        if (! Schema::hasColumn('puntoventa', 'origen_emision')) {
            Schema::table('puntoventa', function (Blueprint $table) {
                $table->string('origen_emision', 20)->default('erp')->after('webservice');
            });
        }

        DB::table('puntoventa')
            ->where(function ($q) {
                $q->whereNull('origen_emision')->orWhere('origen_emision', '');
            })
            ->update(['origen_emision' => 'erp']);

        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        $codigos = self::CODIGOS_EXTERNOS_CROWN;
        foreach (self::CODIGOS_EXTERNOS_CROWN as $codigo) {
            $codigos[] = (string) (int) $codigo;
        }

        DB::table('puntoventa')
            ->whereIn('codigo', array_values(array_unique($codigos)))
            ->update(['origen_emision' => 'externo']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('puntoventa') || ! Schema::hasColumn('puntoventa', 'origen_emision')) {
            return;
        }

        Schema::table('puntoventa', function (Blueprint $table) {
            $table->dropColumn('origen_emision');
        });
    }
};
