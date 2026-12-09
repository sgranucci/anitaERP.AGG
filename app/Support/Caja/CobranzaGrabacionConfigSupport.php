<?php

namespace App\Support\Caja;

use App\Models\Caja\CobranzaConfig;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Support\Facades\Schema;

/**
 * Alta de cobranza por empresa: PRE CARGA o CONFIRMADA al grabar.
 * Pantalla: Configuración → Configuración por módulo → Caja → Configuración de cobranzas.
 */
final class CobranzaGrabacionConfigSupport
{
    public const CON_PRECARGA = 'CON_PRECARGA';

    public const SIN_PRECARGA = 'SIN_PRECARGA';

    /**
     * Sin fila por empresa: COBRANZA_GRABACION si está cargada; si no, precarga solo en AGG.
     */
    public static function valorInstalacion(): string
    {
        $override = config('cobranza.GRABACION');
        if (is_string($override) && trim($override) !== '') {
            return self::normalizar($override);
        }

        return EntornoEmpresaSupport::esAgg() ? self::CON_PRECARGA : self::SIN_PRECARGA;
    }

    public static function grabacion(int $empresaId): string
    {
        if ($empresaId <= 0 || ! Schema::hasTable('cobranza_config')) {
            return self::valorInstalacion();
        }

        $valor = CobranzaConfig::query()
            ->where('empresa_id', $empresaId)
            ->value('grabacion');
        if ($valor === null || trim((string) $valor) === '') {
            return self::valorInstalacion();
        }

        return self::normalizar((string) $valor);
    }

    public static function esConPrecarga(int $empresaId): bool
    {
        return self::grabacion($empresaId) === self::CON_PRECARGA;
    }

    public static function estadoAlta(int $empresaId): string
    {
        return self::esConPrecarga($empresaId) ? 'PRE CARGA' : 'CONFIRMADA';
    }

    /**
     * @param  iterable<int, mixed>  $empresas
     * @return array<string, string>
     */
    public static function mapaPorEmpresas(iterable $empresas): array
    {
        $ids = [];
        foreach ($empresas as $empresa) {
            $id = (int) (is_object($empresa) ? ($empresa->id ?? 0) : $empresa);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }

        $guardadas = [];
        if (Schema::hasTable('cobranza_config')) {
            $guardadas = CobranzaConfig::query()
                ->whereIn('empresa_id', $ids)
                ->pluck('grabacion', 'empresa_id')
                ->all();
        }

        $mapa = [];
        $defecto = self::valorInstalacion();
        foreach ($ids as $id) {
            $valor = trim((string) ($guardadas[$id] ?? ''));
            $mapa[(string) $id] = $valor === '' ? $defecto : self::normalizar($valor);
        }

        return $mapa;
    }

    public static function guardar(int $empresaId, string $grabacion): void
    {
        CobranzaConfig::query()->updateOrCreate(
            ['empresa_id' => $empresaId],
            ['grabacion' => self::normalizar($grabacion)]
        );
    }

    public static function normalizar(string $grabacion): string
    {
        return strtoupper(trim($grabacion)) === self::SIN_PRECARGA ? self::SIN_PRECARGA : self::CON_PRECARGA;
    }
}
