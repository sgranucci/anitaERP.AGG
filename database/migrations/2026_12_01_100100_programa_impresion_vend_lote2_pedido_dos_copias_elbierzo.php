<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: el programa VEND_LOTE2_TRI (vendedores 103/5/17/27/7/25/55)
 * imprime dos copias del pedido (ORIGINAL y DUPLICADO) cuando el pedido sale en la sesión.
 */
return new class extends Migration
{
    private const CODIGO = 'VEND_LOTE2_TRI';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_programa')
            || ! Schema::hasTable('comprobante_impresion_formulario')
            || ! Schema::hasTable('comprobante_impresion_copia')) {
            return;
        }

        $formularioId = $this->formularioPedidoId();
        if ($formularioId <= 0) {
            return;
        }

        $existe = DB::table('comprobante_impresion_copia')
            ->where('formulario_id', $formularioId)
            ->where('codigo', 'DUP')
            ->exists();
        if ($existe) {
            return;
        }

        $ahora = now();
        DB::table('comprobante_impresion_copia')->insert([
            'formulario_id' => $formularioId,
            'orden' => 20,
            'codigo' => 'DUP',
            'leyenda' => 'DUPLICADO',
            'destinatario' => 'Archivo',
            'salida_id' => null,
            'incluir_en_pdf_sesion' => 1,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_copia')) {
            return;
        }

        $formularioId = $this->formularioPedidoId();
        if ($formularioId <= 0) {
            return;
        }

        DB::table('comprobante_impresion_copia')
            ->where('formulario_id', $formularioId)
            ->where('codigo', 'DUP')
            ->delete();
    }

    private function formularioPedidoId(): int
    {
        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);
        if ($programaId <= 0) {
            return 0;
        }

        return (int) (DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $programaId)
            ->where('formulario', 'PEDIDO')
            ->value('id') ?? 0);
    }
};
