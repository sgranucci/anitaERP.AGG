<?php

declare(strict_types=1);

namespace App\Support\Configuracion;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Empresa_Jurisdiccion_Iibb;
use App\Models\Configuracion\Provincia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nominación de agente IIBB por empresa jurídica × jurisdicción.
 *
 * Válido en todos los clientes (AGG, Interforming, El Bierzo, Ferli, etc.):
 * sin filas → fallback .env; al guardar, manda la BD.
 *
 * Las alícuotas y mínimos viven en provincia / provincia_tasaiibb (patrimonio
 * del fisco). Esta tabla solo dice si ESTA empresa percibe o retiene ahí.
 */
final class EmpresaJurisdiccionIibbSupport
{
    /**
     * Jurisdicciones AFIP (901…) donde la empresa es agente de percepción.
     * Sin filas en la tabla (instalación nueva) → fallback .env.
     *
     * @return list<int>
     */
    public static function jurisdiccionesPercepcion(?int $empresaId = null): array
    {
        return self::jurisdicciones('es_agente_percepcion', $empresaId, 'agente_percepcion_iibb');
    }

    /**
     * @return list<int>
     */
    public static function jurisdiccionesRetencion(?int $empresaId = null): array
    {
        return self::jurisdicciones('es_agente_retencion', $empresaId, 'agente_retencion_iibb');
    }

    /**
     * ¿Esta empresa es agente de retención en esa provincia?
     * Tabla vacía (instalación nueva) → no corta (legado Anita / .env).
     */
    public static function esAgenteRetencion(?int $empresaId, ?int $provinciaId): bool
    {
        if ($provinciaId === null || $provinciaId <= 0) {
            return false;
        }
        if (! Schema::hasTable('empresa_jurisdiccion_iibb')) {
            return true;
        }
        if (! Empresa_Jurisdiccion_Iibb::query()->exists()) {
            return true;
        }
        if ($empresaId === null || $empresaId <= 0) {
            return Empresa_Jurisdiccion_Iibb::query()
                ->where('provincia_id', $provinciaId)
                ->where('es_agente_retencion', true)
                ->exists();
        }

        return Empresa_Jurisdiccion_Iibb::query()
            ->where('empresa_id', $empresaId)
            ->where('provincia_id', $provinciaId)
            ->where('es_agente_retencion', true)
            ->exists();
    }

    /**
     * @return list<int>
     */
    public static function provinciaIdsRetencion(?int $empresaId = null): array
    {
        if (! Schema::hasTable('empresa_jurisdiccion_iibb')) {
            return [];
        }

        $query = Empresa_Jurisdiccion_Iibb::query()->where('es_agente_retencion', true);
        if ($empresaId !== null && $empresaId > 0) {
            $query->where('empresa_id', $empresaId);
        }

        return $query
            ->orderBy('provincia_id')
            ->pluck('provincia_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Unión percepción + retención (panel de padrones).
     *
     * @return list<int>
     */
    public static function jurisdiccionesAgente(?int $empresaId = null): array
    {
        $jurs = array_values(array_unique(array_merge(
            self::jurisdiccionesPercepcion($empresaId),
            self::jurisdiccionesRetencion($empresaId),
        )));
        sort($jurs);

        return $jurs;
    }

    /**
     * Jurisdicciones cuyo padrón se carga para consulta (precarga / IA)
     * sin percibir ni retener.
     *
     * @return list<int>
     */
    public static function jurisdiccionesConsulta(?int $empresaId = null): array
    {
        if (! Schema::hasTable('empresa_jurisdiccion_iibb')
            || ! Schema::hasColumn('empresa_jurisdiccion_iibb', 'consulta_padron')) {
            return [];
        }

        $query = Empresa_Jurisdiccion_Iibb::query()
            ->where('consulta_padron', true)
            ->join('provincia', 'provincia.id', '=', 'empresa_jurisdiccion_iibb.provincia_id')
            ->whereNotNull('provincia.jurisdiccion');

        if ($empresaId !== null && $empresaId > 0) {
            $query->where('empresa_jurisdiccion_iibb.empresa_id', $empresaId);
        }

        return $query
            ->distinct()
            ->orderBy('provincia.jurisdiccion')
            ->pluck('provincia.jurisdiccion')
            ->map(static fn ($j) => (int) $j)
            ->filter(static fn (int $j) => $j >= 900)
            ->values()
            ->all();
    }

    /**
     * Jurisdicciones con padrón: agente (percibe o retiene) más consulta.
     *
     * @return list<int>
     */
    public static function jurisdiccionesConPadron(?int $empresaId = null): array
    {
        $jurs = array_values(array_unique(array_merge(
            self::jurisdiccionesAgente($empresaId),
            self::jurisdiccionesConsulta($empresaId),
        )));
        sort($jurs);

        return $jurs;
    }

    /**
     * Jurisdicciones cuyo fisco publica padrón.
     * null = la columna todavía no existe y no hay que filtrar.
     *
     * @return list<int>|null
     */
    public static function jurisdiccionesQuePublicanPadron(): ?array
    {
        if (! Schema::hasTable('provincia') || ! Schema::hasColumn('provincia', 'tiene_padron')) {
            return null;
        }

        return Provincia::query()
            ->where('tiene_padron', true)
            ->whereNotNull('jurisdiccion')
            ->orderBy('jurisdiccion')
            ->pluck('jurisdiccion')
            ->map(static fn ($j) => (int) $j)
            ->filter(static fn (int $j) => $j >= 900)
            ->values()
            ->all();
    }

    /**
     * Agente o consulta, y la provincia publica padrón.
     * Carpeta de bajada y mail de vigencia.
     *
     * @return list<int>
     */
    public static function jurisdiccionesPadronEsperado(?int $empresaId = null): array
    {
        $jurs = self::jurisdiccionesConPadron($empresaId);
        $publican = self::jurisdiccionesQuePublicanPadron();
        if ($publican === null) {
            return $jurs;
        }

        $jurs = array_values(array_intersect($jurs, $publican));
        sort($jurs);

        return $jurs;
    }

    public static function publicaPadron(int $jurisdiccion): bool
    {
        $publican = self::jurisdiccionesQuePublicanPadron();
        if ($publican === null) {
            return true;
        }

        return in_array($jurisdiccion, $publican, true);
    }

    /**
     * @return list<int>
     */
    private static function jurisdicciones(string $flag, ?int $empresaId, string $envClave): array
    {
        if (! Schema::hasTable('empresa_jurisdiccion_iibb')) {
            return self::desdeEnv($envClave);
        }

        $hayFilas = Empresa_Jurisdiccion_Iibb::query()->exists();
        if (! $hayFilas) {
            return self::desdeEnv($envClave);
        }

        $query = Empresa_Jurisdiccion_Iibb::query()
            ->where($flag, true)
            ->join('provincia', 'provincia.id', '=', 'empresa_jurisdiccion_iibb.provincia_id')
            ->whereNotNull('provincia.jurisdiccion');

        if ($empresaId !== null && $empresaId > 0) {
            $query->where('empresa_jurisdiccion_iibb.empresa_id', $empresaId);
        }

        $jurs = $query
            ->distinct()
            ->orderBy('provincia.jurisdiccion')
            ->pluck('provincia.jurisdiccion')
            ->map(static fn ($j) => (int) $j)
            ->filter(static fn (int $j) => $j >= 900)
            ->values()
            ->all();

        return $jurs;
    }

    /**
     * @return list<int>
     */
    public static function desdeEnv(string $clave): array
    {
        $jurs = [];
        foreach (explode(',', (string) config('anita.'.$clave, '')) as $valor) {
            $valor = trim($valor);
            if ($valor !== '' && ctype_digit($valor)) {
                $jurs[] = (int) $valor;
            }
        }

        return array_values(array_unique($jurs));
    }

    /**
     * Sin filas en la tabla (instalación nueva / AGG) la nominación sigue el .env.
     */
    public static function matrizUsaFallbackEnv(): bool
    {
        if (! Schema::hasTable('empresa_jurisdiccion_iibb')) {
            return true;
        }

        return ! Empresa_Jurisdiccion_Iibb::query()->exists();
    }

    /**
     * Matriz para la pantalla: 24 provincias × empresas.
     * Tabla vacía: tilda lo de ANITA_AGENTE_PERCEPCION_IIBB / RETENCION (mismo .env para todas).
     *
     * @param  iterable<int, object>  $empresas
     * @return list<array<string, mixed>>
     */
    public static function matrizParaFormulario(iterable $empresas): array
    {
        $empresaIds = [];
        foreach ($empresas as $empresa) {
            $empresaIds[] = (int) $empresa->id;
        }

        $filas = [];
        $usaEnv = self::matrizUsaFallbackEnv();
        if (! $usaEnv && $empresaIds !== []) {
            foreach (Empresa_Jurisdiccion_Iibb::query()
                ->whereIn('empresa_id', $empresaIds)
                ->get() as $fila) {
                $filas[(int) $fila->empresa_id][(int) $fila->provincia_id] = $fila;
            }
        }

        $jursPercibeEnv = $usaEnv ? self::desdeEnv('agente_percepcion_iibb') : [];
        $jursRetieneEnv = $usaEnv ? self::desdeEnv('agente_retencion_iibb') : [];

        $provincias = self::provinciasParaMatriz();

        $out = [];
        foreach ($provincias as $provincia) {
            $jur = (int) $provincia->jurisdiccion;
            $celdas = [];
            foreach ($empresas as $empresa) {
                $fila = $filas[(int) $empresa->id][(int) $provincia->id] ?? null;
                $celdas[(int) $empresa->id] = [
                    'percepcion' => $fila !== null
                        ? (bool) $fila->es_agente_percepcion
                        : in_array($jur, $jursPercibeEnv, true),
                    'retencion' => $fila !== null
                        ? (bool) $fila->es_agente_retencion
                        : in_array($jur, $jursRetieneEnv, true),
                    'consulta' => $fila !== null && (bool) ($fila->consulta_padron ?? false),
                    'sircip' => $fila !== null && (bool) ($fila->sircip ?? false),
                ];
            }
            $out[] = [
                'provincia_id' => (int) $provincia->id,
                'nombre' => (string) $provincia->nombre,
                'jurisdiccion' => $jur,
                'tiene_padron' => (bool) ($provincia->tiene_padron ?? false),
                'sircip_desde' => ($provincia->sircip_desde ?? null) !== null
                    ? $provincia->sircip_desde->format('Y-m-d')
                    : '',
                'empresas' => $celdas,
            ];
        }

        return $out;
    }

    /**
     * @return \Illuminate\Support\Collection<int, Provincia>
     */
    public static function provinciasParaMatriz()
    {
        $columnas = ['id', 'nombre', 'jurisdiccion'];
        if (Schema::hasColumn('provincia', 'tiene_padron')) {
            $columnas[] = 'tiene_padron';
        }
        if (Schema::hasColumn('provincia', 'sircip_desde')) {
            $columnas[] = 'sircip_desde';
        }

        $provincias = Provincia::query()
            ->whereNotNull('jurisdiccion')
            ->where('jurisdiccion', '!=', '')
            ->orderBy('jurisdiccion')
            ->orderBy('nombre')
            ->get($columnas);

        $conAfip = $provincias->filter(
            static fn (Provincia $p) => (int) $p->jurisdiccion >= 900
        )->values();

        return $conAfip->isNotEmpty() ? $conAfip : $provincias;
    }

    /**
     * @param  array<int|string, array<int|string, array<string, mixed>>>  $payload
     *        [empresa_id][provincia_id][percepcion|retencion|consulta|sircip]
     */
    public static function guardarMatriz(array $payload): void
    {
        if (! Schema::hasTable('empresa_jurisdiccion_iibb')) {
            throw new \RuntimeException(
                'Falta la tabla empresa_jurisdiccion_iibb. Correr las migraciones del 29/08/2026.'
            );
        }

        DB::transaction(static function () use ($payload): void {
            // Primer guardado en AGG / Interforming / Ferli / etc. (tabla vacía):
            // materializar el .env para TODAS las empresas jurídicas. Si solo se
            // escribieran las del form (usuario con pocas asignadas), el resto
            // perdería el fallback y dejaría de percibir/retener.
            if (self::matrizUsaFallbackEnv()) {
                self::materializarMatrizDesdeEnv();
            }

            foreach ($payload as $empresaId => $provincias) {
                $empresaId = (int) $empresaId;
                if ($empresaId <= 0 || ! is_array($provincias)) {
                    continue;
                }
                foreach ($provincias as $provinciaId => $flags) {
                    $provinciaId = (int) $provinciaId;
                    if ($provinciaId <= 0 || ! is_array($flags)) {
                        continue;
                    }
                    // Siempre upsert (también false/false). Borrar al destildar
                    // vaciaba la tabla y el .env volvía a tildar (parecía no grabar).
                    $valores = [
                        'es_agente_percepcion' => self::flagActivo($flags['percepcion'] ?? null),
                        'es_agente_retencion' => self::flagActivo($flags['retencion'] ?? null),
                        'consulta_padron' => self::flagActivo($flags['consulta'] ?? null),
                    ];
                    // SIRCIP: solo se toca si el formulario lo mandó (columna presente).
                    if (array_key_exists('sircip', $flags) && Schema::hasColumn('empresa_jurisdiccion_iibb', 'sircip')) {
                        $valores['sircip'] = self::flagActivo($flags['sircip']);
                    }
                    Empresa_Jurisdiccion_Iibb::query()->updateOrCreate(
                        ['empresa_id' => $empresaId, 'provincia_id' => $provinciaId],
                        $valores
                    );
                }
            }
        });
    }

    /**
     * Tilde por provincia: el fisco publica padrón. Arma la carpeta de bajada
     * y decide si el mail de vigencia la incluye.
     *
     * @param  array<int|string, mixed>  $flags  [provincia_id => 0|1]
     */
    public static function guardarTienePadron(array $flags): void
    {
        if (! Schema::hasColumn('provincia', 'tiene_padron')) {
            return;
        }

        $validos = [];
        foreach (self::provinciasParaMatriz() as $provincia) {
            $validos[(int) $provincia->id] = true;
        }

        foreach ($flags as $provinciaId => $valor) {
            $provinciaId = (int) $provinciaId;
            if ($provinciaId <= 0 || ! isset($validos[$provinciaId])) {
                continue;
            }
            $modelo = Provincia::query()->find($provinciaId);
            if ($modelo === null) {
                continue;
            }
            $nuevo = self::flagActivo($valor);
            if ((bool) $modelo->tiene_padron === $nuevo) {
                continue;
            }
            $modelo->tiene_padron = $nuevo;
            $modelo->save();
        }
    }

    /**
     * Fecha "SIRCIP desde" por provincia. Vacía = la provincia no usa SIRCIP.
     *
     * @param  array<int|string, mixed>  $fechas  [provincia_id => 'Y-m-d' | '']
     */
    public static function guardarSircipDesde(array $fechas): void
    {
        if (! Schema::hasColumn('provincia', 'sircip_desde')) {
            return;
        }

        $validos = [];
        foreach (self::provinciasParaMatriz() as $provincia) {
            $validos[(int) $provincia->id] = true;
        }

        foreach ($fechas as $provinciaId => $valor) {
            $provinciaId = (int) $provinciaId;
            if ($provinciaId <= 0 || ! isset($validos[$provinciaId])) {
                continue;
            }
            $modelo = Provincia::query()->find($provinciaId);
            if ($modelo === null) {
                continue;
            }

            $texto = trim((string) $valor);
            $nueva = $texto === '' ? null : $texto;
            $actual = $modelo->sircip_desde?->format('Y-m-d');
            if ($actual === $nueva) {
                continue;
            }
            $modelo->sircip_desde = $nueva;
            $modelo->save();
        }
    }

    /**
     * Copia ANITA_AGENTE_PERCEPCION_IIBB / RETENCION a la grilla para cada empresa.
     * Solo cuando la tabla está vacía (instalación sin nominación en BD).
     */
    private static function materializarMatrizDesdeEnv(): void
    {
        if (! self::matrizUsaFallbackEnv()) {
            return;
        }

        $jursPercibe = self::desdeEnv('agente_percepcion_iibb');
        $jursRetiene = self::desdeEnv('agente_retencion_iibb');
        $provincias = self::provinciasParaMatriz();
        $empresaIds = Empresa::query()
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->values()
            ->all();

        foreach ($empresaIds as $empresaId) {
            foreach ($provincias as $provincia) {
                $jur = (int) $provincia->jurisdiccion;
                Empresa_Jurisdiccion_Iibb::query()->updateOrCreate(
                    [
                        'empresa_id' => $empresaId,
                        'provincia_id' => (int) $provincia->id,
                    ],
                    [
                        'es_agente_percepcion' => in_array($jur, $jursPercibe, true),
                        'es_agente_retencion' => in_array($jur, $jursRetiene, true),
                    ]
                );
            }
        }
    }

    /**
     * Checkbox + hidden "0": el valor puede ser "0", "1", bool o array (último gana).
     */
    private static function flagActivo(mixed $valor): bool
    {
        if (is_array($valor)) {
            $valor = end($valor);
        }
        if (is_bool($valor)) {
            return $valor;
        }

        return in_array(strtolower(trim((string) $valor)), ['1', 'true', 's', 'si', 'sí', 'yes', 'on'], true);
    }
}
