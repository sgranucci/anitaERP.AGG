<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionReglaClave;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: programa de impresión del reparto (transporte) 1, Casa 1er. turno.
 *
 * - FACTURA: ORIGINAL en papel y DUPLICADO al NAS. Sin triplicado.
 * - REMITO: no se carga. Al facturar no sale remito.
 * - PEDIDO: ORIGINAL y DUPLICADO en papel, solo si esa factura se dividió.
 *
 * El transporte 1 es tipoexpreso Normal: no parte Villafranca. El tilde de
 * pedido deja el pedido listo por si el tipo de expreso cambia.
 *
 * El programa prevalece sobre el del vendedor (hoy Omar / lote 2 imprime
 * remito en este transporte). Un programa de cliente sigue ganando.
 */
return new class extends Migration
{
    private const CODIGO = 'REPARTO_1';

    private const NOMBRE = 'Reparto 1 (factura original + dup NAS; sin remito; pedido si divide)';

    private const CODIGO_TRANSPORTE = '1';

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

        $salidaNasFacturaId = $this->salidaNasFacturaId((int) $origen->id);
        if ($salidaNasFacturaId === null) {
            throw new RuntimeException('Reparto 1: falta la salida NAS de facturas.');
        }

        $ahora = now();
        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);

        $cabecera = [
            'nombre' => self::NOMBRE,
            'pedido_solo_si_cliente_divide' => 1,
            'updated_at' => $ahora,
        ];
        if (Schema::hasColumn('comprobante_impresion_programa', 'prevalece_sobre_vendedor')) {
            $cabecera['prevalece_sobre_vendedor'] = 1;
        }
        if (Schema::hasColumn('comprobante_impresion_programa', 'origen_aplicable')) {
            $cabecera['origen_aplicable'] = null;
        }

        if ($programaId === 0) {
            $programaId = (int) DB::table('comprobante_impresion_programa')->insertGetId(array_merge($cabecera, [
                'codigo' => self::CODIGO,
                'empresa_id' => $origen->empresa_id,
                'permite_disparo_al_grabar' => (int) $origen->permite_disparo_al_grabar,
                'enviar_automatico_al_facturar' => (int) ($origen->enviar_automatico_al_facturar ?? 1),
                'plan_con_envios' => 0,
                'created_at' => $ahora,
            ]));
        } else {
            DB::table('comprobante_impresion_programa')
                ->where('id', $programaId)
                ->update($cabecera);
        }

        $this->asegurarFormularios($programaId, $salidaNasFacturaId, $ahora);
        $this->asegurarReglaTransporte($programaId, $transporteId, $ahora);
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

    private function salidaNasFacturaId(int $programaDefaultId): ?int
    {
        $formFacturaId = (int) (DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $programaDefaultId)
            ->where('formulario', 'FACTURA')
            ->value('id') ?? 0);
        if ($formFacturaId > 0) {
            $salidaId = DB::table('comprobante_impresion_copia')
                ->where('formulario_id', $formFacturaId)
                ->where('codigo', 'DUP')
                ->value('salida_id');
            if ($salidaId) {
                return (int) $salidaId;
            }
        }

        $salidaId = DB::table('salida')->where('nombre', 'NAS Facturas')->value('id');

        return $salidaId ? (int) $salidaId : null;
    }

    private function asegurarFormularios(int $programaId, int $salidaNasFacturaId, $ahora): void
    {
        $formsAjenos = DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $programaId)
            ->whereNotIn('formulario', ['FACTURA', 'PEDIDO'])
            ->pluck('id');
        if ($formsAjenos->isNotEmpty()) {
            DB::table('comprobante_impresion_copia')->whereIn('formulario_id', $formsAjenos)->delete();
            DB::table('comprobante_impresion_formulario')->whereIn('id', $formsAjenos)->delete();
        }

        $formFacturaId = $this->asegurarFormulario($programaId, 10, 'FACTURA', $ahora);
        $this->asegurarCopias($formFacturaId, [
            [
                'orden' => 10,
                'codigo' => 'ORI',
                'leyenda' => 'ORIGINAL',
                'destinatario' => 'Cliente',
                'salida_id' => null,
                'incluir_en_pdf_sesion' => 1,
            ],
            [
                'orden' => 20,
                'codigo' => 'DUP',
                'leyenda' => 'DUPLICADO',
                'destinatario' => 'Archivo',
                'salida_id' => $salidaNasFacturaId,
                'incluir_en_pdf_sesion' => 1,
            ],
        ], $ahora);

        $formPedidoId = $this->asegurarFormulario($programaId, 30, 'PEDIDO', $ahora);
        $this->asegurarCopias($formPedidoId, [
            [
                'orden' => 10,
                'codigo' => 'ORI',
                'leyenda' => 'ORIGINAL',
                'destinatario' => 'Cliente',
                'salida_id' => null,
                'incluir_en_pdf_sesion' => 1,
            ],
            [
                'orden' => 20,
                'codigo' => 'DUP',
                'leyenda' => 'DUPLICADO',
                'destinatario' => 'Archivo',
                'salida_id' => null,
                'incluir_en_pdf_sesion' => 1,
            ],
        ], $ahora);
    }

    private function asegurarFormulario(int $programaId, int $orden, string $formulario, $ahora): int
    {
        $formId = (int) (DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $programaId)
            ->where('formulario', $formulario)
            ->value('id') ?? 0);
        if ($formId === 0) {
            return (int) DB::table('comprobante_impresion_formulario')->insertGetId([
                'programa_id' => $programaId,
                'orden' => $orden,
                'formulario' => $formulario,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }

        DB::table('comprobante_impresion_formulario')
            ->where('id', $formId)
            ->update(['orden' => $orden, 'updated_at' => $ahora]);

        return $formId;
    }

    /**
     * @param  list<array{orden: int, codigo: string, leyenda: string, destinatario: string, salida_id: ?int, incluir_en_pdf_sesion: int}>  $deseadas
     */
    private function asegurarCopias(int $formularioId, array $deseadas, $ahora): void
    {
        $idsOk = [];
        foreach ($deseadas as $copia) {
            $existente = DB::table('comprobante_impresion_copia')
                ->where('formulario_id', $formularioId)
                ->where('codigo', $copia['codigo'])
                ->first();
            $attrs = array_merge($copia, [
                'formulario_id' => $formularioId,
                'updated_at' => $ahora,
            ]);
            if ($existente) {
                DB::table('comprobante_impresion_copia')
                    ->where('id', $existente->id)
                    ->update($attrs);
                $idsOk[] = (int) $existente->id;
            } else {
                $attrs['created_at'] = $ahora;
                $idsOk[] = (int) DB::table('comprobante_impresion_copia')->insertGetId($attrs);
            }
        }

        DB::table('comprobante_impresion_copia')
            ->where('formulario_id', $formularioId)
            ->whereNotIn('id', $idsOk)
            ->delete();
    }

    private function asegurarReglaTransporte(int $programaId, int $transporteId, $ahora): void
    {
        $prioridad = (int) (ComprobanteImpresionReglaClave::PRECEDENCIA[ComprobanteImpresionReglaClave::TRANSPORTE] ?? 30);

        $existe = DB::table('comprobante_impresion_regla')
            ->where('programa_id', $programaId)
            ->where('clave', ComprobanteImpresionReglaClave::TRANSPORTE)
            ->where('valor_id', $transporteId)
            ->exists();
        if ($existe) {
            DB::table('comprobante_impresion_regla')
                ->where('programa_id', $programaId)
                ->where('clave', ComprobanteImpresionReglaClave::TRANSPORTE)
                ->where('valor_id', $transporteId)
                ->update([
                    'prioridad' => $prioridad,
                    'updated_at' => $ahora,
                ]);

            return;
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
};
