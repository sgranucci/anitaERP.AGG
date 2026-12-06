<?php

use App\Support\Caja\IngresoEgresoMultichequeSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\ParametroSistemaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo IMC (Ingreso Multicheque) + parámetro cuenta clearing El Bierzo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        $this->sembrarTipoImc();
        $this->sembrarParametroCuentacaja();
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }

        if (Schema::hasTable('parametro_sistema')) {
            DB::table('parametro_sistema')
                ->where('clave', IngresoEgresoMultichequeSupport::CLAVE_CUENTACAJA)
                ->delete();
            Cache::forget('parametro_sistema.mapa');
        }

        // No borra IMC: puede tener movimientos.
    }

    private function sembrarTipoImc(): void
    {
        if (! Schema::hasTable('tipotransaccion_caja')) {
            return;
        }

        $abreviatura = IngresoEgresoMultichequeSupport::ABREV_IMC;
        $existente = DB::table('tipotransaccion_caja')
            ->whereRaw('UPPER(TRIM(abreviatura)) = ?', [$abreviatura])
            ->whereNull('deleted_at')
            ->first();

        $payload = [
            'nombre' => IngresoEgresoMultichequeSupport::NOMBRE,
            'operacion' => IngresoEgresoMultichequeSupport::OPERACION,
            'signo' => 1,
            'estado' => 'A',
            'updated_at' => now(),
        ];

        if ($existente) {
            DB::table('tipotransaccion_caja')->where('id', $existente->id)->update($payload);

            return;
        }

        DB::table('tipotransaccion_caja')->insert(array_merge($payload, [
            'abreviatura' => $abreviatura,
            'created_at' => now(),
        ]));
    }

    private function sembrarParametroCuentacaja(): void
    {
        if (! Schema::hasTable('parametro_sistema') || ! Schema::hasTable('cuentacaja')) {
            return;
        }

        $cuentaId = (int) (DB::table('cuentacaja')
            ->where('codigo', IngresoEgresoMultichequeSupport::CODIGO_CUENTACAJA_DEFAULT)
            ->orderBy('id')
            ->value('id') ?? 0);

        if ($cuentaId <= 0) {
            return;
        }

        $clave = IngresoEgresoMultichequeSupport::CLAVE_CUENTACAJA;
        $existente = DB::table('parametro_sistema')->where('clave', $clave)->first();

        $payload = [
            'grupo' => 'Caja / Ingresos y egresos',
            'etiqueta' => 'Cuenta Multicheque',
            'ayuda' => 'Cuenta de caja clearing Multicheque (cobranzas + I/E IMC).',
            'tipo' => 'cuentacaja',
            'valor' => (string) $cuentaId,
            'orden' => 20,
            'updated_at' => now(),
        ];

        if ($existente) {
            DB::table('parametro_sistema')->where('id', $existente->id)->update($payload);
        } else {
            DB::table('parametro_sistema')->insert(array_merge($payload, [
                'clave' => $clave,
                'created_at' => now(),
            ]));
        }

        Cache::forget('parametro_sistema.mapa');
    }
};
