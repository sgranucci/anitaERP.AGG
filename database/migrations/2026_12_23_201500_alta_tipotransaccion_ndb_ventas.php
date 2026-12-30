<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NDB (nota de débito) en ventas, para emitir desde órdenes de venta.
 * En Anita el tipo es NDB / código AFIP base 002; la letra la define el cliente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tipotransaccion')) {
            return;
        }

        $existente = DB::table('tipotransaccion')
            ->where('abreviatura', 'NDB')
            ->orderBy('id')
            ->first();

        $campos = [
            'nombre' => 'Nota de Debito',
            'operacion' => 'V',
            'operacionstock' => 'S',
            'abreviatura' => 'NDB',
            'codigo' => '002',
            'signo' => 1,
            'estado' => 'A',
            'iva_ventas' => 1,
            'genera_asiento' => 1,
            'updated_at' => now(),
            'deleted_at' => null,
        ];

        if ($existente !== null) {
            DB::table('tipotransaccion')
                ->where('id', $existente->id)
                ->update($campos);

            return;
        }

        $campos['created_at'] = now();
        DB::table('tipotransaccion')->insert($campos);
    }

    public function down(): void
    {
        if (! Schema::hasTable('tipotransaccion')) {
            return;
        }

        $id = DB::table('tipotransaccion')
            ->where('abreviatura', 'NDB')
            ->whereNull('deleted_at')
            ->value('id');

        if ($id === null) {
            return;
        }

        $usado = Schema::hasTable('venta')
            && DB::table('venta')->where('tipotransaccion_id', $id)->exists();

        if ($usado) {
            return;
        }

        DB::table('tipotransaccion')
            ->where('id', $id)
            ->update([
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);
    }
};
