<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ferli: aviso diario del control de stock por lote/OT (stock / control_ferli_ot).
 * Sin destinatarios: se cargan en Configuración → Avisos por módulo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! EntornoEmpresaSupport::esFerli() || ! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }
        if (DB::table('modulo_aviso_tipo')->where('modulo', 'stock')->where('codigo', 'control_ferli_ot')->exists()) {
            return;
        }

        $now = now();
        $fila = [
            'modulo' => 'stock',
            'codigo' => 'control_ferli_ot',
            'nombre' => 'Control diario de stock por lote/OT',
            'descripcion' => 'Corre el control de solo lectura del saldo por lote/OT y depósito (Stock por OT, picking, '
                .'egresos, consumo de OT, F1 y datos) y avisa si hay divergencias. Los locales descuentan por '
                .'artículo: sus lotes negativos no se cuentan. «Días» = ventana de los controles por movimiento '
                .'(talles, bajas por reemplazo); los saldos se controlan completos. Sin novedades no manda mail.',
            'activo' => true,
            'mail_asunto' => 'AnitaERP Ferli: control de stock por OT ({divergencias} divergencias, {avisos} avisos)',
            'mail_texto' => "Control de stock por lote/OT del {fecha}.\n\n"
                ."Divergencias (error): {divergencias}\nAvisos: {avisos}\n\n"
                ."{detalle}\n\n"
                ."Detalle completo: {comando}\n",
            'mail_remitente' => null,
            'adjuntar_pdf' => false,
            'incluir_link_consulta' => false,
            'programacion_habilitada' => true,
            'programacion_hora' => '07:00',
            'programacion_dias' => '1,2,3,4,5,6',
            'programacion_ultima_en' => $now->toDateString(),
            // Controles por movimiento (talles, bajas): solo los últimos N días.
            'parametro_dias' => 30,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $fila = array_intersect_key($fila, array_flip(Schema::getColumnListing('modulo_aviso_tipo')));

        DB::table('modulo_aviso_tipo')->insert($fila);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esFerli() || ! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }
        $tipoId = (int) (DB::table('modulo_aviso_tipo')
            ->where('modulo', 'stock')
            ->where('codigo', 'control_ferli_ot')
            ->value('id') ?? 0);
        if ($tipoId <= 0) {
            return;
        }
        if (Schema::hasTable('modulo_aviso_destinatario')) {
            DB::table('modulo_aviso_destinatario')->where('modulo_aviso_tipo_id', $tipoId)->delete();
        }
        DB::table('modulo_aviso_tipo')->where('id', $tipoId)->delete();
    }
};
