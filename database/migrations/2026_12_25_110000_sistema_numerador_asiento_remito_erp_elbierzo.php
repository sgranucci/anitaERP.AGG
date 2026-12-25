<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Contable\AsientoNumeradorErpSupport;
use App\Support\Ventas\RemitoNumeradorErpSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: asientos y remitos se numeran en el ERP (sistema_numerador), sin pasar por el bridge.
 *
 * Asientos: rango propio desde 3.000.000 en Bierzo (empresa 1) y 100.000 en Villafranca
 * (empresa 2). Al 25/12/2026 Anita llega a 2.127.286 (numerador 501 Bierzo) y 981 (501
 * Villafranca); ctav_nro_asiento es INTEGER.
 *
 * Remitos REM R suc. 1 y 99: nadie emite remitos desde Anita; la serie sigue desde el último
 * grabado en el ERP (igual al numerador compemis 103 / 154 a esa fecha).
 */
return new class extends Migration
{
    /** @var array<int, int> Primer número del rango ERP por empresa_id */
    private const INICIO_RANGO_ASIENTO_POR_EMPRESA = [
        1 => 3000000, // Frig.El Bierzo SA
        2 => 100000,  // Villafranca
    ];

    /** @var list<string> */
    private const SUCURSALES_REMITO = ['1', '99'];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo() || ! Schema::hasTable('sistema_numerador')) {
            return;
        }

        foreach (self::INICIO_RANGO_ASIENTO_POR_EMPRESA as $empresaId => $inicioRango) {
            if (! DB::table('empresa')->where('id', $empresaId)->exists()) {
                continue;
            }
            $this->insertarSiFalta(
                AsientoNumeradorErpSupport::CODIGO,
                $empresaId,
                'Asientos contables (ERP)',
                'contable',
                $inicioRango - 1,
                'Rango propio del ERP desde '.number_format($inicioRango, 0, ',', '.').'. No usa el numerador 501 de Anita ni consulta ctamov.',
            );
        }

        $empresaAncla = RemitoNumeradorErpSupport::empresaAnclaId();
        foreach (self::SUCURSALES_REMITO as $sucursal) {
            $pvIds = DB::table('puntoventa')->get(['id', 'codigo'])
                ->filter(fn ($pv) => RemitoNumeradorErpSupport::sucursalNormalizada((string) $pv->codigo) === $sucursal)
                ->pluck('id')
                ->all();
            if ($pvIds === []) {
                continue;
            }

            $ultimo = max(
                (int) DB::table('remito')->whereIn('puntoventa_id', $pvIds)
                    ->where('tipocomprobante', 'REM')->where('letra', 'R')->max('numero'),
                (int) DB::table('venta')->whereIn('puntoventaremito_id', $pvIds)->max('numeroremito'),
            );

            $this->insertarSiFalta(
                RemitoNumeradorErpSupport::codigo('REM', 'R', $sucursal),
                $empresaAncla,
                'Remitos REM R sucursal '.$sucursal.' (ERP)',
                'ventas',
                $ultimo,
                'Serie única de la sucursal. Numera en el ERP; no reserva en compemis de Anita.',
            );
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo() || ! Schema::hasTable('sistema_numerador')) {
            return;
        }

        // Volver a Anita sin borrar el historial: el numerador queda inactivo.
        DB::table('sistema_numerador')
            ->where(function ($q) {
                $q->where('codigo', AsientoNumeradorErpSupport::CODIGO)
                    ->orWhere('codigo', 'like', RemitoNumeradorErpSupport::CODIGO_PREFIX.'%');
            })
            ->update(['activo' => false, 'updated_at' => now()]);
    }

    private function insertarSiFalta(
        string $codigo,
        int $empresaId,
        string $nombre,
        string $modulo,
        int $ultimo,
        string $observacion,
    ): void {
        $existe = DB::table('sistema_numerador')
            ->where('codigo', $codigo)
            ->where('empresa_id', $empresaId)
            ->exists();
        if ($existe) {
            return;
        }

        DB::table('sistema_numerador')->insert([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'empresa_id' => $empresaId,
            'modulo' => $modulo,
            'ultimo_numero' => $ultimo,
            'numera_en_erp' => true,
            'anita_sistema' => null,
            'anita_fuente' => null,
            'anita_clave' => null,
            'activo' => true,
            'observacion' => $observacion,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
