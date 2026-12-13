<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uso REX: además del efectivo/fondo fijo, Transferencias y LISTO (listocash).
 * Gate Ferli.
 */
return new class extends Migration
{
    private const USO_NOMBRE = 'REX';

    private const LISTO_CODIGO = '00001020';

    private const LISTO_NOMBRE = 'LISTO';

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

        $transferId = (int) (DB::table('cuentacaja')
            ->where('nombre', 'Transferencias')
            ->orWhere('codigo', '00001002')
            ->value('id') ?? 0);
        if ($transferId > 0) {
            $cuentaIds[] = $transferId;
        }

        $listoId = (int) (DB::table('cuentacaja')
            ->where(function ($q) {
                $q->where('nombre', self::LISTO_NOMBRE)
                    ->orWhere('codigo', self::LISTO_CODIGO)
                    ->orWhere('nombre', 'like', 'LISTO%');
            })
            ->value('id') ?? 0);
        if ($listoId <= 0) {
            // Misma contable/moneda que Transferencias (medio de cobro local).
            $plantilla = DB::table('cuentacaja')
                ->where('nombre', 'Transferencias')
                ->orWhere('codigo', '00001002')
                ->first();
            if (! $plantilla || empty($plantilla->cuentacontable_id)) {
                throw new \RuntimeException(
                    'No se pudo crear LISTO: falta cuenta Transferencias con cuentacontable_id.'
                );
            }
            $payload = [
                'codigo' => self::LISTO_CODIGO,
                'nombre' => self::LISTO_NOMBRE,
                'tipocuenta' => (string) ($plantilla->tipocuenta ?? 'V'),
                'es_tarjeta' => false,
                'visible_cierre_caja' => (int) ($plantilla->visible_cierre_caja ?? 0),
                'operativa' => true,
                'empresa_id' => $plantilla->empresa_id ?? 1,
                'cuentacontable_id' => (int) $plantilla->cuentacontable_id,
                'moneda_id' => (int) ($plantilla->moneda_id ?? 1),
                'orden' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            $listoId = (int) DB::table('cuentacaja')->insertGetId($payload);
        }
        if ($listoId > 0) {
            $cuentaIds[] = $listoId;
        }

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

        // Adjuntar LISTO a los locales físicos (misma grilla de medios del POS).
        if ($listoId > 0 && Schema::hasTable('local_venta_cuentacaja') && Schema::hasTable('local_venta')) {
            $localIds = DB::table('local_venta')
                ->whereNotNull('cuentacaja_efectivo_id')
                ->where('cuentacaja_efectivo_id', '>', 0)
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();
            foreach ($localIds as $localId) {
                $exists = DB::table('local_venta_cuentacaja')
                    ->where('local_venta_id', $localId)
                    ->where('cuentacaja_id', $listoId)
                    ->exists();
                if ($exists) {
                    continue;
                }
                DB::table('local_venta_cuentacaja')->insert([
                    'local_venta_id' => $localId,
                    'cuentacaja_id' => $listoId,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }
        if (! Schema::hasTable('usocuentacaja') || ! Schema::hasTable('cuentacaja_usocuentacaja')) {
            return;
        }

        $usoId = (int) (DB::table('usocuentacaja')->where('nombre', self::USO_NOMBRE)->value('id') ?? 0);
        if ($usoId <= 0) {
            return;
        }

        $quitarIds = DB::table('cuentacaja')
            ->where(function ($q) {
                $q->where('nombre', 'Transferencias')
                    ->orWhere('codigo', '00001002')
                    ->orWhere('nombre', self::LISTO_NOMBRE)
                    ->orWhere('codigo', self::LISTO_CODIGO);
            })
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if ($quitarIds !== []) {
            DB::table('cuentacaja_usocuentacaja')
                ->where('usocuentacaja_id', $usoId)
                ->whereIn('cuentacaja_id', $quitarIds)
                ->delete();
        }
    }
};
