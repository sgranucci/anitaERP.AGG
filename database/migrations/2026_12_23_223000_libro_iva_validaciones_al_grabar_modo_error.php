<?php

use App\Support\Contable\LibroIvaDigital\LibroIvaConfigSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Libro IVA Digital: "Error no deja grabar; Alerta deja grabar y queda pendiente de aprobación" (BSA, KSA y RSA).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->modo('error');
    }

    public function down(): void
    {
        $this->modo('aviso');
    }

    private function modo(string $modo): void
    {
        foreach (DB::table('libro_iva_config')->whereIn('empresa_id', $this->empresas())->get(['id', 'parametros']) as $config) {
            $parametros = json_decode((string) $config->parametros, true) ?: [];
            $parametros['validaciones_al_grabar'] = $modo;
            DB::table('libro_iva_config')->where('id', $config->id)->update([
                'parametros' => json_encode($parametros, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }

    /** BIYEMAS, KANDIKO y REBISCO, si existen en esta instalación. */
    private function empresas(): array
    {
        return array_values(array_filter(array_map(
            static fn (string $cuit): ?int => LibroIvaConfigSupport::empresaIdPorCuit($cuit),
            ['30682403671', '30685217720', '30705464592'],
        )));
    }
};
