<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\ComprobanteImpresionNasVerificacionSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Bierzo: aviso programado de verificación de copia de comprobantes al NAS.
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
        $modulo = ComprobanteImpresionNasVerificacionSupport::MODULO;
        $codigo = ComprobanteImpresionNasVerificacionSupport::CODIGO_AVISO;

        $tipoId = (int) (DB::table('modulo_aviso_tipo')
            ->where('modulo', $modulo)
            ->where('codigo', $codigo)
            ->value('id') ?? 0);

        $payload = [
            'nombre' => ComprobanteImpresionNasVerificacionSupport::NOMBRE_AVISO,
            'descripcion' => ComprobanteImpresionNasVerificacionSupport::DESCRIPCION_AVISO,
            'activo' => $activo,
            'mail_asunto' => 'AnitaERP: problema copia comprobantes NAS ({fecha})',
            'mail_texto' => "Control de copia al NAS del {fecha}.\n\n"
                ."{resumen}\n\n"
                ."{detalle}\n\n"
                ."Reintento pendiente: php artisan ventas:reenviar-impresion-pendiente --dry-run\n"
                ."Verificación: {comando}\n",
            'mail_remitente' => null,
            'adjuntar_pdf' => false,
            'incluir_link_consulta' => false,
            'programacion_habilitada' => $activo,
            'programacion_hora' => ComprobanteImpresionNasVerificacionSupport::HORA_CRON,
            'programacion_dias' => ComprobanteImpresionNasVerificacionSupport::DIAS_CRON,
            'programacion_ultima_en' => $activo ? $now->toDateString() : null,
            'updated_at' => $now,
        ];

        $payload = array_intersect_key($payload, array_flip(Schema::getColumnListing('modulo_aviso_tipo')));

        if ($tipoId === 0) {
            $tipoId = (int) DB::table('modulo_aviso_tipo')->insertGetId(array_merge($payload, [
                'modulo' => $modulo,
                'codigo' => $codigo,
                'created_at' => $now,
            ]));
        } else {
            DB::table('modulo_aviso_tipo')->where('id', $tipoId)->update($payload);
        }

        if ($tipoId <= 0 || ! $activo || ! Schema::hasTable('modulo_aviso_destinatario')) {
            return;
        }

        foreach (ComprobanteImpresionNasVerificacionSupport::EMAILS_DEFAULT as $email) {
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
            ->where('modulo', ComprobanteImpresionNasVerificacionSupport::MODULO)
            ->where('codigo', ComprobanteImpresionNasVerificacionSupport::CODIGO_AVISO)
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
