<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\RemitoNumeradorErpSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: numerador ERP para remitos REM R sucursal 9 (compemis clave 152 en Anita = 34 al 25/12/2026).
 */
return new class extends Migration
{
    private const PISO_ANITA_REM_R_9 = 34;

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo() || ! Schema::hasTable('sistema_numerador')) {
            return;
        }

        $codigo = RemitoNumeradorErpSupport::codigo('REM', 'R', '9');
        $empresaAncla = RemitoNumeradorErpSupport::empresaAnclaId();

        if (DB::table('sistema_numerador')->where('codigo', $codigo)->where('empresa_id', $empresaAncla)->exists()) {
            return;
        }

        $pvIds = DB::table('puntoventa')->get(['id', 'codigo'])
            ->filter(fn ($pv) => RemitoNumeradorErpSupport::sucursalNormalizada((string) $pv->codigo) === '9')
            ->pluck('id')
            ->all();

        $ultimoErp = $pvIds === [] ? 0 : max(
            (int) DB::table('remito')->whereIn('puntoventa_id', $pvIds)
                ->where('tipocomprobante', 'REM')->where('letra', 'R')->max('numero'),
            (int) DB::table('venta')->whereIn('puntoventaremito_id', $pvIds)->max('numeroremito'),
        );

        DB::table('sistema_numerador')->insert([
            'codigo' => $codigo,
            'nombre' => 'Remitos REM R sucursal 9 (ERP)',
            'empresa_id' => $empresaAncla,
            'modulo' => 'ventas',
            'ultimo_numero' => max(self::PISO_ANITA_REM_R_9, $ultimoErp),
            'numera_en_erp' => true,
            'anita_sistema' => null,
            'anita_fuente' => null,
            'anita_clave' => null,
            'activo' => true,
            'observacion' => 'Serie única de la sucursal 9. Numera en el ERP desde el último de Anita (34); no reserva en compemis.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo() || ! Schema::hasTable('sistema_numerador')) {
            return;
        }

        DB::table('sistema_numerador')
            ->where('codigo', RemitoNumeradorErpSupport::codigo('REM', 'R', '9'))
            ->update(['activo' => false, 'updated_at' => now()]);
    }
};
