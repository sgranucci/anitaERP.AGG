<?php

declare(strict_types=1);

namespace App\Support\Configuracion;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Estado de vigencia del padrón IIBB en las jurisdicciones donde la empresa
 * actúa como agente o tiene el padrón solo para consulta, unificando las
 * tablas donde viven los padrones.
 *
 * Si una jurisdicción de agente no cubre el período en curso, se factura con
 * la tasa de descarte. Una jurisdicción solo de consulta no factura: el padrón
 * sirve para identificar percepciones (precarga / IA).
 */
final class PadronIibbVigenciaSupport
{
    private const CACHE = 'padron_iibb:vigencia_padron';

    private const CACHE_MINUTOS = 60;

    /** Jurisdicciones con tabla propia. El resto resuelve por padron_iibb_tasa. */
    private const TABLAS_PROPIAS = [
        901 => 'padron_iibb_caba',
        902 => 'padron_iibb_arba',
    ];

    /** Única jurisdicción con descarga desatendida (DFE ARBA). */
    private const AUTOMATICAS = [902];

    /**
     * Jurisdicciones en las que la empresa percibe o retiene.
     *
     * @return list<int>
     */
    public static function jurisdiccionesAgente(): array
    {
        $juris = [];

        $juris = EmpresaJurisdiccionIibbSupport::jurisdiccionesAgente();

        if ($juris === []) {
            foreach (['agente_percepcion_iibb', 'agente_retencion_iibb'] as $clave) {
                foreach (explode(',', (string) config('anita.' . $clave, '')) as $valor) {
                    $valor = trim($valor);
                    if ($valor !== '' && ctype_digit($valor)) {
                        $juris[] = (int) $valor;
                    }
                }
            }
            $juris = array_values(array_unique($juris));
            sort($juris);
        }

        return $juris;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function estado(?string $fecha = null): array
    {
        $fecha = $fecha ?: date('Y-m-d');

        try {
            return Cache::remember(
                self::CACHE . ':' . $fecha,
                now()->addMinutes(self::CACHE_MINUTOS),
                static fn (): array => self::consultar($fecha)
            );
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Jurisdicciones sin padrón vigente para la fecha.
     *
     * @return list<array<string,mixed>>
     */
    public static function vencidas(?string $fecha = null): array
    {
        return array_values(array_filter(
            self::estado($fecha),
            static fn (array $fila): bool => $fila['vigente'] === false
        ));
    }

    public static function olvidar(): void
    {
        try {
            foreach ([date('Y-m-d'), date('Y-m-d', strtotime('+1 day'))] as $fecha) {
                Cache::forget(self::CACHE . ':' . $fecha);
            }
        } catch (Throwable $e) {
            // Se recalcula al vencer el TTL.
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function consultar(string $fecha): array
    {
        $provincias = DB::table('provincia')
            ->select('id', 'nombre', 'codigo', 'jurisdiccion')
            ->get()
            ->keyBy(static fn ($p) => (int) $p->jurisdiccion);

        $agentes = array_flip(self::jurisdiccionesAgente());
        $consulta = array_flip(EmpresaJurisdiccionIibbSupport::jurisdiccionesConsulta());
        $publican = EmpresaJurisdiccionIibbSupport::jurisdiccionesQuePublicanPadron();
        $publicanFlip = $publican === null ? null : array_flip($publican);
        $jurisdicciones = array_keys($agentes + $consulta);
        sort($jurisdicciones);

        $estado = [];

        foreach ($jurisdicciones as $jurisdiccion) {
            $jurisdiccion = (int) $jurisdiccion;
            if ($publicanFlip !== null && ! isset($publicanFlip[$jurisdiccion])) {
                continue;
            }
            $provincia = $provincias->get($jurisdiccion);
            if ($provincia === null) {
                continue;
            }

            $tabla = self::TABLAS_PROPIAS[$jurisdiccion] ?? 'padron_iibb_tasa';
            $propia = isset(self::TABLAS_PROPIAS[$jurisdiccion]);

            $base = static function () use ($tabla, $propia, $provincia) {
                $query = DB::table($tabla);

                if (! $propia) {
                    $query->where('provincia_id', $provincia->id);
                }

                return $query;
            };

            if ($propia) {
                // ARBA (~16 M) y CABA no tienen índice que arranque por desdefecha.
                // MAX() y el EXISTS de vigencia recorrían la tabla entera.
                $periodo = self::periodoTablaPropia($tabla, $jurisdiccion);
                $ultima = $periodo['desdefecha'];
                $vigente = $ultima !== null
                    && $periodo['hastafecha'] !== null
                    && $ultima <= $fecha
                    && $periodo['hastafecha'] >= $fecha;

                // El mes siguiente se carga antes de que termine el vigente: la
                // última carga no cubre hoy, pero la anterior sigue en la tabla.
                if (! $vigente && $ultima !== null && $ultima > $fecha) {
                    $vigente = self::cubreFechaPorMuestra($tabla, $fecha);
                }
            } else {
                $vigente = $base()
                    ->where('desdefecha', '<=', $fecha)
                    ->where('hastafecha', '>=', $fecha)
                    ->limit(1)
                    ->exists();

                $ultima = $base()->max('desdefecha');
            }

            // El conteo por período solo es barato en padron_iibb_tasa, que tiene
            // índice (provincia_id, desdefecha, hastafecha). En ARBA y CABA se
            // toma el dato de la última importación registrada.
            $filas = null;
            if (! $propia && $ultima !== null) {
                $filas = (int) $base()->where('desdefecha', $ultima)->count();
            } else {
                $filas = DB::table('padron_iibb_carga')
                    ->where('jurisdiccion', $jurisdiccion)
                    ->where('estado', 'ok')
                    ->orderByDesc('id')
                    ->value('filas_insertadas');
                $filas = $filas === null ? null : (int) $filas;
            }

            $estado[] = [
                'jurisdiccion' => $jurisdiccion,
                'provincia_id' => (int) $provincia->id,
                'provincia' => $provincia->nombre,
                'codigo' => $provincia->codigo,
                'tabla' => $tabla,
                'ultimo_periodo' => $ultima,
                'vigente' => $vigente,
                'automatico' => in_array($jurisdiccion, self::AUTOMATICAS, true),
                'consulta' => isset($consulta[$jurisdiccion]) && ! isset($agentes[$jurisdiccion]),
                'filas' => $filas,
            ];
        }

        return $estado;
    }

    /**
     * Busca la fecha en los CUIT de las últimas filas insertadas. Usa el índice
     * por CUIT; un EXISTS por fecha recorre millones de filas.
     */
    private static function cubreFechaPorMuestra(string $tabla, string $fecha): bool
    {
        $cuits = DB::table($tabla)->orderByDesc('id')->limit(200)->pluck('cuit')->unique()->values()->all();
        if ($cuits === []) {
            return false;
        }

        return DB::table($tabla)
            ->whereIn('cuit', $cuits)
            ->where('desdefecha', '<=', $fecha)
            ->where('hastafecha', '>=', $fecha)
            ->exists();
    }

    /**
     * Período de la última carga propia. Si la carga no guardó fechas, usa la
     * última fila insertada (la importación agrega el período nuevo al final).
     *
     * @return array{desdefecha:?string,hastafecha:?string}
     */
    private static function periodoTablaPropia(string $tabla, int $jurisdiccion): array
    {
        $carga = DB::table('padron_iibb_carga')
            ->where('jurisdiccion', $jurisdiccion)
            ->where('estado', 'ok')
            ->orderByDesc('id')
            ->first(['desdefecha', 'hastafecha']);

        if ($carga !== null && $carga->desdefecha !== null && $carga->hastafecha !== null) {
            return [
                'desdefecha' => (string) $carga->desdefecha,
                'hastafecha' => (string) $carga->hastafecha,
            ];
        }

        $fila = DB::table($tabla)->orderByDesc('id')->first(['desdefecha', 'hastafecha']);

        return [
            'desdefecha' => $fila !== null && $fila->desdefecha !== null ? (string) $fila->desdefecha : null,
            'hastafecha' => $fila !== null && $fila->hastafecha !== null ? (string) $fila->hastafecha : null,
        ];
    }
}
