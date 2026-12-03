<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionReglaClave;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: programa para cliente 6087 (CINAMIG S.A.).
 *
 * Solo FACTURA: ORIGINAL (papel), TRIPLICADO (papel), DUPLICADO (NAS).
 * Sin remito ni pedido.
 */
return new class extends Migration
{
    private const CODIGO = 'CLIENTE_6087_CINAMIG';

    private const NOMBRE = 'Cliente 6087 CINAMIG (factura original+triplicado+dup NAS)';

    private const CODIGO_CLIENTE = '6087';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_programa')
            || ! Schema::hasTable('comprobante_impresion_formulario')
            || ! Schema::hasTable('comprobante_impresion_copia')
            || ! Schema::hasTable('comprobante_impresion_regla')
            || ! Schema::hasTable('cliente')) {
            return;
        }

        $ahora = now();
        $origen = DB::table('comprobante_impresion_programa')
            ->where('codigo', 'DEFAULT')
            ->orderByDesc('empresa_id')
            ->first();
        if (! $origen) {
            return;
        }

        $clienteId = (int) (DB::table('cliente')
            ->where('codigo', self::CODIGO_CLIENTE)
            ->value('id') ?? 0);
        if ($clienteId <= 0) {
            return;
        }

        $salidaNasFacturaId = $this->salidaNasFacturaId((int) $origen->id);

        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);

        if ($programaId === 0) {
            $programaId = (int) DB::table('comprobante_impresion_programa')->insertGetId([
                'codigo' => self::CODIGO,
                'nombre' => self::NOMBRE,
                'empresa_id' => $origen->empresa_id,
                'permite_disparo_al_grabar' => (int) $origen->permite_disparo_al_grabar,
                'enviar_automatico_al_facturar' => (int) ($origen->enviar_automatico_al_facturar ?? 1),
                'plan_con_envios' => 0,
                'pedido_solo_si_cliente_divide' => 0,
                'origen_aplicable' => null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        } else {
            DB::table('comprobante_impresion_programa')
                ->where('id', $programaId)
                ->update([
                    'nombre' => self::NOMBRE,
                    'plan_con_envios' => 0,
                    'pedido_solo_si_cliente_divide' => 0,
                    'updated_at' => $ahora,
                ]);
        }

        $this->asegurarSoloFactura($programaId, $salidaNasFacturaId, $ahora);
        $this->asegurarReglaCliente($programaId, $clienteId, $ahora);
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
        if ($formFacturaId <= 0) {
            return null;
        }

        $salidaId = DB::table('comprobante_impresion_copia')
            ->where('formulario_id', $formFacturaId)
            ->where('codigo', 'DUP')
            ->value('salida_id');

        return $salidaId ? (int) $salidaId : null;
    }

    private function asegurarSoloFactura(int $programaId, ?int $salidaNasFacturaId, $ahora): void
    {
        // Quitar remito / pedido / envío si quedaron de un clone previo.
        $formsAjenos = DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $programaId)
            ->where('formulario', '!=', 'FACTURA')
            ->pluck('id');
        if ($formsAjenos->isNotEmpty()) {
            DB::table('comprobante_impresion_copia')->whereIn('formulario_id', $formsAjenos)->delete();
            DB::table('comprobante_impresion_formulario')->whereIn('id', $formsAjenos)->delete();
        }

        $formId = (int) (DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $programaId)
            ->where('formulario', 'FACTURA')
            ->value('id') ?? 0);

        if ($formId === 0) {
            $formId = (int) DB::table('comprobante_impresion_formulario')->insertGetId([
                'programa_id' => $programaId,
                'orden' => 10,
                'formulario' => 'FACTURA',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        } else {
            DB::table('comprobante_impresion_formulario')
                ->where('id', $formId)
                ->update(['orden' => 10, 'updated_at' => $ahora]);
        }

        $deseadas = [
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
                'codigo' => 'TRI',
                'leyenda' => 'TRIPLICADO',
                'destinatario' => 'Chofer',
                'salida_id' => null,
                'incluir_en_pdf_sesion' => 1,
            ],
            [
                'orden' => 30,
                'codigo' => 'DUP',
                'leyenda' => 'DUPLICADO',
                'destinatario' => 'Archivo',
                'salida_id' => $salidaNasFacturaId,
                'incluir_en_pdf_sesion' => 1,
            ],
        ];

        $idsOk = [];
        foreach ($deseadas as $copia) {
            $existente = DB::table('comprobante_impresion_copia')
                ->where('formulario_id', $formId)
                ->where('codigo', $copia['codigo'])
                ->first();
            $attrs = array_merge($copia, [
                'formulario_id' => $formId,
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
            ->where('formulario_id', $formId)
            ->whereNotIn('id', $idsOk)
            ->delete();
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
