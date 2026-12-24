<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Configuración por empresa del Libro IVA Digital (tabla libro_iva_config).
 * Una empresa sin fila activa no usa el borrador, ni las validaciones al grabar, ni el bloqueo.
 */
final class LibroIvaConfigSupport
{
    private static ?bool $algunaActiva = null;

    /**
     * Parámetros de la empresa si tiene la configuración activa; vacío si no.
     *
     * @return array<string, mixed>
     */
    public static function parametros(int $empresaId): array
    {
        if ($empresaId <= 0 || ! Schema::hasTable('libro_iva_config')) {
            return [];
        }
        $valor = DB::table('libro_iva_config')->where('empresa_id', $empresaId)->where('activo', 1)->value('parametros');

        return json_decode((string) ($valor ?? ''), true) ?: [];
    }

    /**
     * Actividad ARCA (6 dígitos) para las ventas emitidas desde estacionamiento en IVA Simple, o null.
     */
    public static function actividadEstacionamiento(int $empresaId): ?string
    {
        $codigo = trim((string) (self::parametros($empresaId)['iva_simple']['actividad_estacionamiento'] ?? ''));

        return $codigo === '' ? null : LibroIvaDigitalIvaSimpleSupport::normalizarCodigoActividad($codigo);
    }

    /**
     * Para mostrar los campos del Libro IVA en formularios comunes (cuentas, conceptos de gasto, asientos).
     */
    public static function algunaActiva(): bool
    {
        if (self::$algunaActiva === null) {
            self::$algunaActiva = Schema::hasTable('libro_iva_config')
                && DB::table('libro_iva_config')->where('activo', 1)->exists();
        }

        return self::$algunaActiva;
    }

    /**
     * Id de la empresa con ese CUIT (empresa.nroinscripcion, con o sin guiones), o null.
     */
    public static function empresaIdPorCuit(string $cuit): ?int
    {
        $buscado = preg_replace('/\D+/', '', $cuit) ?? '';
        if (strlen($buscado) !== 11) {
            return null;
        }
        foreach (DB::table('empresa')->get(['id', 'nroinscripcion']) as $empresa) {
            if ((preg_replace('/\D+/', '', (string) $empresa->nroinscripcion) ?? '') === $buscado) {
                return (int) $empresa->id;
            }
        }

        return null;
    }
}
