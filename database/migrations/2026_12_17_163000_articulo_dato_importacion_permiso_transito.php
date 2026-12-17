<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Separa el permiso de tránsito (PTR) del texto de certificado de origen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('articulo_dato_importacion')) {
            return;
        }

        if (! Schema::hasColumn('articulo_dato_importacion', 'permiso_transito')) {
            Schema::table('articulo_dato_importacion', function (Blueprint $table) {
                $table->string('permiso_transito', 20)->nullable()->after('certificado');
            });
        }

        $filas = DB::table('articulo_dato_importacion')->select(['id', 'certificado', 'permiso_transito'])->get();
        foreach ($filas as $fila) {
            $cert = trim((string) ($fila->certificado ?? ''));
            if ($cert === '') {
                continue;
            }
            $permiso = trim((string) ($fila->permiso_transito ?? ''));
            $ptr = '';
            if (preg_match('/PTR\s*0*(\d+)/i', $cert, $m)) {
                $ptr = $m[1];
            }
            $certLimpio = trim(preg_replace('/\s*PTR\s*0*\d+/i', '', $cert) ?? $cert);
            $certLimpio = $certLimpio !== '' ? mb_substr($certLimpio, 0, 30) : null;
            $permisoFinal = $permiso !== '' ? $permiso : ($ptr !== '' ? $ptr : null);

            DB::table('articulo_dato_importacion')->where('id', $fila->id)->update([
                'certificado' => $certLimpio,
                'permiso_transito' => $permisoFinal,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('articulo_dato_importacion')
            || ! Schema::hasColumn('articulo_dato_importacion', 'permiso_transito')) {
            return;
        }

        $filas = DB::table('articulo_dato_importacion')->select(['id', 'certificado', 'permiso_transito'])->get();
        foreach ($filas as $fila) {
            $cert = trim((string) ($fila->certificado ?? ''));
            $permiso = trim((string) ($fila->permiso_transito ?? ''));
            if ($permiso === '') {
                continue;
            }
            $rearmado = trim($cert.($cert !== '' ? ' ' : '').'PTR '.$permiso);
            DB::table('articulo_dato_importacion')->where('id', $fila->id)->update([
                'certificado' => mb_substr($rearmado, 0, 30),
                'updated_at' => now(),
            ]);
        }

        Schema::table('articulo_dato_importacion', function (Blueprint $table) {
            $table->dropColumn('permiso_transito');
        });
    }
};
