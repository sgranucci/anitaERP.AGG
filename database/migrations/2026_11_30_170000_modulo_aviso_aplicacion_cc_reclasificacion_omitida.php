<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso cuando una aplicación de CC de proveedores NO reclasifica porque una de las dos
 * cuentas no está determinada por su documento (sin asiento ERP ni subdiario Anita):
 * la cuenta quedaría sólo por moneda. La aplicación queda sin asiento; contaduría revisa.
 *
 * Destinatarios: Eduardo Galarza y Daiana Sampleben. Editables en
 * Configuración → Avisos por módulo.
 */
return new class extends Migration
{
    private const MODULO = 'compras';

    private const CODIGO = 'aplicacion_cc_reclasificacion_omitida';

    private const EMAILS = ['egalarza@grupoagg.com', 'dsampleben@grupoagg.com'];

    public function up(): void
    {
        // El tipo de aviso existe en todas las instalaciones; se activa o desactiva desde
        // Configuración → Avisos por módulo.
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
                'nombre' => 'Aplicación de cuenta corriente sin reclasificar (cuenta no determinada)',
                'descripcion' => 'Se dispara al aplicar en la cuenta corriente de proveedores cuando las cuentas '
                    .'de los dos lados serían distintas pero una no está determinada por su documento '
                    .'(sin asiento en el ERP ni en el subdiario de Anita). El ERP no genera la reclasificación '
                    .'y la aplicación queda sin asiento para revisión de contaduría.',
                'activo' => true,
                'mail_asunto' => 'Aplicación CC sin asiento por cuenta no determinada — {proveedor} ({empresa})',
                'mail_texto' => "Una aplicación de cuenta corriente de proveedores tenía cuentas de proveedores\n"
                    ."distintas entre deuda y crédito, pero una de las cuentas no se pudo determinar desde su\n"
                    ."documento (sin asiento en el ERP ni en el subdiario de Anita). El sistema NO generó la\n"
                    ."reclasificación: la cuenta se había tomado sólo por la moneda del comprobante.\n\n"
                    ."Conviene verificar en el mayor de Anita dónde quedó contabilizado cada comprobante.\n\n"
                    ."Empresa: {empresa}\n"
                    ."Proveedor: {proveedor}\n"
                    ."Fecha de aplicación: {fecha}\n"
                    ."Deuda: {deuda}\n"
                    ."Crédito aplicado: {credito}\n"
                    ."Importe aplicado: {importe} {moneda}\n",
                'mail_remitente' => null,
                'adjuntar_pdf' => false,
                'incluir_link_consulta' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Destinatarios sólo en AGG: en otras instalaciones se cargan desde la configuración.
        if ($tipoId <= 0 || ! Schema::hasTable('modulo_aviso_destinatario') || ! EntornoEmpresaSupport::esAgg()) {
            return;
        }

        foreach (self::EMAILS as $email) {
            $usuario = DB::table('usuario')->whereRaw('LOWER(email) = ?', [strtolower($email)])->first();
            if ($usuario === null) {
                continue;
            }

            $existe = DB::table('modulo_aviso_destinatario')
                ->where('modulo_aviso_tipo_id', $tipoId)
                ->where(function ($q) use ($usuario, $email) {
                    $q->where('usuario_id', $usuario->id)
                        ->orWhereRaw('LOWER(email) = ?', [strtolower($email)]);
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
