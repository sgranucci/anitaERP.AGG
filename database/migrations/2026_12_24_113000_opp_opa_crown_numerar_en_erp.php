<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crown: OPP y OPA dejan de numerar en Anita y pasan al numerador del ERP.
 * OPP se alinea al último grabado (piso 220714). OPA es otra serie (piso 6817).
 * Los huecos históricos no se rebobinan.
 */
return new class extends Migration
{
    private const PISO_OPP = 220714;

    private const PISO_OPA = 6817;

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        if (! Schema::hasTable('sistema_numerador') || ! Schema::hasColumn('sistema_numerador', 'numera_en_erp')) {
            throw new RuntimeException('Falta sistema_numerador.numera_en_erp para pasar OPP/OPA de Crown al ERP.');
        }

        $this->activar('caja.OPP', 'OPP', self::PISO_OPP);
        $this->activar('caja.OPA', 'OPA', self::PISO_OPA);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            return;
        }

        if (! Schema::hasTable('sistema_numerador') || ! Schema::hasColumn('sistema_numerador', 'numera_en_erp')) {
            return;
        }

        DB::table('sistema_numerador')
            ->whereIn('codigo', ['caja.OPP', 'caja.OPA'])
            ->update(['numera_en_erp' => false]);
    }

    private function activar(string $codigo, string $abreviatura, int $piso): void
    {
        $filas = DB::table('sistema_numerador')->where('codigo', $codigo)->get();
        if ($filas->isEmpty()) {
            throw new RuntimeException('No está el numerador '.$codigo.' de Crown.');
        }

        foreach ($filas as $fila) {
            $empresaId = (int) $fila->empresa_id;
            $maxGrabado = $this->maximoGrabado($empresaId, $abreviatura);
            $ultimo = max($piso, $maxGrabado, (int) $fila->ultimo_numero);

            DB::table('sistema_numerador')
                ->where('id', $fila->id)
                ->update([
                    'ultimo_numero' => $ultimo,
                    'numera_en_erp' => true,
                    'observacion' => 'Crown: '.$abreviatura.' numera en el ERP. Serie alineada en '.$ultimo.' el 24/12/2026.',
                    'updated_at' => now(),
                ]);
        }
    }

    private function maximoGrabado(int $empresaId, string $abreviatura): int
    {
        $max = 0;

        $pagos = DB::table('pagoproveedor')
            ->where('empresa_id', $empresaId)
            ->where('tipocomprobante', $abreviatura)
            ->pluck('numerotransaccion');
        foreach ($pagos as $numero) {
            $max = max($max, $this->entero($numero));
        }

        $tipoId = (int) DB::table('tipotransaccion_caja')->where('abreviatura', $abreviatura)->value('id');
        if ($tipoId > 0) {
            $movimientos = DB::table('caja_movimiento')
                ->where('empresa_id', $empresaId)
                ->where('tipotransaccion_caja_id', $tipoId)
                ->pluck('numerotransaccion');
            foreach ($movimientos as $numero) {
                $max = max($max, $this->entero($numero));
            }
        }

        return $max;
    }

    private function entero(mixed $numero): int
    {
        $texto = trim((string) $numero);
        if ($texto === '' || ! ctype_digit($texto)) {
            return 0;
        }

        return (int) $texto;
    }
};
