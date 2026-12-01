<?php

use App\Support\Caja\Flash\FlashCajaValidacionAvisoSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso evento: Marcela (u otro habilitado) valida el flash de caja.
 * Destinatarios seed AGG: favila / ediaz. Editables en Configuración → Avisos por módulo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        $now = now();
        $modulo = FlashCajaValidacionAvisoSupport::MODULO;
        $codigo = FlashCajaValidacionAvisoSupport::CODIGO;

        $tipoId = (int) (DB::table('modulo_aviso_tipo')
            ->where('modulo', $modulo)
            ->where('codigo', $codigo)
            ->value('id') ?? 0);

        $payload = [
            'nombre' => 'Flash de caja validado',
            'descripcion' => 'Aviso por mail cuando se valida el flash diario (tilde verde en Contable).',
            'activo' => true,
            'mail_asunto' => 'Flash validado {fecha} {empresa}',
            'mail_texto' => "Se validó el flash del {fecha} de {empresa}.\n"
                ."Validó: {validado_por}.\n"
                ."Ya aparece el tilde verde en Contable.",
            'mail_remitente' => null,
            'adjuntar_pdf' => false,
            'incluir_link_consulta' => true,
            'programacion_habilitada' => false,
            'programacion_hora' => null,
            'programacion_dias' => null,
            'updated_at' => $now,
        ];

        if ($tipoId === 0) {
            $tipoId = (int) DB::table('modulo_aviso_tipo')->insertGetId(array_merge($payload, [
                'modulo' => $modulo,
                'codigo' => $codigo,
                'created_at' => $now,
            ]));
        } else {
            DB::table('modulo_aviso_tipo')->where('id', $tipoId)->update($payload);
        }

        if ($tipoId <= 0 || ! EntornoEmpresaSupport::esAgg() || ! Schema::hasTable('modulo_aviso_destinatario')) {
            return;
        }

        if (! Schema::hasTable('usuario')) {
            return;
        }

        foreach (FlashCajaValidacionAvisoSupport::LOGINS_AGG_DEFAULT as $login) {
            $login = strtolower(trim((string) $login));
            if ($login === '') {
                continue;
            }

            $usuario = DB::table('usuario')
                ->whereRaw('LOWER(usuario) = ?', [$login])
                ->where('suspendido', false)
                ->first(['id', 'email']);
            if ($usuario === null) {
                continue;
            }

            $email = strtolower(trim((string) ($usuario->email ?? '')));
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            $existe = DB::table('modulo_aviso_destinatario')
                ->where('modulo_aviso_tipo_id', $tipoId)
                ->where(function ($q) use ($usuario, $email) {
                    $q->where('usuario_id', (int) $usuario->id)
                        ->orWhereRaw('LOWER(email) = ?', [$email]);
                })
                ->exists();
            if ($existe) {
                continue;
            }

            DB::table('modulo_aviso_destinatario')->insert([
                'modulo_aviso_tipo_id' => $tipoId,
                'email' => $email,
                'usuario_id' => (int) $usuario->id,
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
            ->where('modulo', FlashCajaValidacionAvisoSupport::MODULO)
            ->where('codigo', FlashCajaValidacionAvisoSupport::CODIGO)
            ->value('id') ?? 0);
        if ($tipoId <= 0) {
            return;
        }

        if (Schema::hasTable('modulo_aviso_destinatario')) {
            DB::table('modulo_aviso_destinatario')
                ->where('modulo_aviso_tipo_id', $tipoId)
                ->delete();
        }

        DB::table('modulo_aviso_tipo')->where('id', $tipoId)->delete();
    }
};
