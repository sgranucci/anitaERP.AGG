<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionReglaClave;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo / Neuquén: vendedor 38 pasa a programa propio con copia Mail
 * (además del triplicado papel + NAS). Los vendedores 37/134/34 siguen en VEND_37_38_TRI.
 */
return new class extends Migration
{
    private const CODIGO_ORIGEN = 'VEND_37_38_TRI';

    private const CODIGO_NUEVO = 'VEND_38_TRI_MAIL';

    private const CODIGO_VENDEDOR = '38';

    private const SALIDA_MAIL = 'Mail cliente';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_programa')
            || ! Schema::hasTable('comprobante_impresion_formulario')
            || ! Schema::hasTable('comprobante_impresion_copia')
            || ! Schema::hasTable('comprobante_impresion_regla')
            || ! Schema::hasTable('vendedor')
            || ! Schema::hasTable('salida')) {
            return;
        }

        $vendedorId = (int) (DB::table('vendedor')->where('codigo', self::CODIGO_VENDEDOR)->value('id') ?? 0);
        if ($vendedorId <= 0) {
            return;
        }

        $salidaMailId = (int) (DB::table('salida')->where('nombre', self::SALIDA_MAIL)->value('id') ?? 0);
        if ($salidaMailId <= 0 && Schema::hasColumn('salida', 'envio_mail')) {
            $salidaMailId = (int) (DB::table('salida')->where('envio_mail', true)->value('id') ?? 0);
        }
        if ($salidaMailId <= 0) {
            return;
        }

        $ahora = now();
        $origen = DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO_ORIGEN)
            ->first();
        if (! $origen) {
            return;
        }

        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO_NUEVO)
            ->value('id') ?? 0);

        if ($programaId === 0) {
            $programaId = (int) DB::table('comprobante_impresion_programa')->insertGetId([
                'codigo' => self::CODIGO_NUEVO,
                'nombre' => 'Vendedor 38 Neuquén (triplicado + mail)',
                'empresa_id' => $origen->empresa_id,
                'permite_disparo_al_grabar' => (int) $origen->permite_disparo_al_grabar,
                'enviar_automatico_al_facturar' => (int) ($origen->enviar_automatico_al_facturar ?? 1),
                'plan_con_envios' => (int) ($origen->plan_con_envios ?? 0),
                'pedido_solo_si_cliente_divide' => (int) ($origen->pedido_solo_si_cliente_divide ?? 1),
                'prevalece_sobre_vendedor' => (int) ($origen->prevalece_sobre_vendedor ?? 0),
                'origen_aplicable' => $origen->origen_aplicable ?? null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
            $this->clonarFormulariosYCopias((int) $origen->id, $programaId, $ahora);
        }

        $this->asegurarCopiaMailFactura($programaId, $salidaMailId, $ahora);
        $this->moverReglaVendedor38($programaId, $vendedorId, (int) $origen->id, $ahora);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_programa')
            || ! Schema::hasTable('vendedor')) {
            return;
        }

        $vendedorId = (int) (DB::table('vendedor')->where('codigo', self::CODIGO_VENDEDOR)->value('id') ?? 0);
        $nuevoId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO_NUEVO)
            ->value('id') ?? 0);
        $origenId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO_ORIGEN)
            ->value('id') ?? 0);

        if ($nuevoId > 0 && $vendedorId > 0 && Schema::hasTable('comprobante_impresion_regla')) {
            DB::table('comprobante_impresion_regla')
                ->where('programa_id', $nuevoId)
                ->where('clave', ComprobanteImpresionReglaClave::VENDEDOR)
                ->where('valor_id', $vendedorId)
                ->delete();

            if ($origenId > 0) {
                $existe = DB::table('comprobante_impresion_regla')
                    ->where('programa_id', $origenId)
                    ->where('clave', ComprobanteImpresionReglaClave::VENDEDOR)
                    ->where('valor_id', $vendedorId)
                    ->exists();
                if (! $existe) {
                    $prioridad = (int) (ComprobanteImpresionReglaClave::PRECEDENCIA[ComprobanteImpresionReglaClave::VENDEDOR] ?? 50);
                    $ahora = now();
                    DB::table('comprobante_impresion_regla')->insert([
                        'programa_id' => $origenId,
                        'clave' => ComprobanteImpresionReglaClave::VENDEDOR,
                        'valor_id' => $vendedorId,
                        'prioridad' => $prioridad,
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ]);
                }
            }
        }

        if ($nuevoId <= 0) {
            return;
        }

        $formIds = DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $nuevoId)
            ->pluck('id');
        if ($formIds->isNotEmpty() && Schema::hasTable('comprobante_impresion_copia')) {
            DB::table('comprobante_impresion_copia')->whereIn('formulario_id', $formIds)->delete();
        }
        if (Schema::hasTable('comprobante_impresion_formulario')) {
            DB::table('comprobante_impresion_formulario')->where('programa_id', $nuevoId)->delete();
        }
        if (Schema::hasTable('comprobante_impresion_regla')) {
            DB::table('comprobante_impresion_regla')->where('programa_id', $nuevoId)->delete();
        }
        DB::table('comprobante_impresion_programa')->where('id', $nuevoId)->delete();
    }

    private function clonarFormulariosYCopias(int $origenId, int $destinoId, $ahora): void
    {
        $formularios = DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $origenId)
            ->orderBy('orden')
            ->get();

        foreach ($formularios as $form) {
            $nuevoFormId = (int) DB::table('comprobante_impresion_formulario')->insertGetId([
                'programa_id' => $destinoId,
                'orden' => (int) $form->orden,
                'formulario' => $form->formulario,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);

            $copias = DB::table('comprobante_impresion_copia')
                ->where('formulario_id', $form->id)
                ->orderBy('orden')
                ->get();
            foreach ($copias as $copia) {
                DB::table('comprobante_impresion_copia')->insert([
                    'formulario_id' => $nuevoFormId,
                    'orden' => (int) $copia->orden,
                    'codigo' => $copia->codigo,
                    'leyenda' => $copia->leyenda,
                    'destinatario' => $copia->destinatario,
                    'salida_id' => $copia->salida_id,
                    'incluir_en_pdf_sesion' => (int) $copia->incluir_en_pdf_sesion,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }
        }
    }

    private function asegurarCopiaMailFactura(int $programaId, int $salidaMailId, $ahora): void
    {
        $formId = (int) (DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $programaId)
            ->where('formulario', 'FACTURA')
            ->value('id') ?? 0);
        if ($formId <= 0) {
            return;
        }

        $existeMail = DB::table('comprobante_impresion_copia')
            ->where('formulario_id', $formId)
            ->where(function ($q) use ($salidaMailId) {
                $q->where('codigo', 'MAIL')
                    ->orWhere('salida_id', $salidaMailId);
            })
            ->exists();
        if ($existeMail) {
            return;
        }

        $maxOrden = (int) (DB::table('comprobante_impresion_copia')
            ->where('formulario_id', $formId)
            ->max('orden') ?? 0);

        DB::table('comprobante_impresion_copia')->insert([
            'formulario_id' => $formId,
            'orden' => $maxOrden + 10,
            'codigo' => 'MAIL',
            'leyenda' => 'MAIL',
            'destinatario' => 'Cliente (mail)',
            'salida_id' => $salidaMailId,
            'incluir_en_pdf_sesion' => 0,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    private function moverReglaVendedor38(int $programaNuevoId, int $vendedorId, int $programaOrigenId, $ahora): void
    {
        $prioridad = (int) (ComprobanteImpresionReglaClave::PRECEDENCIA[ComprobanteImpresionReglaClave::VENDEDOR] ?? 50);

        DB::table('comprobante_impresion_regla')
            ->where('programa_id', $programaOrigenId)
            ->where('clave', ComprobanteImpresionReglaClave::VENDEDOR)
            ->where('valor_id', $vendedorId)
            ->delete();

        $existe = DB::table('comprobante_impresion_regla')
            ->where('programa_id', $programaNuevoId)
            ->where('clave', ComprobanteImpresionReglaClave::VENDEDOR)
            ->where('valor_id', $vendedorId)
            ->exists();
        if ($existe) {
            return;
        }

        DB::table('comprobante_impresion_regla')->insert([
            'programa_id' => $programaNuevoId,
            'clave' => ComprobanteImpresionReglaClave::VENDEDOR,
            'valor_id' => $vendedorId,
            'prioridad' => $prioridad,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }
};
