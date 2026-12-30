<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AGG: control diario de facturas que cambiaron el tipo de comprobante respecto de la precarga
 * (compras:control-cambio-tipo-precarga). Destinatarios iniciales: Alejandro Blanco y Sergio.
 * Horario y destinatarios se editan en Configuración → Avisos por módulo.
 */
return new class extends Migration
{
    private const MODULO = 'compras';

    private const CODIGO = 'precarga_cambio_tipo_comprobante';

    private const USUARIOS = ['ablanco', 'sergio'];

    public function up(): void
    {
        if (! $this->aplica()) {
            return;
        }

        $now = now();
        $tipoId = $this->tipoId();
        if ($tipoId <= 0) {
            $fila = [
                'modulo' => self::MODULO,
                'codigo' => self::CODIGO,
                'nombre' => 'Cambios de tipo de comprobante respecto de la precarga',
                'descripcion' => 'Control de solo lectura de las facturas que entraron por IA y quedaron con otro tipo '
                    .'de comprobante (por ejemplo FIB → FIS). Revisa lo cargado desde la corrida anterior hasta ayer. '
                    .'El texto del mail es la introducción y las tablas del informe se agregan debajo. '
                    .'Si no hubo cambios no manda mail.',
                'activo' => true,
                'mail_asunto' => 'Cambios de tipo de comprobante: {cantidad} — {fecha}',
                'mail_texto' => 'Estos comprobantes llegaron por IA y se cargaron con un tipo distinto del que traía la precarga.',
                'mail_remitente' => null,
                'adjuntar_pdf' => false,
                'incluir_link_consulta' => true,
                'disparador' => 'cron',
                'programacion_habilitada' => true,
                'programacion_hora' => '08:30',
                'programacion_dias' => '1,2,3,4,5',
                // La primera corrida es mañana y cubre lo cargado hoy.
                'programacion_ultima_en' => $now->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $fila = array_intersect_key($fila, array_flip(Schema::getColumnListing('modulo_aviso_tipo')));
            $tipoId = (int) DB::table('modulo_aviso_tipo')->insertGetId($fila);
        }

        $usuarios = DB::table('usuario')
            ->whereIn('usuario', self::USUARIOS)
            ->where('suspendido', false)
            ->get(['id', 'email']);
        foreach ($usuarios as $usuario) {
            $email = strtolower(trim((string) $usuario->email));
            $existe = DB::table('modulo_aviso_destinatario')
                ->where('modulo_aviso_tipo_id', $tipoId)
                ->where('usuario_id', (int) $usuario->id)
                ->exists();
            if ($existe || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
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
        if (! $this->aplica()) {
            return;
        }

        $tipoId = $this->tipoId();
        if ($tipoId <= 0) {
            return;
        }
        DB::table('modulo_aviso_destinatario')->where('modulo_aviso_tipo_id', $tipoId)->delete();
        DB::table('modulo_aviso_tipo')->where('id', $tipoId)->delete();
    }

    private function aplica(): bool
    {
        return EntornoEmpresaSupport::esAgg()
            && Schema::hasTable('modulo_aviso_tipo')
            && Schema::hasTable('modulo_aviso_destinatario')
            && Schema::hasTable('usuario');
    }

    private function tipoId(): int
    {
        return (int) DB::table('modulo_aviso_tipo')
            ->where('modulo', self::MODULO)
            ->where('codigo', self::CODIGO)
            ->value('id');
    }
};
