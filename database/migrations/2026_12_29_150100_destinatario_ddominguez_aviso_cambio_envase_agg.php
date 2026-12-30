<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AGG: el aviso de cambio de envase lo recibe Diego Dominguez (Gastronomía).
 * El resto se agrega desde Configuración → Avisos.
 */
return new class extends Migration
{
    private const MODULO = 'stock';

    private const CODIGO = 'articulo_cambio_envase';

    private const USUARIO = 'ddominguez';

    public function up(): void
    {
        if (! $this->aplica()) {
            return;
        }

        $tipoId = $this->tipoId();
        $usuario = DB::table('usuario')
            ->where('usuario', self::USUARIO)
            ->where('suspendido', false)
            ->first(['id', 'email']);
        $email = strtolower(trim((string) ($usuario->email ?? '')));
        if ($tipoId <= 0 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $existe = DB::table('modulo_aviso_destinatario')
            ->where('modulo_aviso_tipo_id', $tipoId)
            ->where('usuario_id', (int) $usuario->id)
            ->exists();
        if ($existe) {
            return;
        }

        $now = now();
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

    public function down(): void
    {
        if (! $this->aplica()) {
            return;
        }

        $usuarioId = (int) DB::table('usuario')->where('usuario', self::USUARIO)->value('id');
        DB::table('modulo_aviso_destinatario')
            ->where('modulo_aviso_tipo_id', $this->tipoId())
            ->where('usuario_id', $usuarioId)
            ->delete();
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
