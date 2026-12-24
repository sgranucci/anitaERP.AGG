<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CONCEPTO_NO_GRAVADO_ID = 2;

    public function up(): void
    {
        $conceptoNoGravadoId = $this->resolverConceptoNoGravadoId();
        if ($conceptoNoGravadoId === null) {
            return;
        }

        $tipoIds = DB::table('tipotransaccion_compra')
            ->whereIn('abreviatura', ['NDA', 'NCA'])
            ->pluck('id');

        foreach ($tipoIds as $tipoId) {
            DB::table('tipotransaccion_compra_concepto_ivacompra')
                ->where('tipotransaccion_compra_id', $tipoId)
                ->where('concepto_ivacompra_id', '!=', $conceptoNoGravadoId)
                ->delete();

            $existe = DB::table('tipotransaccion_compra_concepto_ivacompra')
                ->where('tipotransaccion_compra_id', $tipoId)
                ->where('concepto_ivacompra_id', $conceptoNoGravadoId)
                ->exists();

            if (! $existe) {
                DB::table('tipotransaccion_compra_concepto_ivacompra')->insert([
                    'tipotransaccion_compra_id' => $tipoId,
                    'concepto_ivacompra_id' => $conceptoNoGravadoId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function resolverConceptoNoGravadoId(): ?int
    {
        $porNombre = DB::table('concepto_ivacompra')
            ->where('nombre', 'like', '%NO GRAVADO%');

        if ((clone $porNombre)->where('id', self::CONCEPTO_NO_GRAVADO_ID)->exists()) {
            return self::CONCEPTO_NO_GRAVADO_ID;
        }

        $id = $porNombre->orderBy('id')->value('id');

        return $id !== null ? (int) $id : null;
    }

    public function down(): void
    {
        $ndaId = DB::table('tipotransaccion_compra')->where('abreviatura', 'NDA')->value('id');
        if ($ndaId) {
            DB::table('tipotransaccion_compra_concepto_ivacompra')
                ->where('tipotransaccion_compra_id', $ndaId)
                ->delete();
        }

        $ncaId = DB::table('tipotransaccion_compra')->where('abreviatura', 'NCA')->value('id');
        if ($ncaId) {
            $existentes = DB::table('concepto_ivacompra')
                ->whereIn('id', [11, 14, 59, 60, 1])
                ->pluck('id');

            foreach ($existentes as $conceptoId) {
                DB::table('tipotransaccion_compra_concepto_ivacompra')->insertOrIgnore([
                    'tipotransaccion_compra_id' => $ncaId,
                    'concepto_ivacompra_id' => $conceptoId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
