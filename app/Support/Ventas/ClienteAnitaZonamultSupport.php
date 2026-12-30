<?php

namespace App\Support\Ventas;

use App\ApiAnita;
use App\Models\Configuracion\Provincia;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Support\Facades\Log;

/**
 * clim_zonamult en Anita (EL BIERZO) no coincide con provincia.codigo del ERP.
 * ventas.zonamult: jurisdicción AFIP → zonm_codigo.
 * Bierzo Informix usa zonm_jurisdiccion; otros entornos pueden usar zonm_codjur.
 */
final class ClienteAnitaZonamultSupport
{
    /** @var array<int, int>|null jurisdicción => zonm_codigo */
    private static ?array $mapaPorJurisdiccion = null;

    public static function resetCache(): void
    {
        self::$mapaPorJurisdiccion = null;
    }

    /**
     * ERP → Anita: provincia_iibb_id (sede) → clim_zonamult / ven_zonamult.
     * Si no hay sede, el caller puede caer al domicilio.
     */
    public static function codigoDesdeProvinciaIibbId(?int $provinciaIibbId): int
    {
        return self::codigoDesdeProvinciaId($provinciaIibbId);
    }

    /**
     * Anita veni_provincia / clim_zonamult → jurisdicción AFIP (901, 902, 915…).
     * Acepta ya un código 900+ (histórico). 0 si no hay mapa.
     */
    public static function jurisdiccionDesdeCodigoZonamult(?int $codigoZonamult): int
    {
        if ($codigoZonamult === null || $codigoZonamult <= 0) {
            return 0;
        }
        if ($codigoZonamult >= 900) {
            return $codigoZonamult;
        }
        foreach (self::mapaPorJurisdiccion() as $jur => $codigo) {
            if ((int) $codigo === $codigoZonamult) {
                return (int) $jur;
            }
        }
        foreach (self::mapaFallbackConfig() as $jur => $codigo) {
            if ((int) $codigo === $codigoZonamult) {
                return (int) $jur;
            }
        }

        return 0;
    }

    /**
     * Código Anita para venibr.veni_provincia (mismo que ibrxprov.ibrxp_provincia).
     * ibrxprov indexa por zonamult (1=CABA, 4=Neuquén), no por AFIP 901/915.
     * Si ya viene un código corto (menor a 900) se deja; si es AFIP (900+) se convierte.
     */
    public static function codigoDesdeJurisdiccion(int $jurisdiccionOZona): int
    {
        if ($jurisdiccionOZona <= 0) {
            return 0;
        }
        if ($jurisdiccionOZona < 900) {
            return $jurisdiccionOZona;
        }

        $mapa = self::mapaPorJurisdiccion();
        if (isset($mapa[$jurisdiccionOZona]) && (int) $mapa[$jurisdiccionOZona] > 0) {
            return (int) $mapa[$jurisdiccionOZona];
        }

        return 0;
    }

    /**
     * Resuelve veni_provincia desde un concepto de percepción IIBB
     * (provincia_id y/o jurisdicción AFIP).
     *
     * @param  array{provincia_id?: int|string|null, jurisdiccion?: int|string|null}  $concepto
     */
    public static function codigoVenibrDesdeConcepto(array $concepto): int
    {
        $provinciaId = (int) ($concepto['provincia_id'] ?? 0);
        if ($provinciaId > 0) {
            $codigo = self::codigoDesdeProvinciaId($provinciaId);
            if ($codigo > 0) {
                return $codigo;
            }
        }

        return self::codigoDesdeJurisdiccion((int) ($concepto['jurisdiccion'] ?? 0));
    }

    /**
     * Anita → ERP: clim_zonamult → provincia.id de esa jurisdicción (901, 902, …).
     * No usa el domicilio. Null si la zona es 0 o no hay match.
     */
    public static function provinciaIdDesdeCodigoZonamult(?int $codigoZonamult): ?int
    {
        $jurisdiccion = self::jurisdiccionDesdeCodigoZonamult($codigoZonamult);
        if ($jurisdiccion < 900) {
            return null;
        }

        $porJurisdiccion = Provincia::query()
            ->where('jurisdiccion', $jurisdiccion)
            ->value('id');
        if ($porJurisdiccion) {
            return (int) $porJurisdiccion;
        }

        $porCodigo = Provincia::query()
            ->where('codigo', $jurisdiccion)
            ->value('id');

        return $porCodigo ? (int) $porCodigo : null;
    }

    /**
     * Código Anita para clim_zonamult.
     * 1) Busca zonamult por jurisdicción de la provincia.
     * 2) Si no hay match, usa provincia.codigo (comportamiento legacy).
     */
    public static function codigoDesdeProvinciaId(?int $provinciaId): int
    {
        if ($provinciaId === null || $provinciaId <= 0) {
            return 0;
        }

        $provincia = Provincia::query()
            ->select(['id', 'codigo', 'jurisdiccion', 'nombre'])
            ->whereKey($provinciaId)
            ->first();

        return self::codigoDesdeProvincia($provincia);
    }

    public static function codigoDesdeProvincia(?Provincia $provincia): int
    {
        if ($provincia === null) {
            return 0;
        }

        $fallback = max(0, (int) ($provincia->codigo ?? 0));
        $jurisdiccion = self::resolverJurisdiccion($provincia);
        if ($jurisdiccion <= 0) {
            return $fallback;
        }

        $mapa = self::mapaPorJurisdiccion();
        if ($mapa === [] || ! isset($mapa[$jurisdiccion])) {
            return $fallback;
        }

        return $mapa[$jurisdiccion];
    }

    /**
     * Jurisdicción AFIP (900+). Usa provincia.jurisdiccion o inferencia por nombre.
     */
    public static function resolverJurisdiccion(?Provincia $provincia): int
    {
        if ($provincia === null) {
            return 0;
        }

        $jurisdiccion = (int) ($provincia->jurisdiccion ?? 0);
        if ($jurisdiccion >= 900) {
            return $jurisdiccion;
        }

        return self::jurisdiccionDesdeNombre((string) ($provincia->nombre ?? ''));
    }

    public static function jurisdiccionDesdeNombre(string $nombre): int
    {
        $key = self::normalizarNombreProvincia($nombre);
        if ($key === '') {
            return 0;
        }

        $mapa = config('cliente_anita.jurisdiccion_por_nombre_provincia', []);
        if (! is_array($mapa)) {
            return 0;
        }

        return (int) ($mapa[$key] ?? 0);
    }

    public static function normalizarNombreProvincia(string $nombre): string
    {
        $nombre = trim($nombre);
        if ($nombre === '') {
            return '';
        }

        $sinAcentos = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombre);
        if (is_string($sinAcentos) && $sinAcentos !== '') {
            $nombre = $sinAcentos;
        }

        $nombre = strtoupper($nombre);
        $nombre = preg_replace('/[^A-Z0-9]+/', ' ', $nombre) ?? $nombre;

        return trim(preg_replace('/\s+/', ' ', $nombre) ?? $nombre);
    }

    /**
     * @return array<int, int>
     */
    public static function mapaPorJurisdiccion(): array
    {
        if (self::$mapaPorJurisdiccion !== null) {
            return self::$mapaPorJurisdiccion;
        }

        self::$mapaPorJurisdiccion = self::leerMapaDesdeAnita();

        if (self::$mapaPorJurisdiccion === []) {
            self::$mapaPorJurisdiccion = self::mapaFallbackConfig();
            if (self::$mapaPorJurisdiccion !== []) {
                try {
                    Log::info('ClienteAnitaZonamult: usando fallback config cliente_anita.zonamult_por_jurisdiccion');
                } catch (\Throwable) {
                    // CLI sin permiso de escritura en storage/logs
                }
            }
        }

        return self::$mapaPorJurisdiccion;
    }

    /**
     * @return array<int, int>
     */
    private static function leerMapaDesdeAnita(): array
    {
        $mapa = [];

        try {
            $api = new ApiAnita;
            $sistema = (string) config('cliente_anita.sistema', 'ventas');
            // AGG: zonamult solo tiene zonm_codigo. Pedir zonm_jurisdiccion / zonm_codjur
            // dispara UNLOAD 217 aunque después se use el fallback de config.
            if (EntornoEmpresaSupport::esAgg()) {
                if (! self::zonamultLegibleSinJurisdiccion($api, $sistema)) {
                    Log::warning('ClienteAnitaZonamult: no se pudo leer zonamult', [
                        'error' => 'AGG: zonamult sin filas de zonm_codigo',
                    ]);
                }

                return [];
            }
            // Bierzo/Crown: zonm_jurisdiccion (sin zonm_codjur). Otros: zonm_codjur.
            // No probar el 2.º par si el 1.º listó OK (aunque sin jurisdicción AFIP usable):
            // eso disparaba UNLOAD 217 Column (zonm_codjur) not found + reintentos bridge.
            $paresCampos = [
                'zonm_codigo,zonm_jurisdiccion',
                'zonm_codigo,zonm_codjur',
            ];

            $filas = [];
            $ultimoError = null;
            $algunParListoOk = false;
            foreach ($paresCampos as $campos) {
                $parListoOk = false;
                $parColumnaFaltante = false;
                foreach ([null, ' WHERE zonm_codigo > 0 '] as $where) {
                    $payload = [
                        'acc' => 'list',
                        'sistema' => $sistema,
                        'tabla' => 'zonamult',
                        'campos' => $campos,
                    ];
                    if ($where !== null) {
                        $payload['whereArmado'] = $where;
                    }
                    $raw = (string) $api->apiCall($payload);
                    $err = ApiAnita::extraerMensajeError($raw);
                    if ($err !== null) {
                        $ultimoError = $err;
                        if (self::esErrorColumnaInexistente($err)) {
                            $parColumnaFaltante = true;
                        }
                        continue;
                    }
                    $parListoOk = true;
                    $algunParListoOk = true;
                    $filas = ApiAnita::decodificarListaFilas($raw);
                    if (self::filasTienenJurisdiccionValida($filas)) {
                        break 2;
                    }
                    $filas = [];
                }
                if ($parListoOk) {
                    break;
                }
                if (! $parColumnaFaltante) {
                    break;
                }
            }

            if ($filas === [] && $ultimoError !== null && ! $algunParListoOk) {
                // AGG: zonamult solo tiene zonm_codigo (sin jurisdicción). El mapa
                // cliente_anita.zonamult_por_jurisdiccion cubre clim_zonamult.
                if (self::zonamultLegibleSinJurisdiccion($api, $sistema)) {
                    Log::info('ClienteAnitaZonamult: zonamult sin columna de jurisdicción; se usará fallback config', [
                        'error' => $ultimoError,
                    ]);
                } else {
                    Log::warning('ClienteAnitaZonamult: no se pudo leer zonamult', ['error' => $ultimoError]);
                }
            }

            foreach ($filas as $fila) {
                $jur = self::jurisdiccionDesdeFilaZonamult($fila);
                $codigo = (int) ($fila->zonm_codigo ?? 0);
                if ($jur >= 900 && $codigo > 0) {
                    $mapa[$jur] = $codigo;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ClienteAnitaZonamult: excepción al leer zonamult', [
                'error' => $e->getMessage(),
            ]);
        }

        return $mapa;
    }

    private static function esErrorColumnaInexistente(string $error): bool
    {
        return (bool) preg_match('/Column\s*\([^)]+\)\s*not found/i', $error);
    }

    private static function zonamultLegibleSinJurisdiccion(ApiAnita $api, string $sistema): bool
    {
        try {
            $raw = (string) $api->apiCall([
                'acc' => 'list',
                'sistema' => $sistema,
                'tabla' => 'zonamult',
                'campos' => 'zonm_codigo',
            ]);
            if (ApiAnita::extraerMensajeError($raw) !== null) {
                return false;
            }

            return ApiAnita::decodificarListaFilas($raw) !== [];
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  list<object>  $filas
     */
    private static function filasTienenJurisdiccionValida(array $filas): bool
    {
        foreach ($filas as $fila) {
            if (self::jurisdiccionDesdeFilaZonamult($fila) >= 900) {
                return true;
            }
        }

        return false;
    }

    private static function jurisdiccionDesdeFilaZonamult(object $fila): int
    {
        $jur = (int) ($fila->zonm_jurisdiccion ?? 0);
        if ($jur >= 900) {
            return $jur;
        }

        return (int) ($fila->zonm_codjur ?? 0);
    }

    /**
     * @return array<int, int>
     */
    private static function mapaFallbackConfig(): array
    {
        $cfg = config('cliente_anita.zonamult_por_jurisdiccion', []);
        if (! is_array($cfg)) {
            return [];
        }

        $mapa = [];
        foreach ($cfg as $jur => $codigo) {
            $jur = (int) $jur;
            $codigo = (int) $codigo;
            if ($jur >= 900 && $codigo > 0) {
                $mapa[$jur] = $codigo;
            }
        }

        return $mapa;
    }
}
