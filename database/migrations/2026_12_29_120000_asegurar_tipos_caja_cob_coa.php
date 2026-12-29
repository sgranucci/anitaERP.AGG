<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * COB (cobranza) y COA (cobro anticipado) son obligatorios para trabajar con cobranzas.
 *
 * Crown nunca tuvo COB: las facturas cobradas quedaban como ING o como COA.
 * Genérico para todos los clientes; si el tipo ya existe no lo toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->asegurar('COB', 'Cobranza');
        $this->asegurar('COA', 'Cobro anticipado');
    }

    public function down(): void
    {
        // No borra: pueden tener movimientos.
    }

    private function asegurar(string $abreviatura, string $nombre): void
    {
        $existentes = DB::table('tipotransaccion_caja')
            ->whereRaw('UPPER(TRIM(abreviatura)) = ?', [$abreviatura])
            ->orderBy('id')
            ->get(['id', 'deleted_at']);

        if ($existentes->contains(fn ($fila) => $fila->deleted_at === null)) {
            return;
        }

        if ($existentes->isNotEmpty()) {
            DB::table('tipotransaccion_caja')->where('id', $existentes->first()->id)->update([
                'deleted_at' => null,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('tipotransaccion_caja')->insert([
            'nombre' => $nombre,
            'operacion' => 'C',
            'abreviatura' => $abreviatura,
            'signo' => 1,
            'estado' => 'A',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
