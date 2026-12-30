<?php

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Libro IVA Digital, etapa 2:
 * - libro_iva_config_gasto: cuentas y conceptos de gasto que llevan IVA (V09), por empresa;
 * - parametros.validaciones_al_grabar: 'no', 'aviso' (muestra, no bloquea) o 'error' (bloquea los Error).
 */
return new class extends Migration
{
    private const CUENTAS_INICIALES = ['532040001', '532030002', '532030011'];

    private const CONCEPTO_GASTOS_BANCARIOS = 36;

    public function up(): void
    {
        if (! Schema::hasTable('libro_iva_config_gasto')) {
            Schema::create('libro_iva_config_gasto', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('empresa_id');
                $table->string('cuentacontable_codigo', 20)->nullable();
                $table->unsignedBigInteger('conceptogasto_id')->nullable();
                $table->boolean('lleva_iva')->default(true);
                $table->decimal('alicuota_esperada', 5, 2)->nullable();
                $table->decimal('importe_minimo', 15, 2)->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();
                $table->index(['empresa_id', 'cuentacontable_codigo'], 'lid_cfg_gasto_cuenta_idx');
                $table->index(['empresa_id', 'conceptogasto_id'], 'lid_cfg_gasto_concepto_idx');
            });
        }

        $ahora = now();
        foreach ($this->empresas() as $empresaId) {
            foreach (self::CUENTAS_INICIALES as $codigo) {
                DB::table('libro_iva_config_gasto')->updateOrInsert(
                    ['empresa_id' => $empresaId, 'cuentacontable_codigo' => $codigo, 'conceptogasto_id' => null],
                    ['lleva_iva' => true, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora]
                );
            }
            if (DB::table('conceptogasto')->where('id', self::CONCEPTO_GASTOS_BANCARIOS)->exists()) {
                DB::table('libro_iva_config_gasto')->updateOrInsert(
                    ['empresa_id' => $empresaId, 'cuentacontable_codigo' => null, 'conceptogasto_id' => self::CONCEPTO_GASTOS_BANCARIOS],
                    ['lleva_iva' => true, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora]
                );
            }

            $config = DB::table('libro_iva_config')->where('empresa_id', $empresaId)->first(['id', 'parametros']);
            if ($config === null) {
                continue;
            }
            $parametros = json_decode((string) $config->parametros, true) ?: [];
            $parametros['validaciones_al_grabar'] ??= 'aviso';
            DB::table('libro_iva_config')->where('id', $config->id)->update([
                'parametros' => json_encode($parametros, JSON_UNESCAPED_UNICODE),
                'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        foreach ($this->empresas() as $empresaId) {
            $config = DB::table('libro_iva_config')->where('empresa_id', $empresaId)->first(['id', 'parametros']);
            if ($config === null) {
                continue;
            }
            $parametros = json_decode((string) $config->parametros, true) ?: [];
            unset($parametros['validaciones_al_grabar']);
            DB::table('libro_iva_config')->where('id', $config->id)->update(['parametros' => json_encode($parametros, JSON_UNESCAPED_UNICODE)]);
        }
        Schema::dropIfExists('libro_iva_config_gasto');
    }

    /** BIYEMAS, KANDIKO y REBISCO, si existen en esta instalación. */
    private function empresas(): array
    {
        return array_values(array_filter(array_map(
            static fn (string $cuit): ?int => LibroIvaConfigSupport::empresaIdPorCuit($cuit),
            ['30682403671', '30685217720', '30705464592'],
        )));
    }
};
