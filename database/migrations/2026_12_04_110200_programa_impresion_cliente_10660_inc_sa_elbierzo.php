<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionReglaClave;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: suma cliente 10660 (INC SOCIEDAD ANONIMA / Carrefour) al programa
 * CLIENTE_6087_CINAMIG (factura original + triplicado + dup NAS, sin remito/pedido).
 */
return new class extends Migration
{
    private const CODIGO_PROGRAMA = 'CLIENTE_6087_CINAMIG';

    private const NOMBRE = 'Clientes 6087 CINAMIG + 10660 INC SA (factura original+triplicado+dup NAS)';

    private const CODIGO_CLIENTE_INC = '10660';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_programa')
            || ! Schema::hasTable('comprobante_impresion_regla')
            || ! Schema::hasTable('cliente')) {
            return;
        }

        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO_PROGRAMA)
            ->value('id') ?? 0);
        if ($programaId <= 0) {
            return;
        }

        $clienteId = (int) (DB::table('cliente')
            ->where('codigo', self::CODIGO_CLIENTE_INC)
            ->value('id') ?? 0);
        if ($clienteId <= 0) {
            return;
        }

        $ahora = now();

        DB::table('comprobante_impresion_programa')
            ->where('id', $programaId)
            ->update([
                'nombre' => self::NOMBRE,
                'updated_at' => $ahora,
            ]);

        $this->asegurarReglaCliente($programaId, $clienteId, $ahora);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_programa')
            || ! Schema::hasTable('comprobante_impresion_regla')
            || ! Schema::hasTable('cliente')) {
            return;
        }

        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO_PROGRAMA)
            ->value('id') ?? 0);
        if ($programaId <= 0) {
            return;
        }

        $clienteId = (int) (DB::table('cliente')
            ->where('codigo', self::CODIGO_CLIENTE_INC)
            ->value('id') ?? 0);
        if ($clienteId > 0) {
            DB::table('comprobante_impresion_regla')
                ->where('programa_id', $programaId)
                ->where('clave', ComprobanteImpresionReglaClave::CLIENTE)
                ->where('valor_id', $clienteId)
                ->delete();
        }

        DB::table('comprobante_impresion_programa')
            ->where('id', $programaId)
            ->update([
                'nombre' => 'Cliente 6087 CINAMIG (factura original+triplicado+dup NAS)',
                'updated_at' => now(),
            ]);
    }

    private function asegurarReglaCliente(int $programaId, int $clienteId, $ahora): void
    {
        $prioridad = (int) (ComprobanteImpresionReglaClave::PRECEDENCIA[ComprobanteImpresionReglaClave::CLIENTE] ?? 60);

        // Si el cliente ya apuntaba a otro programa, reasignar a este.
        DB::table('comprobante_impresion_regla')
            ->where('clave', ComprobanteImpresionReglaClave::CLIENTE)
            ->where('valor_id', $clienteId)
            ->where('programa_id', '!=', $programaId)
            ->delete();

        $existe = DB::table('comprobante_impresion_regla')
            ->where('programa_id', $programaId)
            ->where('clave', ComprobanteImpresionReglaClave::CLIENTE)
            ->where('valor_id', $clienteId)
            ->exists();
        if ($existe) {
            DB::table('comprobante_impresion_regla')
                ->where('programa_id', $programaId)
                ->where('clave', ComprobanteImpresionReglaClave::CLIENTE)
                ->where('valor_id', $clienteId)
                ->update([
                    'prioridad' => $prioridad,
                    'updated_at' => $ahora,
                ]);

            return;
        }

        DB::table('comprobante_impresion_regla')->insert([
            'programa_id' => $programaId,
            'clave' => ComprobanteImpresionReglaClave::CLIENTE,
            'valor_id' => $clienteId,
            'prioridad' => $prioridad,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }
};
