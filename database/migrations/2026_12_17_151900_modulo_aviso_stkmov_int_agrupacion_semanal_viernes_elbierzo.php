<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\StkmovIntAgrupacionSemanalMailSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: aviso viernes 13:00 kilos vendidos totales semana en curso (lunes→viernes).
 * Destinatarios: Roberto, Mario, Fernando Pascua, Maxi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        $now = now();
        $activo = EntornoEmpresaSupport::esElBierzo();
        $codigo = StkmovIntAgrupacionSemanalMailSupport::CODIGO_AVISO_VIERNES;

        $tipoId = (int) (DB::table('modulo_aviso_tipo')
            ->where('modulo', StkmovIntAgrupacionSemanalMailSupport::MODULO)
            ->where('codigo', $codigo)
            ->value('id') ?? 0);

        $payload = [
            'nombre' => StkmovIntAgrupacionSemanalMailSupport::NOMBRE_AVISO_VIERNES,
            'descripcion' => StkmovIntAgrupacionSemanalMailSupport::DESCRIPCION_AVISO_VIERNES,
            'activo' => $activo,
            'mail_asunto' => 'INFORME SEMANA EN CURSO (LUNES A VIERNES) — {fecha_desde} al {fecha_hasta}',
            'mail_texto' => 'Excel semana en curso x agrupación G1–G6 (Villafranca + Bierzo). Lunes → viernes.',
            'mail_remitente' => null,
            'adjuntar_pdf' => false,
            'incluir_link_consulta' => false,
            'programacion_habilitada' => $activo,
            'programacion_hora' => StkmovIntAgrupacionSemanalMailSupport::HORA_CRON_VIERNES,
            'programacion_dias' => StkmovIntAgrupacionSemanalMailSupport::DIAS_CRON_VIERNES,
            'updated_at' => $now,
        ];

        if ($tipoId === 0) {
            $tipoId = (int) DB::table('modulo_aviso_tipo')->insertGetId(array_merge($payload, [
                'modulo' => StkmovIntAgrupacionSemanalMailSupport::MODULO,
                'codigo' => $codigo,
                'created_at' => $now,
            ]));
        } else {
            DB::table('modulo_aviso_tipo')->where('id', $tipoId)->update($payload);
        }

        if ($tipoId <= 0 || ! $activo || ! Schema::hasTable('modulo_aviso_destinatario')) {
            return;
        }

        foreach (StkmovIntAgrupacionSemanalMailSupport::EMAILS_DEFAULT as $email) {
            $email = strtolower(trim((string) $email));
            if ($email === '') {
                continue;
            }
            $existe = DB::table('modulo_aviso_destinatario')
                ->where('modulo_aviso_tipo_id', $tipoId)
                ->whereRaw('LOWER(email) = ?', [$email])
                ->exists();
            if ($existe) {
                continue;
            }
            $usuarioId = DB::table('usuario')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->value('id');
            DB::table('modulo_aviso_destinatario')->insert([
                'modulo_aviso_tipo_id' => $tipoId,
                'email' => $email,
                'usuario_id' => $usuarioId ? (int) $usuarioId : null,
                'empresa_id' => null,
                'centrocosto_id' => null,
                'activo' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        $tipoId = (int) (DB::table('modulo_aviso_tipo')
            ->where('modulo', StkmovIntAgrupacionSemanalMailSupport::MODULO)
            ->where('codigo', StkmovIntAgrupacionSemanalMailSupport::CODIGO_AVISO_VIERNES)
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
