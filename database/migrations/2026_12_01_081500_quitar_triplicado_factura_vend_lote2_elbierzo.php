<?php

use App\Models\Ventas\ComprobanteImpresionCopia;
use App\Models\Ventas\ComprobanteImpresionPrograma;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: el programa VEND_LOTE2_TRI (vendedores 103/5/17/27/7/25/55)
 * deja de imprimir el triplicado de la factura. El triplicado del remito sigue.
 */
return new class extends Migration
{
    private const CODIGO = 'VEND_LOTE2_TRI';

    private const NOMBRE_SIN_TRI_FACTURA = 'Vendedores 103/5/17/27/7/25/55 (factura sin triplicado; remito con triplicado)';

    private const NOMBRE_CON_TRI_FACTURA = 'Vendedores 103/5/17/27/7/25/55 (factura y remito con duplicado archivo y triplicado chofer)';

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

        $formularioId = $this->formularioFacturaId();
        if ($formularioId <= 0) {
            return;
        }

        EloquentAuditDeleteSupport::each(
            ComprobanteImpresionCopia::query()
                ->where('formulario_id', $formularioId)
                ->where('codigo', 'TRI')
        );

        $programa = ComprobanteImpresionPrograma::query()
            ->where('codigo', self::CODIGO)
            ->where('nombre', self::NOMBRE_CON_TRI_FACTURA)
            ->first();
        if ($programa) {
            $programa->nombre = self::NOMBRE_SIN_TRI_FACTURA;
            $programa->save();
        }
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return;
        }
        if (! Schema::hasTable('comprobante_impresion_copia')) {
            return;
        }

        $formularioId = $this->formularioFacturaId();
        if ($formularioId <= 0) {
            return;
        }

        $existe = ComprobanteImpresionCopia::query()
            ->where('formulario_id', $formularioId)
            ->where('codigo', 'TRI')
            ->exists();
        if (! $existe) {
            ComprobanteImpresionCopia::query()->create([
                'formulario_id' => $formularioId,
                'orden' => 30,
                'codigo' => 'TRI',
                'leyenda' => 'TRIPLICADO',
                'destinatario' => 'Chofer',
                'salida_id' => null,
                'incluir_en_pdf_sesion' => true,
            ]);
        }

        $programa = ComprobanteImpresionPrograma::query()
            ->where('codigo', self::CODIGO)
            ->where('nombre', self::NOMBRE_SIN_TRI_FACTURA)
            ->first();
        if ($programa) {
            $programa->nombre = self::NOMBRE_CON_TRI_FACTURA;
            $programa->save();
        }
    }

    private function formularioFacturaId(): int
    {
        $programaId = (int) (DB::table('comprobante_impresion_programa')
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);
        if ($programaId <= 0) {
            return 0;
        }

        return (int) (DB::table('comprobante_impresion_formulario')
            ->where('programa_id', $programaId)
            ->where('formulario', 'FACTURA')
            ->value('id') ?? 0);
    }
};
