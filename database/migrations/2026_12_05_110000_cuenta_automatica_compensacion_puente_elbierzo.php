<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Contable\CuentaAutomaticaClaves;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: cuenta puente compensación = 430000000 (Compensacion Proveedor/Cliente)
 * por empresa societaria que la tenga en el plan.
 */
return new class extends Migration
{
    private const CODIGO = '430000000';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('contabilidad_cuenta_automatica') || ! Schema::hasTable('cuentacontable')) {
            return;
        }

        $clave = CuentaAutomaticaClaves::COMPENSACION_PUENTE;
        $now = now();
        $cuentas = DB::table('cuentacontable')
            ->where('codigo', self::CODIGO)
            ->get(['id', 'empresa_id']);

        foreach ($cuentas as $cuenta) {
            $empresaId = (int) $cuenta->empresa_id;
            $cuentaId = (int) $cuenta->id;
            if ($empresaId <= 0 || $cuentaId <= 0) {
                continue;
            }

            $existe = DB::table('contabilidad_cuenta_automatica')
                ->where('empresa_id', $empresaId)
                ->where('clave', $clave)
                ->first();

            if ($existe) {
                DB::table('contabilidad_cuenta_automatica')
                    ->where('id', $existe->id)
                    ->update([
                        'cuentacontable_id' => $cuentaId,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('contabilidad_cuenta_automatica')->insert([
                    'empresa_id' => $empresaId,
                    'clave' => $clave,
                    'cuentacontable_id' => $cuentaId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('contabilidad_cuenta_automatica')) {
            return;
        }

        DB::table('contabilidad_cuenta_automatica')
            ->where('clave', CuentaAutomaticaClaves::COMPENSACION_PUENTE)
            ->delete();
    }
};
