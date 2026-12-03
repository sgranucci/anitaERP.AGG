<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: vincula San Luis → 211283000 Percepc.IIBB San Luis.
 * Sin esta fila, facturación calcula la perc. en venta/climov pero la omite del asiento/ctamov.
 */
return new class extends Migration
{
    private const PROVINCIA_SAN_LUIS_ID = 19;

    private const CODIGO_CUENTA = '211283000';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('provincia_cuentacontableiibb') || ! Schema::hasTable('cuentacontable')) {
            return;
        }
        if (! DB::table('provincia')->where('id', self::PROVINCIA_SAN_LUIS_ID)->exists()) {
            return;
        }

        $usuarioId = (int) (DB::table('usuario')->orderBy('id')->value('id') ?? 0);
        if ($usuarioId <= 0) {
            return;
        }
        $now = now();

        $cuentas = DB::table('cuentacontable')
            ->where('codigo', self::CODIGO_CUENTA)
            ->get(['id', 'empresa_id']);

        foreach ($cuentas as $cuenta) {
            $empresaId = (int) $cuenta->empresa_id;
            $cuentaId = (int) $cuenta->id;
            if ($empresaId <= 0 || $cuentaId <= 0) {
                continue;
            }
            $ya = DB::table('provincia_cuentacontableiibb')
                ->where('provincia_id', self::PROVINCIA_SAN_LUIS_ID)
                ->where('empresa_id', $empresaId)
                ->exists();
            if ($ya) {
                continue;
            }
            DB::table('provincia_cuentacontableiibb')->insert([
                'provincia_id' => self::PROVINCIA_SAN_LUIS_ID,
                'empresa_id' => $empresaId,
                'cuentacontable_id' => $cuentaId,
                'creousuario_id' => $usuarioId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('provincia_cuentacontableiibb') || ! Schema::hasTable('cuentacontable')) {
            return;
        }

        $cuentaIds = DB::table('cuentacontable')
            ->where('codigo', self::CODIGO_CUENTA)
            ->pluck('id');
        if ($cuentaIds->isEmpty()) {
            return;
        }

        DB::table('provincia_cuentacontableiibb')
            ->where('provincia_id', self::PROVINCIA_SAN_LUIS_ID)
            ->whereIn('cuentacontable_id', $cuentaIds)
            ->delete();
    }
};
