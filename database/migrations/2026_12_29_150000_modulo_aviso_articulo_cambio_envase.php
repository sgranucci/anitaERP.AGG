<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso estándar (todas las instalaciones): cambió el envase de un artículo de compra
 * que alimenta un insumo. Nace sin destinatarios: se cargan en Configuración → Avisos.
 */
return new class extends Migration
{
    private const MODULO = 'stock';

    private const CODIGO = 'articulo_cambio_envase';

    public function up(): void
    {
        if (! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        $existe = DB::table('modulo_aviso_tipo')
            ->where('modulo', self::MODULO)
            ->where('codigo', self::CODIGO)
            ->exists();
        if ($existe) {
            return;
        }

        $now = now();
        DB::table('modulo_aviso_tipo')->insert([
            'modulo' => self::MODULO,
            'codigo' => self::CODIGO,
            'nombre' => 'Cambio de envase en artículo de compra',
            'descripcion' => 'Se envía al guardar un cambio de coeficiente, unidad de medida, unidades por envase '
                .'o insumo (SKU alternativo) en un artículo de compra vinculado a un insumo, incluida la solapa '
                .'Proveedores. Indica insumo, costo y recetas afectadas.',
            'activo' => true,
            'mail_asunto' => 'Cambio de envase: {sku} {descripcion}',
            'mail_texto' => "Artículo de compra: {sku} {descripcion}\n"
                ."Modificó: {usuario}, el {fecha}\n\n"
                ."QUÉ CAMBIÓ\n{cambios}\n\n"
                ."INSUMO\n{insumo}\n\n"
                ."COSTO\n{costo}\n\n"
                ."PARA REVISAR\n{atencion}\n\n"
                ."RECETAS QUE LO USAN ({cantidad_recetas})\n{recetas}",
            'mail_remitente' => null,
            'adjuntar_pdf' => false,
            'incluir_link_consulta' => true,
            'disparador' => 'evento',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        // Los destinatarios caen por la FK en cascada.
        DB::table('modulo_aviso_tipo')
            ->where('modulo', self::MODULO)
            ->where('codigo', self::CODIGO)
            ->delete();
    }
};
