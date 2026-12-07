<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uso REX (cobro remito externo): solo cuentas efectivo / fondo fijo del local.
 * Gate Ferli.
 */
return new class extends Migration
{
    private const USO_NOMBRE = 'REX';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }
        if (
            ! Schema::hasTable('usocuentacaja')
            || ! Schema::hasTable('cuentacaja_usocuentacaja')
            || ! Schema::hasTable('cuentacaja')
        ) {
            return;
        }

        $usoId = (int) (DB::table('usocuentacaja')->where('nombre', self::USO_NOMBRE)->value('id') ?? 0);
        if ($usoId <= 0) {
            $usoId = (int) DB::table('usocuentacaja')->insertGetId([
                'nombre' => self::USO_NOMBRE,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $cuentaIds = [];

        if (Schema::hasTable('local_venta') && Schema::hasColumn('local_venta', 'cuentacaja_efectivo_id')) {
            $cuentaIds = array_merge(
                $cuentaIds,
                DB::table('local_venta')
                    ->whereNotNull('cuentacaja_efectivo_id')
                    ->where('cuentacaja_efectivo_id', '>', 0)
                    ->pluck('cuentacaja_efectivo_id')
                    ->map(static fn ($id) => (int) $id)
                    ->all()
            );
        }

        // Cuentas cuyo nombre es efectivo (no tarjetas ni otros fondos).
        $cuentaIds = array_merge(
            $cuentaIds,
            DB::table('cuentacaja')
                ->where(function ($q) {
                    $q->where('nombre', 'like', '%Efectivo%')
                        ->orWhere('nombre', 'like', '%efectivo%');
                })
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all()
        );

        $cuentaIds = array_values(array_unique(array_filter($cuentaIds, static fn ($id) => $id > 0)));
        if ($cuentaIds === []) {
            return;
        }

        $orden = (int) (DB::table('cuentacaja_usocuentacaja')
            ->where('usocuentacaja_id', $usoId)
            ->max('orden') ?? 0);

        foreach ($cuentaIds as $cuentaId) {
            $exists = DB::table('cuentacaja_usocuentacaja')
                ->where('usocuentacaja_id', $usoId)
                ->where('cuentacaja_id', $cuentaId)
                ->exists();
            if ($exists) {
                continue;
            }
            $orden++;
            DB::table('cuentacaja_usocuentacaja')->insert([
                'cuentacaja_id' => $cuentaId,
                'usocuentacaja_id' => $usoId,
                'orden' => $orden,
            ]);
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }
        if (! Schema::hasTable('usocuentacaja')) {
            return;
        }

        $usoId = (int) (DB::table('usocuentacaja')->where('nombre', self::USO_NOMBRE)->value('id') ?? 0);
        if ($usoId <= 0) {
            return;
        }

        if (Schema::hasTable('cuentacaja_usocuentacaja')) {
            DB::table('cuentacaja_usocuentacaja')->where('usocuentacaja_id', $usoId)->delete();
        }
        DB::table('usocuentacaja')->where('id', $usoId)->delete();
    }
};
