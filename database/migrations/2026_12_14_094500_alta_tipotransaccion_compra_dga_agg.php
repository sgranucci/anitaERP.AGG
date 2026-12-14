<?php

use App\Models\Compras\Tipotransaccion_Compra;
use App\Models\Contable\Centrocosto;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ND gastronomía (DGA): pareja de FGA/CGA. Sin este maestro, el legajo no puede
 * asignar una nota de débito ARCA 002 a OC con CC 85.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }
        if (! Schema::hasTable('tipotransaccion_compra')) {
            return;
        }

        $dgaId = $this->asegurarDga();
        if ($dgaId <= 0) {
            return;
        }

        $this->asegurarCentrocostoGastronomia($dgaId);
        $this->asegurarConceptosDesdeFga($dgaId);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            return;
        }
        if (! Schema::hasTable('tipotransaccion_compra')) {
            return;
        }

        $dga = Tipotransaccion_Compra::withTrashed()
            ->where('abreviatura', 'DGA')
            ->first();
        if (! $dga) {
            return;
        }

        $dgaId = (int) $dga->id;
        if (Schema::hasTable('tipotransaccion_compra_concepto_ivacompra')) {
            DB::table('tipotransaccion_compra_concepto_ivacompra')
                ->where('tipotransaccion_compra_id', $dgaId)
                ->delete();
        }
        if (Schema::hasTable('tipotransaccion_compra_centrocosto')) {
            DB::table('tipotransaccion_compra_centrocosto')
                ->where('tipotransaccion_compra_id', $dgaId)
                ->delete();
        }
        $dga->forceDelete();
    }

    private function asegurarDga(): int
    {
        $existente = Tipotransaccion_Compra::withTrashed()
            ->where('abreviatura', 'DGA')
            ->first();
        if ($existente) {
            if (method_exists($existente, 'trashed') && $existente->trashed()) {
                $existente->restore();
            }
            $existente->fill([
                'nombre' => 'Nota de debito gastronomia',
                'operacion' => 'L',
                'codigoafip' => '02',
                'signo' => 'S',
                'subdiario' => 'C',
                'asientocontable' => 'S',
                'genera_bien_de_uso' => 'N',
                'retieneiva' => 'S',
                'retieneganancia' => 'S',
                'retieneIIBB' => 'S',
                'estado' => 'A',
            ]);
            $existente->save();

            return (int) $existente->id;
        }

        $dga = Tipotransaccion_Compra::query()->create([
            'nombre' => 'Nota de debito gastronomia',
            'operacion' => 'L',
            'abreviatura' => 'DGA',
            'codigoafip' => '02',
            'signo' => 'S',
            'subdiario' => 'C',
            'asientocontable' => 'S',
            'genera_bien_de_uso' => 'N',
            'retieneiva' => 'S',
            'retieneganancia' => 'S',
            'retieneIIBB' => 'S',
            'estado' => 'A',
        ]);

        return (int) $dga->id;
    }

    private function asegurarCentrocostoGastronomia(int $dgaId): void
    {
        if (! Schema::hasTable('tipotransaccion_compra_centrocosto')) {
            return;
        }

        $ccId = (int) (Centrocosto::query()->where('codigo', '85')->value('id') ?? 0);
        if ($ccId <= 0) {
            return;
        }

        $ya = DB::table('tipotransaccion_compra_centrocosto')
            ->where('tipotransaccion_compra_id', $dgaId)
            ->where('centrocosto_id', $ccId)
            ->exists();
        if ($ya) {
            return;
        }

        DB::table('tipotransaccion_compra_centrocosto')->insert([
            'tipotransaccion_compra_id' => $dgaId,
            'centrocosto_id' => $ccId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function asegurarConceptosDesdeFga(int $dgaId): void
    {
        if (! Schema::hasTable('tipotransaccion_compra_concepto_ivacompra')) {
            return;
        }

        $fgaId = (int) (Tipotransaccion_Compra::query()
            ->where('abreviatura', 'FGA')
            ->value('id') ?? 0);
        if ($fgaId <= 0) {
            return;
        }

        $conceptoIds = DB::table('tipotransaccion_compra_concepto_ivacompra')
            ->where('tipotransaccion_compra_id', $fgaId)
            ->pluck('concepto_ivacompra_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $ya = DB::table('tipotransaccion_compra_concepto_ivacompra')
            ->where('tipotransaccion_compra_id', $dgaId)
            ->pluck('concepto_ivacompra_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $yaSet = array_fill_keys($ya, true);

        $now = now();
        $filas = [];
        foreach ($conceptoIds as $conceptoId) {
            if (isset($yaSet[$conceptoId])) {
                continue;
            }
            $filas[] = [
                'tipotransaccion_compra_id' => $dgaId,
                'concepto_ivacompra_id' => $conceptoId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($filas !== []) {
            DB::table('tipotransaccion_compra_concepto_ivacompra')->insert($filas);
        }
    }
};
