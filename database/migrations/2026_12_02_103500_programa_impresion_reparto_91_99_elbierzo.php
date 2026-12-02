<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionReglaClave;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: programa de impresión para repartos (transporte) 91 a 99.
 *
 * Misma política que REPARTO_101:
 * - FACTURA: no se carga.
 * - REMITO: 3 copias en papel, sin archivo NAS: ORIGINAL, DUPLICADO y TRIPLICADO.
 * - PEDIDO: 2 copias (ORIGINAL y DUPLICADO), siempre.
 *
 * Una regla TRANSPORTE por cada código 91..99. Un vendedor con programa propio sigue
 * ganando (precedencia VENDEDOR > TRANSPORTE), igual que en REPARTO_101.
 */
return new class extends Migration
{
    private const CODIGO = 'REPARTO_91_99';

    /** @var list<string> */
    private const CODIGOS_TRANSPORTE = ['91', '92', '93', '94', '95', '96', '97', '98', '99'];

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_programa')
            || ! Schema::hasTable('comprobante_impresion_formulario')
            || ! Schema::hasTable('comprobante_impresion_copia')
            || ! Schema::hasTable('comprobante_impresion_regla')
            || ! Schema::hasTable('transporte')) {
            return;
        }

        $transporteIds = DB::table('transporte')
            ->whereIn('codigo', self::CODIGOS_TRANSPORTE)
            ->pluck('id', 'codigo');
        if ($transporteIds->isEmpty()) {
            return;
        }

        $origen = DB::table('comprobante_impresion_programa')
            ->where('codigo', 'DEFAULT')
            ->orderByDesc('empresa_id')
            ->first();
        if (! $origen) {
            return;
        }

        $ahora = now();
        $prioridad = (int) (ComprobanteImpresionReglaClave::PRECEDENCIA[ComprobanteImpresionReglaClave::TRANSPORTE] ?? 30);

        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);

        if ($programaId <= 0) {
            $programaId = (int) DB::table('comprobante_impresion_programa')->insertGetId([
                'codigo' => self::CODIGO,
                'nombre' => 'Repartos 91-99 (remito original, duplicado y triplicado sin NAS; 2 pedidos)',
                'empresa_id' => $origen->empresa_id,
                'permite_disparo_al_grabar' => (int) $origen->permite_disparo_al_grabar,
                'enviar_automatico_al_facturar' => (int) ($origen->enviar_automatico_al_facturar ?? 1),
                'plan_con_envios' => (int) ($origen->plan_con_envios ?? 0),
                'pedido_solo_si_cliente_divide' => 0,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);

            $formRemitoId = $this->crearFormulario($programaId, 20, 'REMITO', $ahora);
            $this->crearCopia($formRemitoId, 10, 'ORI', 'ORIGINAL', 'Cliente', null, $ahora);
            $this->crearCopia($formRemitoId, 20, 'DUP', 'DUPLICADO', 'Archivo', null, $ahora);
            $this->crearCopia($formRemitoId, 30, 'TRI', 'TRIPLICADO', 'Chofer', null, $ahora);

            $formPedidoId = $this->crearFormulario($programaId, 30, 'PEDIDO', $ahora);
            $this->crearCopia($formPedidoId, 10, 'ORI', 'ORIGINAL', 'Cliente', null, $ahora);
            $this->crearCopia($formPedidoId, 20, 'DUP', 'DUPLICADO', 'Archivo', null, $ahora);
        }

        foreach (self::CODIGOS_TRANSPORTE as $codigoTransporte) {
            $transporteId = (int) ($transporteIds[$codigoTransporte] ?? 0);
            if ($transporteId <= 0) {
                continue;
            }
            $existe = DB::table('comprobante_impresion_regla')
                ->where('programa_id', $programaId)
                ->where('clave', ComprobanteImpresionReglaClave::TRANSPORTE)
                ->where('valor_id', $transporteId)
                ->exists();
            if ($existe) {
                continue;
            }
            DB::table('comprobante_impresion_regla')->insert([
                'programa_id' => $programaId,
                'clave' => ComprobanteImpresionReglaClave::TRANSPORTE,
                'valor_id' => $transporteId,
                'prioridad' => $prioridad,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_programa')) {
            return;
        }

        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);
        if ($programaId <= 0) {
            return;
        }

        $formIds = DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $programaId)
            ->pluck('id');
        if ($formIds->isNotEmpty()) {
            DB::table('comprobante_impresion_copia')->whereIn('formulario_id', $formIds)->delete();
        }
        DB::table('comprobante_impresion_formulario')->where('programa_id', $programaId)->delete();
        DB::table('comprobante_impresion_regla')->where('programa_id', $programaId)->delete();
        DB::table('comprobante_impresion_programa')->where('id', $programaId)->delete();
    }

    private function crearFormulario(int $programaId, int $orden, string $formulario, $ahora): int
    {
        return (int) DB::table('comprobante_impresion_formulario')->insertGetId([
            'programa_id' => $programaId,
            'orden' => $orden,
            'formulario' => $formulario,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    private function crearCopia(
        int $formularioId,
        int $orden,
        string $codigo,
        string $leyenda,
        string $destinatario,
        ?int $salidaId,
        $ahora
    ): void {
        DB::table('comprobante_impresion_copia')->insert([
            'formulario_id' => $formularioId,
            'orden' => $orden,
            'codigo' => $codigo,
            'leyenda' => $leyenda,
            'destinatario' => $destinatario,
            'salida_id' => $salidaId,
            'incluir_en_pdf_sesion' => 1,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }
};
