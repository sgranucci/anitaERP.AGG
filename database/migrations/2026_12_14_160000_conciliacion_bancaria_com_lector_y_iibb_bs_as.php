<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * COM.LECTOR (liquidación de lectores, P.C.C. 4 1 7 / cód. op. 911) es código 10.
 * El mismo P.C.C. lo usa D GTOS COM, que sigue en 7: la regla va por concepto.
 * IIBB BS AS (descripción bancaria PERIBCABA, P.C.C. 6 6 4 / cód. op. U56) es
 * percepción de ingresos brutos, código 4, no comisión (7).
 *
 * Las tablas de mapeo se siembran desde config solo cuando están vacías.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('conciliacion_bancaria_concepto')) {
            $this->insertarConcepto('COM.LECTOR', '10', 'TRANSFERENCIAS/PAGOS/DEPOSITOS', $now);
            $this->insertarConcepto('IIBB BS AS', '4', 'II.BB. PERCEPCION', $now);
        }

        if (Schema::hasTable('conciliacion_bancaria_cod_op')) {
            $this->insertarCodOp('911', '10', $now);
            $this->insertarCodOp('U56', '4', $now);
        }

        if (Schema::hasTable('conciliacion_bancaria_pcc')) {
            $existeLector = DB::table('conciliacion_bancaria_pcc')
                ->where('pcc', '4 1 7')
                ->where('patrones_concepto', 'like', '%COM.LECTOR%')
                ->exists();
            if (! $existeLector) {
                $orden = (int) DB::table('conciliacion_bancaria_pcc')->max('orden');
                DB::table('conciliacion_bancaria_pcc')->insert([
                    'pcc' => '4 1 7',
                    'codigo' => '10',
                    'descripcion' => 'TRANSFERENCIAS/PAGOS/DEPOSITOS',
                    'patrones_concepto' => 'COM.LECTOR',
                    'patrones_descripcion' => null,
                    'orden' => $orden + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (! DB::table('conciliacion_bancaria_pcc')->where('pcc', '6 6 4')->exists()) {
                $orden = (int) DB::table('conciliacion_bancaria_pcc')->max('orden');
                DB::table('conciliacion_bancaria_pcc')->insert([
                    'pcc' => '6 6 4',
                    'codigo' => '4',
                    'descripcion' => 'II.BB. PERCEPCION',
                    'patrones_concepto' => null,
                    'patrones_descripcion' => null,
                    'orden' => $orden + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (Schema::hasTable('conciliacion_bancaria_patron_gasto')) {
            $this->agregarPatron('10', 'COM.LECTOR', $now);
            $this->agregarPatron('4', 'IIBB BS AS', $now);
        }

        Cache::forget('conciliacion_bancaria.codificacion_mapas_v1');
        Cache::forget('conciliacion_bancaria.pcc.mapa_v1');
    }

    public function down(): void
    {
        if (Schema::hasTable('conciliacion_bancaria_concepto')) {
            DB::table('conciliacion_bancaria_concepto')->whereIn('patron', ['COM.LECTOR', 'IIBB BS AS'])->delete();
        }
        if (Schema::hasTable('conciliacion_bancaria_cod_op')) {
            DB::table('conciliacion_bancaria_cod_op')->whereIn('cod_op', ['911', 'U56'])->delete();
        }
        if (Schema::hasTable('conciliacion_bancaria_pcc')) {
            DB::table('conciliacion_bancaria_pcc')
                ->where('pcc', '4 1 7')
                ->where('patrones_concepto', 'COM.LECTOR')
                ->delete();
            DB::table('conciliacion_bancaria_pcc')->where('pcc', '6 6 4')->where('codigo', '4')->delete();
        }
        if (Schema::hasTable('conciliacion_bancaria_patron_gasto')) {
            $this->quitarPatron('10', 'COM.LECTOR');
            $this->quitarPatron('4', 'IIBB BS AS');
        }

        Cache::forget('conciliacion_bancaria.codificacion_mapas_v1');
        Cache::forget('conciliacion_bancaria.pcc.mapa_v1');
    }

    private function insertarConcepto(string $patron, string $codigo, string $descripcion, mixed $now): void
    {
        if (DB::table('conciliacion_bancaria_concepto')->where('patron', $patron)->exists()) {
            return;
        }
        $orden = (int) DB::table('conciliacion_bancaria_concepto')->max('orden');
        DB::table('conciliacion_bancaria_concepto')->insert([
            'patron' => $patron,
            'codigo' => $codigo,
            'descripcion' => $descripcion,
            'es_acumulado' => false,
            'orden' => $orden + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function insertarCodOp(string $codOp, string $codigo, mixed $now): void
    {
        if (DB::table('conciliacion_bancaria_cod_op')->where('cod_op', $codOp)->exists()) {
            return;
        }
        $orden = (int) DB::table('conciliacion_bancaria_cod_op')->max('orden');
        DB::table('conciliacion_bancaria_cod_op')->insert([
            'cod_op' => $codOp,
            'codigo' => $codigo,
            'orden' => $orden + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function agregarPatron(string $codigo, string $token, mixed $now): void
    {
        $fila = DB::table('conciliacion_bancaria_patron_gasto')->where('codigo', $codigo)->first();
        if ($fila === null) {
            return;
        }
        $partes = array_values(array_filter(explode('|', (string) $fila->patrones), fn ($p) => $p !== ''));
        if (in_array($token, $partes, true)) {
            return;
        }
        $partes[] = $token;
        DB::table('conciliacion_bancaria_patron_gasto')->where('id', $fila->id)->update([
            'patrones' => implode('|', $partes),
            'updated_at' => $now,
        ]);
    }

    private function quitarPatron(string $codigo, string $token): void
    {
        $fila = DB::table('conciliacion_bancaria_patron_gasto')->where('codigo', $codigo)->first();
        if ($fila === null) {
            return;
        }
        $partes = array_values(array_filter(
            explode('|', (string) $fila->patrones),
            fn ($p) => $p !== '' && $p !== $token,
        ));
        DB::table('conciliacion_bancaria_patron_gasto')->where('id', $fila->id)->update([
            'patrones' => implode('|', $partes),
            'updated_at' => now(),
        ]);
    }
};
