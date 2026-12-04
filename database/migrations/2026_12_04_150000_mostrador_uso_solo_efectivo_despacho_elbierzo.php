<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uso Mostrador: dejar solo 101 / 102 (efectivo despacho) y 341 (cheques).
 * La migración inicial había vinculado todas las "Efectivo*" + cheques.
 */
return new class extends Migration
{
    private const USO_NOMBRE = 'Mostrador';

    /** @var list<string> */
    private const CODIGOS_CONSERVAR = ['101', '102', '341'];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('usocuentacaja') || ! Schema::hasTable('cuentacaja_usocuentacaja') || ! Schema::hasTable('cuentacaja')) {
            return;
        }

        $usoId = (int) (DB::table('usocuentacaja')->where('nombre', self::USO_NOMBRE)->value('id') ?? 0);
        if ($usoId <= 0) {
            return;
        }

        $conservarIds = DB::table('cuentacaja')
            ->whereIn('codigo', self::CODIGOS_CONSERVAR)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $q = DB::table('cuentacaja_usocuentacaja')->where('usocuentacaja_id', $usoId);
        if ($conservarIds !== []) {
            $q->whereNotIn('cuentacaja_id', $conservarIds);
        }
        $q->delete();
    }

    public function down(): void
    {
        // No reponer 103–106: eran un exceso del seed inicial.
    }
};
