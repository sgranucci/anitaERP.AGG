<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso estándar (todas las instalaciones): el envase que declara la factura no coincide con el
 * coeficiente del artículo recibido. Nace sin destinatarios y sin ellos no se lee la factura.
 */
return new class extends Migration
{
    private const MODULO = 'stock';

    private const CODIGO = 'recepcion_proveedor_envase_factura';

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
            'nombre' => 'Recepción: envase de la factura distinto al coeficiente',
            'descripcion' => 'Al vincular la factura a la recepción se lee el PDF y se compara el envase (6X500, CAJA X 48) '
                .'con el coeficiente de los artículos que alimentan un insumo. La misma diferencia no se repite '
                .'hasta pasados los días configurados.',
            'activo' => true,
            'mail_asunto' => 'Envase distinto en factura de {proveedor} — {com_anita}',
            'mail_texto' => "La factura trae un envase distinto al que está cargado en el artículo.\n\n"
                ."Proveedor: {proveedor}\n"
                ."Factura: {factura}\n"
                ."Recepción: {com_anita} del {fecha} — OC {numero_oc}\n"
                ."Recibió: {usuario_recepcion}\n\n"
                ."DIFERENCIAS ({cantidad_diferencias})\n\n{diferencias}\n\n"
                .'Si el proveedor cambió el envase, hay que corregir el coeficiente del artículo. '
                .'El dato se lee de la factura escaneada: verificalo antes de cambiarlo.',
            'mail_remitente' => null,
            'adjuntar_pdf' => false,
            'incluir_link_consulta' => true,
            'parametro_dias' => 30,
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
