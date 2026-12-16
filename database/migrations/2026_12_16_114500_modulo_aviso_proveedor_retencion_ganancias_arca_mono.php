<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso a Impuestos cuando el pago no retiene por monotributo ARCA
 * y el ABM tipifica otra condición (p. ej. Responsable Inscripto).
 * Destinatario inicial: gsurace. Se edita en Configuración → Avisos.
 */
return new class extends Migration
{
    private const MODULO = 'compras';

    private const CODIGO = 'proveedor_retencion_ganancias_arca_mono';

    /** @var list<string> */
    private const USUARIOS = [
        'gsurace',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        $now = now();
        $tipoId = (int) (DB::table('modulo_aviso_tipo')
            ->where('modulo', self::MODULO)
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);

        if ($tipoId === 0) {
            $tipoId = (int) DB::table('modulo_aviso_tipo')->insertGetId([
                'modulo' => self::MODULO,
                'codigo' => self::CODIGO,
                'nombre' => 'Pago: ARCA monotributo vs ABM',
                'descripcion' => 'Se envía al calcular/retener en un pago cuando ARCA figura como '
                    .'monotributista y el ABM no (p. ej. Responsable Inscripto). El pago no retiene '
                    .'ganancias y avisa a Impuestos para corregir el ABM. Destinatario inicial: gsurace.',
                'activo' => true,
                'mail_asunto' => 'Proveedor {codigo}: ARCA monotributo / ABM desalineado — sin retención',
                'mail_texto' => "En un pago no se retuvo ganancias porque ARCA figura como monotributista "
                    ."y el ABM tiene otra tipificación.\n\n"
                    ."Código: {codigo}\n"
                    ."Nombre: {nombre}\n"
                    ."CUIT: {cuit}\n"
                    ."Condición IVA ABM: {condicioniva}\n"
                    ."Motivo: {motivo}\n"
                    ."Detalle: {mensaje}\n"
                    ."{detalle}\n\n"
                    ."Quién operaba: {usuario}\n"
                    ."Fecha: {fecha}\n\n"
                    ."Corregir condición IVA / retención de ganancias en el ABM del proveedor.\n\n"
                    .'{link_consulta}',
                'mail_remitente' => null,
                'adjuntar_pdf' => false,
                'incluir_link_consulta' => true,
                'disparador' => 'evento',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if ($tipoId <= 0 || ! Schema::hasTable('modulo_aviso_destinatario') || ! Schema::hasTable('usuario')) {
            return;
        }

        $usuarios = DB::table('usuario')
            ->whereIn('usuario', self::USUARIOS)
            ->where('suspendido', false)
            ->whereNotNull('email')
            ->where('email', '<>', '')
            ->get(['id', 'usuario', 'email']);

        foreach ($usuarios as $usuario) {
            $email = strtolower(trim((string) $usuario->email));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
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
                DB::table('modulo_aviso_destinatario')
                    ->where('modulo_aviso_tipo_id', $tipoId)
                    ->where(function ($q) use ($usuario, $email) {
                        $q->where('usuario_id', (int) $usuario->id)
                            ->orWhereRaw('LOWER(email) = ?', [$email]);
                    })
                    ->update([
                        'activo' => true,
                        'updated_at' => $now,
                    ]);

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
            ->where('modulo', self::MODULO)
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);

        if ($tipoId > 0 && Schema::hasTable('modulo_aviso_destinatario')) {
            DB::table('modulo_aviso_destinatario')
                ->where('modulo_aviso_tipo_id', $tipoId)
                ->delete();
        }

        DB::table('modulo_aviso_tipo')
            ->where('modulo', self::MODULO)
            ->where('codigo', self::CODIGO)
            ->delete();
    }
};
