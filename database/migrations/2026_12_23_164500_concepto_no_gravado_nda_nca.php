<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CONCEPTO_NO_GRAVADO_ID = 2;

    public function up(): void
    {
        $tipoIds = DB::table('tipotransaccion_compra')
            ->whereIn('abreviatura', ['NDA', 'NCA'])
            ->pluck('id');

        foreach ($tipoIds as $tipoId) {
            DB::table('tipotransaccion_compra_concepto_ivacompra')
                ->where('tipotransaccion_compra_id', $tipoId)
                ->where('concepto_ivacompra_id', '!=', self::CONCEPTO_NO_GRAVADO_ID)
                ->delete();

            $existe = DB::table('tipotransaccion_compra_concepto_ivacompra')
                ->where('tipotransaccion_compra_id', $tipoId)
                ->where('concepto_ivacompra_id', self::CONCEPTO_NO_GRAVADO_ID)
                ->exists();

            if (! $existe) {
                DB::table('tipotransaccion_compra_concepto_ivacompra')->insert([
                    'tipotransaccion_compra_id' => $tipoId,
                    'concepto_ivacompra_id' => self::CONCEPTO_NO_GRAVADO_ID,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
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
            foreach ([11, 14, 59, 60, 1] as $conceptoId) {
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
