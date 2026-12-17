<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionReglaClave;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: programa propio para cliente 10660 (INC SOCIEDAD ANONIMA / Carrefour).
 *
 * Solo FACTURA: ORIGINAL (papel) + DUPLICADO (NAS). Sin triplicado, remito ni pedido.
 * Separa a INC del programa compartido CLIENTE_6087_CINAMIG (que sigue con ORI+TRI+DUP).
 */
return new class extends Migration
{
    private const CODIGO = 'CLIENTE_10660_INC_SA';

    private const NOMBRE = 'Cliente 10660 INC SA (factura original + dup NAS)';

    private const CODIGO_CLIENTE = '10660';

    private const CODIGO_CINAMIG = 'CLIENTE_6087_CINAMIG';

    private const NOMBRE_CINAMIG = 'Cliente 6087 CINAMIG (factura original+triplicado+dup NAS)';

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
            $attrs = [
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
            ];
            if (Schema::hasColumn('comprobante_impresion_programa', 'prevalece_sobre_vendedor')) {
                $attrs['prevalece_sobre_vendedor'] = 0;
            }
            $programaId = (int) DB::table('comprobante_impresion_programa')->insertGetId($attrs);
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

        $this->asegurarSoloFacturaOriNas($programaId, $salidaNasFacturaId, $ahora);
        $this->asegurarReglaCliente($programaId, $clienteId, $ahora);
        $this->restaurarNombreCinamig($ahora);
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

        $clienteId = (int) (DB::table('cliente')
            ->where('codigo', self::CODIGO_CLIENTE)
            ->value('id') ?? 0);
        $cinamigId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO_CINAMIG)
            ->value('id') ?? 0);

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

        // Devolver INC al programa CINAMIG (estado previo a esta migración).
        if ($clienteId > 0 && $cinamigId > 0) {
            $ahora = now();
            $prioridad = (int) (ComprobanteImpresionReglaClave::PRECEDENCIA[ComprobanteImpresionReglaClave::CLIENTE] ?? 60);
            DB::table('comprobante_impresion_regla')->insert([
                'programa_id' => $cinamigId,
                'clave' => ComprobanteImpresionReglaClave::CLIENTE,
                'valor_id' => $clienteId,
                'prioridad' => $prioridad,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
            DB::table('comprobante_impresion_programa')
                ->where('id', $cinamigId)
                ->update([
                    'nombre' => 'Clientes 6087 CINAMIG + 10660 INC SA (factura original+triplicado+dup NAS)',
                    'updated_at' => $ahora,
                ]);
        }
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

    private function asegurarSoloFacturaOriNas(int $programaId, ?int $salidaNasFacturaId, $ahora): void
    {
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

    private function restaurarNombreCinamig($ahora): void
    {
        DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO_CINAMIG)
            ->update([
                'nombre' => self::NOMBRE_CINAMIG,
                'updated_at' => $ahora,
            ]);
    }
};
