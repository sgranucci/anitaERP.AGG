<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AGG: el aviso de envase distinto en la factura lo reciben Alejandro Blanco (Compras) y
 * Diego Dominguez (Gastronomía).
 * El resto se agrega desde Configuración → Avisos.
 */
return new class extends Migration
{
    private const MODULO = 'stock';

    private const CODIGO = 'recepcion_proveedor_envase_factura';

    private const USUARIOS = ['ablanco', 'ddominguez'];

    public function up(): void
    {
        if (! $this->aplica()) {
            return;
        }

        $tipoId = $this->tipoId();
        if ($tipoId <= 0) {
            return;
        }

        $now = now();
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

        $usuarioIds = DB::table('usuario')->whereIn('usuario', self::USUARIOS)->pluck('id');
        DB::table('modulo_aviso_destinatario')
            ->where('modulo_aviso_tipo_id', $this->tipoId())
            ->whereIn('usuario_id', $usuarioIds)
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
