<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionReglaClave;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: programa de impresión del reparto (transporte) 90.
 *
 * - FACTURA: ORIGINAL en papel y DUPLICADO al NAS. Sin triplicado.
 * - REMITO: solo el DUPLICADO, y solo al NAS. No sale en papel.
 * - PEDIDO: ORIGINAL y DUPLICADO en papel, siempre.
 *
 * El programa prevalece sobre el del vendedor en este transporte.
 * Un programa de cliente sigue ganando.
 */
return new class extends Migration
{
    private const CODIGO = 'REPARTO_90';

    private const NOMBRE = 'Reparto 90 (factura original + dup NAS; remito solo dup NAS; 2 pedidos)';

    private const CODIGO_TRANSPORTE = '90';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_programa')
            || ! Schema::hasTable('comprobante_impresion_formulario')
            || ! Schema::hasTable('comprobante_impresion_copia')
            || ! Schema::hasTable('comprobante_impresion_regla')
            || ! Schema::hasTable('transporte')
            || ! Schema::hasTable('salida')) {
            return;
        }

        if (! Schema::hasColumn('comprobante_impresion_programa', 'prevalece_sobre_vendedor')) {
            Schema::table('comprobante_impresion_programa', function (Blueprint $table) {
                $table->boolean('prevalece_sobre_vendedor')->default(false);
            });
        }

        $transporteId = (int) (DB::table('transporte')
            ->where('codigo', self::CODIGO_TRANSPORTE)
            ->value('id') ?? 0);
        if ($transporteId <= 0) {
            return;
        }

        $origen = DB::table('comprobante_impresion_programa')
            ->where('codigo', 'DEFAULT')
            ->orderByDesc('empresa_id')
            ->first();
        if (! $origen) {
            return;
        }

        $salidaNasFacturaId = $this->salidaNas('FACTURA', 'NAS Facturas');
        $salidaNasRemitoId = $this->salidaNas('REMITO', 'NAS Remitos');
        if ($salidaNasFacturaId === null || $salidaNasRemitoId === null) {
            throw new RuntimeException('Reparto 90: falta la salida NAS de facturas o de remitos.');
        }

        $ahora = now();
        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);
        if ($programaId > 0) {
            DB::table('comprobante_impresion_programa')
                ->where('id', $programaId)
                ->update([
                    'nombre' => self::NOMBRE,
                    'pedido_solo_si_cliente_divide' => 0,
                    'prevalece_sobre_vendedor' => 1,
                    'updated_at' => $ahora,
                ]);

            return;
        }

        $cabecera = [
            'codigo' => self::CODIGO,
            'nombre' => self::NOMBRE,
            'empresa_id' => $origen->empresa_id,
            'permite_disparo_al_grabar' => (int) $origen->permite_disparo_al_grabar,
            'enviar_automatico_al_facturar' => (int) ($origen->enviar_automatico_al_facturar ?? 1),
            'plan_con_envios' => (int) ($origen->plan_con_envios ?? 0),
            'pedido_solo_si_cliente_divide' => 0,
            'prevalece_sobre_vendedor' => 1,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ];
        if (Schema::hasColumn('comprobante_impresion_programa', 'origen_aplicable')) {
            $cabecera['origen_aplicable'] = null;
        }

        $programaId = (int) DB::table('comprobante_impresion_programa')->insertGetId($cabecera);

        $formFacturaId = $this->crearFormulario($programaId, 10, 'FACTURA', $ahora);
        $this->crearCopia($formFacturaId, 10, 'ORI', 'ORIGINAL', 'Cliente', null, $ahora);
        $this->crearCopia($formFacturaId, 20, 'DUP', 'DUPLICADO', 'Archivo', $salidaNasFacturaId, $ahora);

        $formRemitoId = $this->crearFormulario($programaId, 20, 'REMITO', $ahora);
        $this->crearCopia($formRemitoId, 10, 'DUP', 'DUPLICADO', 'Archivo', $salidaNasRemitoId, $ahora);

        $formPedidoId = $this->crearFormulario($programaId, 30, 'PEDIDO', $ahora);
        $this->crearCopia($formPedidoId, 10, 'ORI', 'ORIGINAL', 'Cliente', null, $ahora);
        $this->crearCopia($formPedidoId, 20, 'DUP', 'DUPLICADO', 'Archivo', null, $ahora);

        DB::table('comprobante_impresion_regla')->insert([
            'programa_id' => $programaId,
            'clave' => ComprobanteImpresionReglaClave::TRANSPORTE,
            'valor_id' => $transporteId,
            'prioridad' => (int) (ComprobanteImpresionReglaClave::PRECEDENCIA[ComprobanteImpresionReglaClave::TRANSPORTE] ?? 30),
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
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
        if ($programaId > 0) {
            $formIds = DB::table('comprobante_impresion_formulario')
                ->where('programa_id', $programaId)
                ->pluck('id');
            if ($formIds->isNotEmpty() && Schema::hasTable('comprobante_impresion_copia')) {
                DB::table('comprobante_impresion_copia')->whereIn('formulario_id', $formIds)->delete();
            }
            if (Schema::hasTable('comprobante_impresion_formulario')) {
                DB::table('comprobante_impresion_formulario')->where('programa_id', $programaId)->delete();
            }
            if (Schema::hasTable('comprobante_impresion_regla')) {
                DB::table('comprobante_impresion_regla')->where('programa_id', $programaId)->delete();
            }
            DB::table('comprobante_impresion_programa')->where('id', $programaId)->delete();
        }

        if (Schema::hasColumn('comprobante_impresion_programa', 'prevalece_sobre_vendedor')) {
            Schema::table('comprobante_impresion_programa', function (Blueprint $table) {
                $table->dropColumn('prevalece_sobre_vendedor');
            });
        }
    }

    private function salidaNas(string $formulario, string $nombreSalida): ?int
    {
        $formId = (int) (DB::table('comprobante_impresion_formulario as f')
            ->join('comprobante_impresion_programa as p', 'p.id', '=', 'f.programa_id')
            ->where('p.codigo', 'DEFAULT')
            ->where('f.formulario', $formulario)
            ->value('f.id') ?? 0);
        if ($formId > 0) {
            $salidaId = DB::table('comprobante_impresion_copia')
                ->where('formulario_id', $formId)
                ->where('codigo', 'DUP')
                ->value('salida_id');
            if ($salidaId) {
                return (int) $salidaId;
            }
        }

        $salidaId = DB::table('salida')->where('nombre', $nombreSalida)->value('id');

        return $salidaId ? (int) $salidaId : null;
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
