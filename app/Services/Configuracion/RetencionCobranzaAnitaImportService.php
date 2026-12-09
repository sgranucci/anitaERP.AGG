<?php

declare(strict_types=1);

namespace App\Services\Configuracion;

use App\ApiAnita;
use App\Models\Caja\Cuentacaja;
use App\Models\Configuracion\Provincia;
use App\Models\Configuracion\Retencion_Cobranza;
use App\Models\Configuracion\Retencion_Cobranza_Cuentacontable;
use App\Models\Contable\Cuentacontable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Importa retenciones de cobranza (clientes) desde Anita che_ban.tctes.
 *
 * Criterio: tctes_tipo_imp = R, excluye proveedores / percepciones / impuestos ajenos.
 * Cuenta contable: vía cuentacaja (tctes_imputacion → cuentacaja.codigo → cuentacontable_id).
 */
final class RetencionCobranzaAnitaImportService
{
    /** Claves Anita de retenciones a proveedores (no van a cobranza). */
    private const EXCLUIR_CLAVES = [
        'RGP', 'RIP', 'RSP', 'RTP', 'RIC', 'RBA',
        'PTF', 'PCO',
        'IDC', 'SIR', 'IMP', 'SIC', 'SIP', 'IAR',
    ];

    /**
     * @return array{
     *   en_anita: int,
     *   candidatos: int,
     *   crear: int,
     *   actualizar: int,
     *   omitidos: int,
     *   errores: list<string>,
     *   filas: list<array<string, mixed>>
     * }
     */
    public function analizar(): array
    {
        return $this->procesar(dryRun: true);
    }

    /**
     * @return array{
     *   en_anita: int,
     *   candidatos: int,
     *   crear: int,
     *   actualizar: int,
     *   omitidos: int,
     *   errores: list<string>,
     *   filas: list<array<string, mixed>>
     * }
     */
    public function ejecutar(): array
    {
        return $this->procesar(dryRun: false);
    }

    /**
     * @return array{
     *   en_anita: int,
     *   candidatos: int,
     *   crear: int,
     *   actualizar: int,
     *   omitidos: int,
     *   errores: list<string>,
     *   filas: list<array<string, mixed>>
     * }
     */
    private function procesar(bool $dryRun): array
    {
        $resultado = [
            'en_anita' => 0,
            'candidatos' => 0,
            'crear' => 0,
            'actualizar' => 0,
            'omitidos' => 0,
            'errores' => [],
            'filas' => [],
        ];

        $filasAnita = $this->leerTctes();
        if ($filasAnita === null) {
            $resultado['errores'][] = 'No se pudo leer tctes desde Anita (che_ban).';

            return $resultado;
        }

        $resultado['en_anita'] = count($filasAnita);

        foreach ($filasAnita as $fila) {
            $clave = strtoupper(trim((string) ($fila->tctes_clave ?? '')));
            $desc = trim((string) ($fila->tctes_desc ?? ''));
            $tipoImp = strtoupper(trim((string) ($fila->tctes_tipo_imp ?? '')));
            $imputacion = trim((string) ($fila->tctes_imputacion ?? ''));

            if ($tipoImp !== 'R' || $clave === '' || $desc === '') {
                continue;
            }
            if (in_array($clave, self::EXCLUIR_CLAVES, true)) {
                continue;
            }
            $descUp = mb_strtoupper($desc, 'UTF-8');
            if (str_contains($descUp, 'PROVEED') || str_starts_with($descUp, 'PERCEP')) {
                continue;
            }

            $resultado['candidatos']++;

            $mapeo = $this->mapearTipoYProvincia($clave, $descUp);
            if ($mapeo === null) {
                $resultado['omitidos']++;
                $resultado['filas'][] = [
                    'accion' => 'omitir',
                    'clave' => $clave,
                    'nombre' => $desc,
                    'motivo' => 'No se pudo inferir tiporetencion',
                ];
                continue;
            }

            if ($mapeo['tiporetencion'] === Retencion_Cobranza::$enumTipoRetencion['B']
                && (int) ($mapeo['provincia_id'] ?? 0) <= 0
            ) {
                $resultado['omitidos']++;
                $resultado['filas'][] = [
                    'accion' => 'omitir',
                    'clave' => $clave,
                    'nombre' => $desc,
                    'motivo' => 'IIBB sin provincia reconocida',
                ];
                continue;
            }

            $cuentas = $this->resolverCuentasContables($imputacion);
            if ($cuentas === []) {
                $resultado['omitidos']++;
                $resultado['errores'][] = "{$clave}: sin cuentacaja/cuentacontable para imputación {$imputacion}";
                $resultado['filas'][] = [
                    'accion' => 'omitir',
                    'clave' => $clave,
                    'nombre' => $desc,
                    'motivo' => "Sin cuenta contable (imp={$imputacion})",
                ];
                continue;
            }

            $existente = Retencion_Cobranza::query()
                ->where('nombre', $desc)
                ->first();

            $detalle = [
                'clave' => $clave,
                'nombre' => $desc,
                'tiporetencion' => $mapeo['tiporetencion'],
                'provincia_id' => $mapeo['provincia_id'],
                'provincia' => $mapeo['provincia_nombre'],
                'cuentas' => $cuentas,
                'cuentacontable' => implode('; ', array_map(
                    static fn (array $cuenta): string => $cuenta['codigo'].' '.$cuenta['nombre'].' (emp '.$cuenta['empresa_id'].')',
                    $cuentas
                )),
            ];

            if ($existente === null) {
                $resultado['crear']++;
                $detalle['accion'] = $dryRun ? 'crear (sim)' : 'crear';
                if (! $dryRun) {
                    $this->crearRetencion($detalle);
                }
            } else {
                $huboCambio = $this->sincronizarExistente($existente, $detalle, $dryRun);
                if ($huboCambio) {
                    $resultado['actualizar']++;
                    $detalle['accion'] = $dryRun ? 'actualizar (sim)' : 'actualizar';
                    $detalle['retencion_id'] = $existente->id;
                } else {
                    $resultado['omitidos']++;
                    $detalle['accion'] = 'sin cambio';
                    $detalle['retencion_id'] = $existente->id;
                }
            }

            $resultado['filas'][] = $detalle;
        }

        return $resultado;
    }

    /**
     * @return list<object>|null
     */
    private function leerTctes(): ?array
    {
        try {
            $api = new ApiAnita();
            $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
                'acc' => 'list',
                'sistema' => 'che_ban',
                'tabla' => 'tctes',
                'campos' => 'tctes_clave,tctes_desc,tctes_imputacion,tctes_tipo_imp,tctes_numero',
            ]));

            if ($parsed['error_lectura'] !== null) {
                Log::warning('retencion_cobranza.import_anita.tctes', [
                    'error' => $parsed['error_lectura'],
                ]);

                return null;
            }

            return $parsed['filas'];
        } catch (\Throwable $e) {
            Log::warning('retencion_cobranza.import_anita.exception', [
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array{tiporetencion: string, provincia_id: int|null, provincia_nombre: string}|null
     */
    private function mapearTipoYProvincia(string $clave, string $descUp): ?array
    {
        $tipo = null;
        if ($clave === 'REI' || str_contains($descUp, ' IVA') || str_ends_with($descUp, 'IVA') || str_contains($descUp, 'DE IVA')) {
            $tipo = Retencion_Cobranza::$enumTipoRetencion['I'];
        } elseif ($clave === 'RGC' || str_contains($descUp, 'GANAN')) {
            $tipo = Retencion_Cobranza::$enumTipoRetencion['G'];
        } elseif ($clave === 'RSC' || str_contains($descUp, 'SUSS') || str_contains($descUp, 'SEGURIDAD')) {
            $tipo = Retencion_Cobranza::$enumTipoRetencion['S'];
        }

        $provincia = $this->resolverProvincia($clave, $descUp);
        if ($tipo === null && $provincia !== null) {
            $tipo = Retencion_Cobranza::$enumTipoRetencion['B'];
        } elseif ($tipo === null && $this->textoEsIngresosBrutos($descUp)) {
            $tipo = Retencion_Cobranza::$enumTipoRetencion['B'];
        }

        if ($tipo === null) {
            return null;
        }

        $provinciaId = null;
        $provinciaNombre = '';
        if ($tipo === Retencion_Cobranza::$enumTipoRetencion['B'] && $provincia !== null) {
            $provinciaId = (int) $provincia->id;
            $provinciaNombre = (string) $provincia->nombre;
        }

        return [
            'tiporetencion' => $tipo,
            'provincia_id' => $provinciaId,
            'provincia_nombre' => $provinciaNombre,
        ];
    }

    private function textoEsIngresosBrutos(string $descUp): bool
    {
        $texto = $this->normalizar($descUp);

        return str_contains($texto, 'IIBB')
            || str_contains($texto, 'INGRESOS BRUTOS')
            || str_contains($texto, 'ING BRUTOS')
            || str_contains($texto, 'I.B.')
            || str_contains($texto, 'I.B ')
            || preg_match('/(^|[^A-Z])IB([^A-Z]|$)/', $texto) === 1;
    }

    /**
     * La jurisdicción AFIP vive en provincia.jurisdiccion (901, 902…).
     * provincia.codigo es el orden interno (1, 2, 4) y no sirve para tctes.
     */
    private function resolverProvincia(string $clave, string $descUp): ?Provincia
    {
        $porClave = match ($clave) {
            'RIB' => '901',
            'RBB' => '902',
            'RCO' => '904',
            'RTF' => '923',
            default => null,
        };
        if ($porClave !== null) {
            $prov = $this->provinciaPorJurisdiccion($porClave);
            if ($prov !== null) {
                return $prov;
            }
        }

        $texto = $this->normalizar($clave.' '.$descUp);
        $mejor = null;
        $mejorLargo = 0;

        foreach ($this->aliasJurisdiccion() as $alias => $jurisdiccion) {
            if (! $this->textoContiene($texto, $alias) || mb_strlen($alias) <= $mejorLargo) {
                continue;
            }
            $prov = $this->provinciaPorJurisdiccion($jurisdiccion);
            if ($prov === null) {
                continue;
            }
            $mejor = $prov;
            $mejorLargo = mb_strlen($alias);
        }

        $provincias = Provincia::query()->get(['id', 'nombre', 'jurisdiccion', 'codigo']);
        foreach ($provincias as $provincia) {
            $nombre = $this->normalizar((string) $provincia->nombre);
            if ($nombre === '' || ! $this->textoContiene($texto, $nombre) || mb_strlen($nombre) <= $mejorLargo) {
                continue;
            }
            $mejor = $provincia;
            $mejorLargo = mb_strlen($nombre);
        }

        if ($mejor === null && preg_match('/(?:IIBB|INGRESOS BRUTOS|(?:^|[^A-Z])IB\.?)\s+(.+)$/', $texto, $coincidencia) === 1) {
            $resto = trim((string) $coincidencia[1]);
            if (mb_strlen($resto) >= 7) {
                foreach ($provincias as $provincia) {
                    $nombre = $this->normalizar((string) $provincia->nombre);
                    if ($nombre !== '' && (str_starts_with($nombre, $resto) || str_starts_with($resto, $nombre))) {
                        $mejor = $provincia;
                        break;
                    }
                }
            }
        }

        return $mejor;
    }

    /**
     * @return array<string, string> texto normalizado => jurisdicción AFIP
     */
    private function aliasJurisdiccion(): array
    {
        return [
            'CIUDAD AUTONOMA DE BUENOS AIRES' => '901',
            'CIUDAD AUTONOMA' => '901',
            'CAPITAL FEDERAL' => '901',
            'CAP FED' => '901',
            'CABA' => '901',
            'BUENOS AIRES' => '902',
            'BS AS' => '902',
            'BS.AS' => '902',
            'CATAMARCA' => '903',
            'CORDOBA' => '904',
            'CORRIENTES' => '905',
            'CHACO' => '906',
            'CHUBUT' => '907',
            'ENTRE RIOS' => '908',
            'FORMOSA' => '909',
            'JUJUY' => '910',
            'LA PAMPA' => '911',
            'LA RIOJA' => '912',
            'MENDOZA' => '913',
            'MISIONES' => '914',
            'NEUQUEN' => '915',
            'RIO NEGRO' => '916',
            'SALTA' => '917',
            'SAN JUAN' => '918',
            'SAN LUIS' => '919',
            'SANTA CRUZ' => '920',
            'SANTA FE' => '921',
            'STA FE' => '921',
            'SANTIAGO DEL ESTERO' => '922',
            'TIERRA DEL FUEGO' => '923',
            'TDF' => '923',
            'TUCUMAN' => '924',
        ];
    }

    private function provinciaPorJurisdiccion(string $jurisdiccion): ?Provincia
    {
        return Provincia::query()
            ->where('jurisdiccion', $jurisdiccion)
            ->orWhere('codigo', $jurisdiccion)
            ->orderByRaw('CASE WHEN jurisdiccion = ? THEN 0 ELSE 1 END', [$jurisdiccion])
            ->first();
    }

    private function normalizar(string $texto): string
    {
        $texto = mb_strtoupper(trim($texto), 'UTF-8');

        return strtr($texto, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
        ]);
    }

    private function textoContiene(string $texto, string $needle): bool
    {
        $needle = $this->normalizar($needle);
        if ($needle === '' || mb_strlen($needle) < 4) {
            return false;
        }
        if (mb_strlen($needle) >= 8) {
            return str_contains($texto, $needle);
        }

        return preg_match('/(^|[^A-Z])'.preg_quote($needle, '/').'([^A-Z]|$)/', $texto) === 1;
    }

    /**
     * @return list<array{id: int, codigo: string, nombre: string, empresa_id: int}>
     */
    private function resolverCuentasContables(string $imputacion): array
    {
        $codigo = ltrim($imputacion, '0');
        if ($codigo === '') {
            return [];
        }

        $variantes = array_values(array_unique(array_filter([
            $codigo,
            $imputacion,
            ltrim($imputacion, '0'),
            (string) (int) $codigo,
        ], static fn ($v) => $v !== '' && $v !== null)));

        $porEmpresa = [];
        foreach (Cuentacaja::query()->whereIn('codigo', $variantes)->get() as $caja) {
            if (! $caja->cuentacontable_id) {
                continue;
            }
            $cc = Cuentacontable::query()->find($caja->cuentacontable_id);
            if ($cc === null) {
                continue;
            }
            $empresaId = (int) ($cc->empresa_id ?: $caja->empresa_id ?: 0);
            if ($empresaId <= 0 || isset($porEmpresa[$empresaId])) {
                continue;
            }
            $porEmpresa[$empresaId] = [
                'id' => (int) $cc->id,
                'codigo' => (string) $cc->codigo,
                'nombre' => (string) $cc->nombre,
                'empresa_id' => $empresaId,
            ];
        }

        foreach (array_values($porEmpresa) as $cuenta) {
            $hermanas = Cuentacontable::query()->where('codigo', $cuenta['codigo'])->get();
            foreach ($hermanas as $cc) {
                $empresaId = (int) ($cc->empresa_id ?: 0);
                if ($empresaId <= 0 || isset($porEmpresa[$empresaId])) {
                    continue;
                }
                $porEmpresa[$empresaId] = [
                    'id' => (int) $cc->id,
                    'codigo' => (string) $cc->codigo,
                    'nombre' => (string) $cc->nombre,
                    'empresa_id' => $empresaId,
                ];
            }
        }

        return array_values($porEmpresa);
    }

    /**
     * @param  array<string, mixed>  $detalle
     */
    private function crearRetencion(array $detalle): void
    {
        DB::transaction(function () use ($detalle) {
            $retencion = Retencion_Cobranza::query()->create([
                'nombre' => $detalle['nombre'],
                'tiporetencion' => $detalle['tiporetencion'],
                'provincia_id' => $detalle['provincia_id'],
            ]);

            foreach ($detalle['cuentas'] as $cuenta) {
                Retencion_Cobranza_Cuentacontable::query()->create([
                    'retencion_cobranza_id' => $retencion->id,
                    'empresa_id' => $cuenta['empresa_id'],
                    'cuentacontable_id' => $cuenta['id'],
                    'creousuario_id' => auth()->id() ?: 1,
                ]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $detalle
     */
    private function sincronizarExistente(Retencion_Cobranza $existente, array $detalle, bool $dryRun): bool
    {
        $cambios = false;

        if ((string) $existente->tiporetencion !== (string) $detalle['tiporetencion']
            || (int) ($existente->provincia_id ?? 0) !== (int) ($detalle['provincia_id'] ?? 0)
        ) {
            $cambios = true;
            if (! $dryRun) {
                $existente->update([
                    'tiporetencion' => $detalle['tiporetencion'],
                    'provincia_id' => $detalle['provincia_id'],
                ]);
            }
        }

        foreach ($detalle['cuentas'] as $cuenta) {
            $link = Retencion_Cobranza_Cuentacontable::query()
                ->where('retencion_cobranza_id', $existente->id)
                ->where('empresa_id', $cuenta['empresa_id'])
                ->first();

            if ($link === null) {
                $cambios = true;
                if (! $dryRun) {
                    Retencion_Cobranza_Cuentacontable::query()->create([
                        'retencion_cobranza_id' => $existente->id,
                        'empresa_id' => $cuenta['empresa_id'],
                        'cuentacontable_id' => $cuenta['id'],
                        'creousuario_id' => auth()->id() ?: 1,
                    ]);
                }
            } elseif ((int) $link->cuentacontable_id !== (int) $cuenta['id']) {
                $cambios = true;
                if (! $dryRun) {
                    $link->update(['cuentacontable_id' => $cuenta['id']]);
                }
            }
        }

        return $cambios;
    }
}
