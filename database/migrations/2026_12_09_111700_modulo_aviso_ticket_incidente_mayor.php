<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Avisos de incidente mayor: declaración y avance de progreso.
 * Destinatarios editables en configuracion/modulo-aviso.
 */
return new class extends Migration
{
    private const MODULO = 'ticket';

    private const EMAIL_DEFAULT = 'soporte@grupoagg.com';

    /** @var list<array{codigo: string, nombre: string, descripcion: string, asunto: string, texto: string}> */
    private const TIPOS = [
        [
            'codigo' => 'incidente_mayor_declaracion',
            'nombre' => 'Declaración de incidente mayor',
            'descripcion' => 'Aviso cuando un ticket se marca como incidente mayor. Destinatarios editables en este ABM.',
            'asunto' => 'Incidente mayor declarado #{id} — {titulo}',
            'texto' => "Se declaró un incidente mayor.\n\n"
                ."Ticket: #{id}\n"
                ."Título: {titulo}\n"
                ."Sala: {sala}\n"
                ."Sector: {sector}\n"
                ."Área: {area}\n"
                ."Estado: {estado}\n"
                ."Declarado por: {declarado_por}\n"
                ."Fecha: {fecha}\n\n"
                ."Comentario:\n{comentario}\n\n"
                .'Abrí el ticket: {link_consulta}',
        ],
        [
            'codigo' => 'incidente_mayor_avance',
            'nombre' => 'Avance de incidente mayor',
            'descripcion' => 'Aviso cuando se carga un avance de progreso en un incidente mayor. Destinatarios editables en este ABM.',
            'asunto' => 'Avance IM #{id} — {titulo}',
            'texto' => "Nuevo avance de incidente mayor.\n\n"
                ."Ticket: #{id}\n"
                ."Título: {titulo}\n"
                ."Estado: {estado}\n"
                ."Registró: {registrado_por}\n"
                ."Fecha/hora avance: {fecha_avance}\n\n"
                ."Hecho:\n{hecho}\n\n"
                ."Pendiente:\n{pendiente}\n\n"
                ."Próximo aviso: {proximo_aviso}\n\n"
                .'Abrí el ticket: {link_consulta}',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        $now = now();
        foreach (self::TIPOS as $tipo) {
            $tipoId = $this->asegurarTipo($tipo, $now);
            $this->asegurarDestinatarioDefault($tipoId, $now);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('modulo_aviso_tipo')) {
            return;
        }

        foreach (self::TIPOS as $tipo) {
            $tipoId = (int) (DB::table('modulo_aviso_tipo')
                ->where('modulo', self::MODULO)
                ->where('codigo', $tipo['codigo'])
                ->value('id') ?? 0);

            if ($tipoId > 0 && Schema::hasTable('modulo_aviso_destinatario')) {
                DB::table('modulo_aviso_destinatario')
                    ->where('modulo_aviso_tipo_id', $tipoId)
                    ->delete();
            }

            DB::table('modulo_aviso_tipo')
                ->where('modulo', self::MODULO)
                ->where('codigo', $tipo['codigo'])
                ->delete();
        }
    }

    /**
     * @param  array{codigo: string, nombre: string, descripcion: string, asunto: string, texto: string}  $tipo
     */
    private function asegurarTipo(array $tipo, $now): int
    {
        $tipoId = (int) (DB::table('modulo_aviso_tipo')
            ->where('modulo', self::MODULO)
            ->where('codigo', $tipo['codigo'])
            ->value('id') ?? 0);

        if ($tipoId > 0) {
            return $tipoId;
        }

        return (int) DB::table('modulo_aviso_tipo')->insertGetId([
            'modulo' => self::MODULO,
            'codigo' => $tipo['codigo'],
            'nombre' => $tipo['nombre'],
            'descripcion' => $tipo['descripcion'],
            'activo' => true,
            'mail_asunto' => $tipo['asunto'],
            'mail_texto' => $tipo['texto'],
            'mail_remitente' => null,
            'adjuntar_pdf' => false,
            'incluir_link_consulta' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function asegurarDestinatarioDefault(int $tipoId, $now): void
    {
        if ($tipoId <= 0 || ! Schema::hasTable('modulo_aviso_destinatario')) {
            return;
        }

        $email = strtolower(self::EMAIL_DEFAULT);
        $ya = DB::table('modulo_aviso_destinatario')
            ->where('modulo_aviso_tipo_id', $tipoId)
            ->where('email', $email)
            ->exists();

        if ($ya) {
            return;
        }

        DB::table('modulo_aviso_destinatario')->insert([
            'modulo_aviso_tipo_id' => $tipoId,
            'email' => $email,
            'usuario_id' => null,
            'empresa_id' => null,
            'centrocosto_id' => null,
            'activo' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
