<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AGG: el aviso de pago cortado por Retiene ganancias = Sí y Sin código
 * ya llega a Guillermo Surace; se suma Antonella Godino (agodino),
 * que sigue el ABM de proveedores en Impuestos.
 */
return new class extends Migration
{
    private const MODULO = 'compras';

    private const CODIGO = 'proveedor_retencion_ganancias_sin_codigo';

    private const USUARIO = 'agodino';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esAgg()
            || ! Schema::hasTable('modulo_aviso_tipo')
            || ! Schema::hasTable('modulo_aviso_destinatario')
            || ! Schema::hasTable('usuario')
        ) {
            return;
        }

        $usuario = DB::table('usuario')
            ->where('usuario', self::USUARIO)
            ->where('suspendido', false)
            ->whereNotNull('email')
            ->where('email', '<>', '')
            ->first(['id', 'email']);

        if ($usuario === null) {
            return;
        }

        $email = strtolower(trim((string) $usuario->email));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $tipoId = (int) (DB::table('modulo_aviso_tipo')
            ->where('modulo', self::MODULO)
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);
        if ($tipoId <= 0) {
            return;
        }

        $usuarioId = (int) $usuario->id;
        $now = now();

        $existe = DB::table('modulo_aviso_destinatario')
            ->where('modulo_aviso_tipo_id', $tipoId)
            ->where(function ($q) use ($usuarioId, $email) {
                $q->where('usuario_id', $usuarioId)
                    ->orWhereRaw('LOWER(email) = ?', [$email]);
            })
            ->exists();

        if ($existe) {
            DB::table('modulo_aviso_destinatario')
                ->where('modulo_aviso_tipo_id', $tipoId)
                ->where(function ($q) use ($usuarioId, $email) {
                    $q->where('usuario_id', $usuarioId)
                        ->orWhereRaw('LOWER(email) = ?', [$email]);
                })
                ->update([
                    'activo' => true,
                    'updated_at' => $now,
                ]);

            return;
        }

        DB::table('modulo_aviso_destinatario')->insert([
            'modulo_aviso_tipo_id' => $tipoId,
            'email' => $email,
            'usuario_id' => $usuarioId,
            'empresa_id' => null,
            'centrocosto_id' => null,
            'activo' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esAgg()
            || ! Schema::hasTable('modulo_aviso_tipo')
            || ! Schema::hasTable('modulo_aviso_destinatario')
            || ! Schema::hasTable('usuario')
        ) {
            return;
        }

        $usuarioId = (int) (DB::table('usuario')
            ->where('usuario', self::USUARIO)
            ->value('id') ?? 0);
        if ($usuarioId <= 0) {
            return;
        }

        $tipoId = (int) (DB::table('modulo_aviso_tipo')
            ->where('modulo', self::MODULO)
            ->where('codigo', self::CODIGO)
            ->value('id') ?? 0);
        if ($tipoId <= 0) {
            return;
        }

        DB::table('modulo_aviso_destinatario')
            ->where('modulo_aviso_tipo_id', $tipoId)
            ->where('usuario_id', $usuarioId)
            ->delete();
    }
};
