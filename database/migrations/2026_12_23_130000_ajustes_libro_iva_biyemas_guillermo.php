<?php

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CUIT_BIYEMAS = '30682403671';

    public function up(): void
    {
        if (! Schema::hasColumn('asiento', 'es_liquidacion_iva')) {
            Schema::table('asiento', function (Blueprint $table) {
                $table->boolean('es_liquidacion_iva')->default(false)->index();
            });
        }

        $empresaId = LibroIvaConfigSupport::empresaIdPorCuit(self::CUIT_BIYEMAS);
        if ($empresaId === null) {
            return;
        }

        // Marcar los asientos de liquidación de IVA de BIYEMAS (noviembre 2026)
        DB::table('asiento')
            ->where('empresa_id', $empresaId)
            ->whereIn('numeroasiento', [371731, 371763, 371764])
            ->update(['es_liquidacion_iva' => true]);

        // Agregar INC S.A. (Carrefour) a 114010-006 de BIYEMAS (directo 100%)
        $existeInc = DB::table('libro_iva_config_cuenta')
            ->where('empresa_id', $empresaId)
            ->where('cuenta_codigo', '114010-006')
            ->where('proveedor_cuit', '30687310434')
            ->exists();

        if (! $existeInc) {
            DB::table('libro_iva_config_cuenta')->insert([
                'empresa_id' => $empresaId,
                'cuenta_codigo' => '114010-006',
                'proveedor_cuit' => '30687310434',
                'clase' => 'directo',
                'porcentaje' => 100.0,
                'requiere_proveedor' => false,
                'vigencia_desde' => '2026-01-01',
                'vigencia_hasta' => null,
                'observacion' => 'INC S.A. (Carrefour) — directo 100%',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Actualizar parámetros de BIYEMAS: retenciones IVA y venta de bienes de uso
        $config = DB::table('libro_iva_config')->where('empresa_id', $empresaId)->first();
        if ($config !== null) {
            $parametros = json_decode((string) $config->parametros, true) ?: [];
            $parametros['cuenta_retenciones_iva'] = '114010-008';
            $parametros['bienes_de_uso_ventas'] = [
                'actividad_origen' => '731009',
                'actividad_destino' => '920009',
                'tipo_operacion' => '2',
            ];
            DB::table('libro_iva_config')
                ->where('id', $config->id)
                ->update([
                    'parametros' => json_encode($parametros),
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        $empresaId = LibroIvaConfigSupport::empresaIdPorCuit(self::CUIT_BIYEMAS);
        if ($empresaId !== null) {
            DB::table('libro_iva_config_cuenta')
                ->where('empresa_id', $empresaId)
                ->where('cuenta_codigo', '114010-006')
                ->where('proveedor_cuit', '30687310434')
                ->delete();
        }

        if (Schema::hasColumn('asiento', 'es_liquidacion_iva')) {
            Schema::table('asiento', function (Blueprint $table) {
                $table->dropColumn('es_liquidacion_iva');
            });
        }
    }
};
