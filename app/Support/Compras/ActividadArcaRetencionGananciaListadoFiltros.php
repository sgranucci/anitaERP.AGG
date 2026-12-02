<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Actividad_Arca_Retencion_Ganancia;
use App\Support\Listado\CoincidenciaFlexibleTexto;
use App\Support\Listado\FiltrosListadoRequest;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeFormulaSupport;
use App\Support\Listado\ListadoQbeSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros del workbench del mapeo actividad ARCA → retención de ganancias.
 *
 * Externos (AND, una vista no los pisa): tipo de persona, retiene, acción y activo.
 * Default: solo mapeos activos.
 */
class ActividadArcaRetencionGananciaListadoFiltros
{
    public const MODO_TODOS = 'todos';

    public const MODO_CAMPO = 'campo';

    public const MODO_QBE = 'qbe';

    /** Valor de `activo` en el array de filtros: '1' activos, '0' inactivos, '' todos. */
    public const ACTIVO_DEFAULT = '1';

    private const T = 'actividad_arca_retencion_ganancia';

    /** @var list<string> */
    private const COLUMNAS_COINCIDENCIA_FLEXIBLE = [
        'actividad_arca_retencion_ganancia.nombre',
        'actividad_arca_retencion_ganancia.observacion',
        'retencionganancia.nombre',
    ];

    /** @var array<string, string> */
    public const OPERADORES_TEXTO = [
        'contiene' => 'Contiene',
        'no_contiene' => 'No contiene',
        'empieza' => 'Empieza con',
        'termina' => 'Termina con',
        'igual' => 'Es igual a',
        'distinto' => 'Distinto de',
        'mayor' => 'Mayor (A–Z)',
        'mayor_igual' => 'Mayor o igual (A–Z)',
        'menor' => 'Menor (A–Z)',
        'menor_igual' => 'Menor o igual (A–Z)',
        'entre' => 'Entre (A–Z)',
        'vacio' => 'Está vacío',
    ];

    /** @var array<string, string> */
    public const OPERADORES_ENTERO = [
        'igual' => 'Es igual a',
        'mayor' => 'Mayor que',
        'mayor_igual' => 'Mayor o igual',
        'menor' => 'Menor que',
        'menor_igual' => 'Menor o igual',
        'entre' => 'Entre',
        'vacio' => 'Está vacío',
    ];

    /** @var array<string, string> */
    public const OPERADORES_FECHA = ListadoQbeSupport::OPERADORES_FECHA;

    /** @var array<string, string> */
    public const OPERADORES_DECIMAL = ListadoQbeSupport::OPERADORES_DECIMAL;

    /** @var array<string, string> */
    public const OPERADORES_BOOLEANO = [
        'igual' => 'Es',
        'vacio' => 'Sin dato',
    ];

    private const CAMPO_DEFAULT = 'nombre';

    /**
     * @return array<string, array{column: string, type: string, label: string}>
     */
    public static function campos(): array
    {
        $out = [];
        foreach (ActividadArcaRetencionGananciaListadoColumnas::camposFiltrables() as $key => $meta) {
            $out[$key] = [
                'column' => $meta['column'],
                'type' => $meta['type'],
                'label' => $meta['label'],
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array{column: string, type: string, label: string}>
     */
    public static function camposQbeDisponibles(): array
    {
        return self::campos();
    }

    /**
     * @return array<string, array{label: string, type: string, column: string}>
     */
    public static function camposOrdenables(): array
    {
        return ActividadArcaRetencionGananciaListadoColumnas::camposOrdenables();
    }

    public static function resolverDesdeRequest(Request $request, ?string $busquedaRuta = null): array
    {
        $externos = self::resolverExterno($request);

        if (FiltrosListadoRequest::solicitudLimpiaFiltros($request)) {
            return array_merge(self::filtrosVacios(), $externos, [
                '_limpiar' => true,
            ]);
        }

        $valor = FiltrosListadoRequest::valorBusqueda($request, $busquedaRuta);
        $busquedaRapida = $request->boolean('filtro_busqueda_rapida');

        $modo = (string) $request->input('filtro_modo', self::MODO_TODOS);
        if (! in_array($modo, [self::MODO_TODOS, self::MODO_CAMPO, self::MODO_QBE], true)) {
            $modo = self::MODO_TODOS;
        }

        $campo = (string) $request->input('filtro_campo', self::CAMPO_DEFAULT);
        if (! isset(self::campos()[$campo])) {
            $campo = self::CAMPO_DEFAULT;
        }

        $operador = (string) $request->input('filtro_operador', 'contiene');
        $qbe = ListadoQbeSupport::resolverDesdeRequest(
            $request,
            self::campos(),
            static fn (string $op, string $campoQbe): string => self::normalizarOperador($op, $campoQbe)
        );
        $sort = ListadoOrdenamientoSupport::resolverDesdeRequest($request, self::camposOrdenables());
        $agrupar = ListadoAgrupacionSupport::resolverDesdeRequest($request, self::camposOrdenables());

        if ($busquedaRapida) {
            $modo = self::MODO_TODOS;
            $operador = 'contiene';
            $qbe = ListadoQbeSupport::vacio();
        } elseif (ListadoQbeSupport::tieneCriterios($qbe)) {
            $modo = self::MODO_QBE;
        }

        if ($modo !== self::MODO_QBE) {
            $operador = self::normalizarOperador($operador, $modo === self::MODO_CAMPO ? $campo : self::CAMPO_DEFAULT);
        }

        return array_merge($externos, [
            'modo' => $modo,
            'campo' => $campo,
            'operador' => $operador,
            'valor' => $valor,
            'valor_hasta' => trim((string) $request->input('filtro_valor_hasta', '')),
            'busqueda' => $valor,
            'busqueda_rapida' => $busquedaRapida,
            'qbe' => $qbe,
            'sort' => $sort,
            'agrupar' => $agrupar,
        ]);
    }

    /**
     * @return array{tipo_persona: string, retiene: string, accion: string, activo: string}
     */
    private static function resolverExterno(Request $request): array
    {
        $tipo = strtoupper(trim((string) $request->input('filtro_tipo_persona', '')));
        if (! isset(ActividadArcaRetencionGananciaListadoColumnas::TIPOS_PERSONA[$tipo])) {
            $tipo = '';
        }

        $retiene = strtoupper(trim((string) $request->input('filtro_retiene', '')));
        if (! isset(ActividadArcaRetencionGananciaListadoColumnas::RETIENE[$retiene])) {
            $retiene = '';
        }

        $accion = trim((string) $request->input('filtro_accion', ''));
        if (! isset(Actividad_Arca_Retencion_Ganancia::$enumAccion[$accion])) {
            $accion = '';
        }

        $activoInput = trim((string) $request->input('filtro_activo', ''));
        if ($activoInput === 'TODOS') {
            $activo = '';
        } elseif ($activoInput === '0') {
            $activo = '0';
        } else {
            $activo = self::ACTIVO_DEFAULT;
        }

        return [
            'tipo_persona' => $tipo,
            'retiene' => $retiene,
            'accion' => $accion,
            'activo' => $activo,
        ];
    }

    public static function tieneCriteriosTexto(array $filtros): bool
    {
        if (ListadoQbeSupport::tieneCriterios((array) ($filtros['qbe'] ?? []))) {
            return true;
        }
        if (($filtros['operador'] ?? '') === 'vacio') {
            return true;
        }
        if (trim((string) ($filtros['valor'] ?? '')) !== '') {
            return true;
        }
        if (trim((string) ($filtros['valor_hasta'] ?? '')) !== '') {
            return true;
        }
        if (($filtros['modo'] ?? self::MODO_TODOS) === self::MODO_CAMPO) {
            return true;
        }

        return ($filtros['operador'] ?? 'contiene') !== 'contiene';
    }

    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        return self::tieneCriteriosTexto($filtros)
            || ($filtros['tipo_persona'] ?? '') !== ''
            || ($filtros['retiene'] ?? '') !== ''
            || ($filtros['accion'] ?? '') !== ''
            || ($filtros['activo'] ?? self::ACTIVO_DEFAULT) !== self::ACTIVO_DEFAULT;
    }

    /** @return array<string, mixed> */
    public static function filtrosVacios(): array
    {
        return [
            'modo' => self::MODO_TODOS,
            'campo' => self::CAMPO_DEFAULT,
            'operador' => 'contiene',
            'valor' => '',
            'valor_hasta' => '',
            'busqueda' => '',
            'tipo_persona' => '',
            'retiene' => '',
            'accion' => '',
            'activo' => self::ACTIVO_DEFAULT,
            'qbe' => ListadoQbeSupport::vacio(),
            'sort' => [],
            'agrupar' => [],
        ];
    }

    /** @return array<string, mixed> */
    public static function paraQueryString(array $filtros): array
    {
        $params = [];
        $modo = $filtros['modo'] ?? self::MODO_TODOS;

        if ($modo === self::MODO_QBE) {
            $params['filtro_modo'] = self::MODO_QBE;
            $params = array_merge($params, ListadoQbeSupport::paraQueryString(
                ListadoQbeSupport::normalizar(
                    $filtros['qbe'] ?? [],
                    self::campos(),
                    static fn (string $op, string $campo): string => self::normalizarOperador($op, $campo)
                )
            ));
        } else {
            if ($modo !== self::MODO_TODOS) {
                $params['filtro_modo'] = $modo;
            }
            if ($modo === self::MODO_CAMPO) {
                $params['filtro_campo'] = $filtros['campo'] ?? self::CAMPO_DEFAULT;
                $params['filtro_operador'] = $filtros['operador'] ?? 'contiene';
            } elseif (($filtros['operador'] ?? 'contiene') !== 'contiene') {
                $params['filtro_operador'] = $filtros['operador'];
            }
            if (! empty($filtros['valor'])) {
                $params['filtro_valor'] = $filtros['valor'];
            }
            if (! empty($filtros['valor_hasta'])) {
                $params['filtro_valor_hasta'] = $filtros['valor_hasta'];
            }
        }

        if (($filtros['tipo_persona'] ?? '') !== '') {
            $params['filtro_tipo_persona'] = $filtros['tipo_persona'];
        }
        if (($filtros['retiene'] ?? '') !== '') {
            $params['filtro_retiene'] = $filtros['retiene'];
        }
        if (($filtros['accion'] ?? '') !== '') {
            $params['filtro_accion'] = $filtros['accion'];
        }
        $activo = $filtros['activo'] ?? self::ACTIVO_DEFAULT;
        if ($activo === '') {
            $params['filtro_activo'] = 'TODOS';
        } elseif ($activo !== self::ACTIVO_DEFAULT) {
            $params['filtro_activo'] = $activo;
        }

        return array_merge(
            $params,
            ListadoOrdenamientoSupport::paraQueryString(
                ListadoOrdenamientoSupport::normalizar($filtros['sort'] ?? [], self::camposOrdenables())
            ),
            ListadoAgrupacionSupport::paraQueryString(
                ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], self::camposOrdenables())
            )
        );
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $desdeVista
     * @return array<string, mixed>
     */
    public static function fusionarDesdeVista(array $base, array $desdeVista): array
    {
        $externos = [
            'tipo_persona' => $base['tipo_persona'] ?? '',
            'retiene' => $base['retiene'] ?? '',
            'accion' => $base['accion'] ?? '',
            'activo' => $base['activo'] ?? self::ACTIVO_DEFAULT,
        ];

        $campos = self::camposOrdenables();
        $ordenVista = ListadoOrdenamientoSupport::normalizar(
            ($desdeVista['orden'] ?? []) !== [] ? $desdeVista['orden'] : ($desdeVista['sort'] ?? []),
            $campos
        );
        $ordenBase = ListadoOrdenamientoSupport::normalizar($base['sort'] ?? [], $campos);
        $agruparVista = ListadoAgrupacionSupport::normalizar($desdeVista['agrupar'] ?? $desdeVista['group'] ?? [], $campos);
        $agruparBase = ListadoAgrupacionSupport::normalizar($base['agrupar'] ?? [], $campos);

        if (! empty($base['_limpiar'])) {
            unset($base['_limpiar'], $base['_qbe_explicito']);

            return array_merge($base, $externos, [
                'modo' => self::MODO_TODOS,
                'valor' => '',
                'valor_hasta' => '',
                'busqueda' => '',
                'qbe' => ListadoQbeSupport::vacio(),
                'sort' => $ordenBase !== [] ? $ordenBase : $ordenVista,
                'agrupar' => $agruparBase !== [] ? $agruparBase : $agruparVista,
            ]);
        }

        $qbeExplicito = ! empty($base['_qbe_explicito']);
        unset($base['_qbe_explicito']);

        if ($qbeExplicito || self::tieneCriteriosTexto($base) || $ordenBase !== [] || $agruparBase !== []) {
            if ($ordenBase === [] && $ordenVista !== []) {
                $base['sort'] = $ordenVista;
            }
            if ($agruparBase === [] && $agruparVista !== []) {
                $base['agrupar'] = $agruparVista;
            }

            return array_merge($base, $externos);
        }

        $qbe = ListadoQbeSupport::normalizar(
            $desdeVista['qbe'] ?? [],
            self::campos(),
            static fn (string $op, string $campo): string => self::normalizarOperador($op, $campo)
        );
        $modo = (string) ($desdeVista['modo'] ?? self::MODO_TODOS);
        if (ListadoQbeSupport::tieneCriterios($qbe)) {
            $modo = self::MODO_QBE;
        }

        return array_merge($base, $externos, [
            'modo' => $modo,
            'campo' => (string) ($desdeVista['campo'] ?? $base['campo'] ?? self::CAMPO_DEFAULT),
            'operador' => (string) ($desdeVista['operador'] ?? $base['operador'] ?? 'contiene'),
            'valor' => (string) ($desdeVista['valor'] ?? ''),
            'valor_hasta' => (string) ($desdeVista['valor_hasta'] ?? ''),
            'busqueda' => (string) ($desdeVista['valor'] ?? $desdeVista['busqueda'] ?? ''),
            'qbe' => $qbe,
            'sort' => $ordenBase !== [] ? $ordenBase : $ordenVista,
            'agrupar' => $agruparBase !== [] ? $agruparBase : $agruparVista,
        ]);
    }

    public static function aplicarOrden(Builder $query, array $filtros): void
    {
        $campos = self::camposOrdenables();
        $agrupar = ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
        $sort = ListadoOrdenamientoSupport::normalizar($filtros['sort'] ?? [], $campos);
        if ($agrupar !== []) {
            ListadoAgrupacionSupport::aplicarOrdenPrefijo($query, $agrupar, $campos);
        }
        ListadoOrdenamientoSupport::aplicar($query, $sort, $campos, [
            'campo' => 'actividad_id',
            'dir' => ListadoOrdenamientoSupport::DIR_ASC,
        ]);
        if ($sort === []) {
            $query->orderBy(self::T.'.tipo_persona', ListadoOrdenamientoSupport::DIR_ASC);
            $query->orderBy(self::T.'.id', ListadoOrdenamientoSupport::DIR_ASC);
        }
    }

    public static function aplicar(Builder $query, array $filtros): void
    {
        if (($filtros['tipo_persona'] ?? '') !== '') {
            $query->where(self::T.'.tipo_persona', $filtros['tipo_persona']);
        }
        if (($filtros['retiene'] ?? '') !== '') {
            $query->where(self::T.'.retiene', $filtros['retiene']);
        }
        if (($filtros['accion'] ?? '') !== '') {
            $query->where(self::T.'.accion', $filtros['accion']);
        }
        if (($filtros['activo'] ?? self::ACTIVO_DEFAULT) !== '') {
            $query->where(self::T.'.activo', ($filtros['activo'] ?? self::ACTIVO_DEFAULT) === '1' ? 1 : 0);
        }

        if (! self::tieneCriteriosTexto($filtros)) {
            return;
        }

        $modo = $filtros['modo'] ?? self::MODO_TODOS;
        if ($modo === self::MODO_QBE) {
            self::aplicarQbe($query, (array) ($filtros['qbe'] ?? []));

            return;
        }

        $valor = trim((string) ($filtros['valor'] ?? ''));
        $operador = $filtros['operador'] ?? 'contiene';
        if ($modo === self::MODO_CAMPO) {
            self::aplicarEnCampo(
                $query,
                $filtros['campo'] ?? self::CAMPO_DEFAULT,
                $operador,
                $valor,
                (string) ($filtros['valor_hasta'] ?? '')
            );

            return;
        }

        self::aplicarBusquedaGlobal($query, $operador, $valor);
    }

    private static function aplicarQbe(Builder $query, array $qbe): void
    {
        $norm = ListadoQbeSupport::normalizar(
            $qbe,
            self::campos(),
            static fn (string $op, string $campo): string => self::normalizarOperador($op, $campo)
        );

        ListadoQbeSupport::aplicar(
            $query,
            $norm,
            static function (Builder $q, array $criterio, string $boolean = 'and'): void {
                $formula = trim((string) ($criterio['formula'] ?? ''));
                if ($formula !== '') {
                    $compiled = ListadoQbeFormulaSupport::compilar($formula, self::campos());
                    if ($compiled === null) {
                        return;
                    }
                    $aplicarFormula = static function (Builder $inner) use ($compiled, $criterio): void {
                        ListadoQbeFormulaSupport::aplicarComparacion(
                            $inner,
                            $compiled,
                            (string) ($criterio['op'] ?? 'contiene'),
                            trim((string) ($criterio['valor'] ?? '')),
                            trim((string) ($criterio['valor_hasta'] ?? ''))
                        );
                    };
                    if ($boolean === ListadoQbeSupport::LOGIC_OR) {
                        $q->orWhere($aplicarFormula);

                        return;
                    }
                    $aplicarFormula($q);

                    return;
                }
                self::aplicarEnCampo(
                    $q,
                    (string) ($criterio['campo'] ?? self::CAMPO_DEFAULT),
                    (string) ($criterio['op'] ?? 'contiene'),
                    trim((string) ($criterio['valor'] ?? '')),
                    trim((string) ($criterio['valor_hasta'] ?? '')),
                    $boolean
                );
            }
        );
    }

    private static function aplicarBusquedaGlobal(Builder $query, string $operador, string $valor): void
    {
        if ($operador === 'vacio') {
            $query->where(function ($q) {
                $q->whereNull(self::T.'.observacion')->orWhere(self::T.'.observacion', '');
            });

            return;
        }
        if ($valor === '') {
            return;
        }

        $numero = ctype_digit($valor) ? (int) $valor : null;
        $like = self::patronLike($operador, $valor);

        $query->where(function ($q) use ($valor, $like, $numero, $operador) {
            if ($numero !== null) {
                $q->orWhere(self::T.'.actividad_id', $numero);
            }
            foreach ([
                self::T.'.nombre',
                self::T.'.observacion',
                'retencionganancia.codigo',
                'retencionganancia.nombre',
            ] as $col) {
                $q->orWhere($col, 'like', $like);
                if ($operador === 'contiene' && in_array($col, self::COLUMNAS_COINCIDENCIA_FLEXIBLE, true)) {
                    CoincidenciaFlexibleTexto::aplicar(
                        $q,
                        $col,
                        $valor,
                        true,
                        CoincidenciaFlexibleTexto::LONGITUD_MINIMA_DEFAULT
                    );
                }
            }
        });
    }

    /**
     * Mapa campo → etiquetas por código, para buscar por lo que se ve en la grilla.
     *
     * @return array<string, string>|null
     */
    private static function etiquetasEnum(string $campoKey): ?array
    {
        return match ($campoKey) {
            'tipo_persona' => ActividadArcaRetencionGananciaListadoColumnas::TIPOS_PERSONA,
            'retiene' => ActividadArcaRetencionGananciaListadoColumnas::RETIENE,
            'condicion_ganancia' => ActividadArcaRetencionGananciaListadoColumnas::CONDICIONES,
            'accion' => ActividadArcaRetencionGananciaListadoColumnas::ACCIONES,
            default => null,
        };
    }

    private static function aplicarEnCampo(
        Builder $query,
        string $campoKey,
        string $operador,
        string $valor,
        string $valorHasta = '',
        string $boolean = 'and'
    ): void {
        if ($boolean === ListadoQbeSupport::LOGIC_OR) {
            $query->orWhere(function (Builder $q) use ($campoKey, $operador, $valor, $valorHasta) {
                self::aplicarEnCampo($q, $campoKey, $operador, $valor, $valorHasta);
            });

            return;
        }

        $campos = self::campos();
        $def = $campos[$campoKey] ?? $campos[self::CAMPO_DEFAULT];
        $type = $def['type'] ?? 'texto';
        $column = (string) $def['column'];

        $enum = self::etiquetasEnum($campoKey);
        if ($enum !== null && $valor !== '' && in_array($operador, ['contiene', 'igual', 'distinto'], true)) {
            $codigos = self::codigosDesdeEtiqueta($enum, $valor, $operador !== 'contiene');
            if ($codigos !== []) {
                if ($operador === 'distinto') {
                    $query->whereNotIn($column, $codigos);
                } else {
                    $query->whereIn($column, $codigos);
                }

                return;
            }
        }

        if ($type === 'booleano') {
            self::aplicarBooleano($query, $column, $operador, $valor);

            return;
        }
        if ($type === 'entero') {
            if ($operador === 'vacio') {
                $query->whereNull($column);

                return;
            }
            self::aplicarEntero($query, $column, $operador, $valor, $valorHasta);

            return;
        }
        if ($type === 'fecha') {
            ListadoQbeSupport::aplicarFecha($query, $column, $operador, $valor, $valorHasta);

            return;
        }
        if ($type === 'decimal') {
            ListadoQbeSupport::aplicarDecimal($query, $column, $operador, $valor, $valorHasta);

            return;
        }

        self::aplicarTexto($query, $column, $operador, $valor, $valorHasta);
    }

    /**
     * @param  array<string, string>  $mapa
     * @return list<string>
     */
    private static function codigosDesdeEtiqueta(array $mapa, string $valor, bool $exacto = false): array
    {
        $valorNorm = mb_strtolower(trim($valor));
        $out = [];
        foreach ($mapa as $codigo => $etiqueta) {
            $etiquetaNorm = mb_strtolower($etiqueta);
            $codigoNorm = mb_strtolower((string) $codigo);
            $coincide = $exacto
                ? ($etiquetaNorm === $valorNorm || $codigoNorm === $valorNorm)
                : (str_contains($etiquetaNorm, $valorNorm) || str_contains($codigoNorm, $valorNorm));
            if ($coincide) {
                $out[] = (string) $codigo;
            }
        }

        return $out;
    }

    private static function aplicarBooleano(Builder $query, string $column, string $operador, string $valor): void
    {
        if ($operador === 'vacio') {
            $query->where(function ($q) use ($column) {
                $q->whereNull($column);
            });

            return;
        }

        $norm = mb_strtolower(trim($valor));
        if ($norm === '') {
            return;
        }
        $truthy = in_array($norm, ['1', 'si', 'sí', 'true', 's', 'yes'], true);
        $query->where($column, $truthy ? 1 : 0);
    }

    private static function aplicarTexto(
        Builder $query,
        string $column,
        string $operador,
        string $valor,
        string $valorHasta = ''
    ): void {
        if ($operador === 'vacio') {
            $query->where(function ($q) use ($column) {
                $q->whereNull($column)->orWhere($column, '');
            });

            return;
        }
        if ($operador === 'entre') {
            if (trim($valor) !== '') {
                $query->where($column, '>=', $valor);
            }
            if (trim($valorHasta) !== '') {
                $query->where($column, '<=', $valorHasta);
            }

            return;
        }
        if ($valor === '') {
            return;
        }
        switch ($operador) {
            case 'empieza':
                $query->where($column, 'like', self::escapeLike($valor).'%');
                break;
            case 'termina':
                $query->where($column, 'like', '%'.self::escapeLike($valor));
                break;
            case 'igual':
                $query->where($column, '=', $valor);
                break;
            case 'distinto':
                $query->where($column, '!=', $valor);
                break;
            case 'mayor':
                $query->where($column, '>', $valor);
                break;
            case 'mayor_igual':
                $query->where($column, '>=', $valor);
                break;
            case 'menor':
                $query->where($column, '<', $valor);
                break;
            case 'menor_igual':
                $query->where($column, '<=', $valor);
                break;
            case 'no_contiene':
                $query->where(function ($q) use ($column, $valor) {
                    $q->whereNull($column)->orWhere($column, '')
                        ->orWhere($column, 'not like', '%'.self::escapeLike($valor).'%');
                });
                break;
            case 'contiene':
            default:
                $query->where(function ($q) use ($column, $valor) {
                    $q->where($column, 'like', '%'.self::escapeLike($valor).'%');
                    if (in_array($column, self::COLUMNAS_COINCIDENCIA_FLEXIBLE, true)) {
                        CoincidenciaFlexibleTexto::aplicar(
                            $q,
                            $column,
                            $valor,
                            false,
                            CoincidenciaFlexibleTexto::LONGITUD_MINIMA_DEFAULT
                        );
                    }
                });
                break;
        }
    }

    private static function aplicarEntero(
        Builder $query,
        string $column,
        string $operador,
        string $valor,
        string $valorHasta = ''
    ): void {
        if ($operador === 'entre') {
            $desde = filter_var($valor, FILTER_VALIDATE_INT);
            $hasta = filter_var($valorHasta, FILTER_VALIDATE_INT);
            if ($desde !== false) {
                $query->where($column, '>=', (int) $desde);
            }
            if ($hasta !== false) {
                $query->where($column, '<=', (int) $hasta);
            }

            return;
        }

        $num = filter_var($valor, FILTER_VALIDATE_INT);
        if ($num === false) {
            return;
        }
        $num = (int) $num;
        match ($operador) {
            'mayor' => $query->where($column, '>', $num),
            'mayor_igual' => $query->where($column, '>=', $num),
            'menor' => $query->where($column, '<', $num),
            'menor_igual' => $query->where($column, '<=', $num),
            default => $query->where($column, '=', $num),
        };
    }

    private static function patronLike(string $operador, string $valor): string
    {
        $v = self::escapeLike($valor);

        return match ($operador) {
            'empieza' => $v.'%',
            'termina' => '%'.$v,
            'igual' => $v,
            default => '%'.$v.'%',
        };
    }

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    private static function normalizarOperador(string $operador, string $campoKey): string
    {
        $permitidos = array_keys(self::operadoresParaCampo($campoKey));

        return in_array($operador, $permitidos, true) ? $operador : ($permitidos[0] ?? 'contiene');
    }

    /** @return array<string, string> */
    public static function operadoresParaCampo(string $campoKey): array
    {
        return match (self::campos()[$campoKey]['type'] ?? 'texto') {
            'entero' => self::OPERADORES_ENTERO,
            'fecha' => self::OPERADORES_FECHA,
            'decimal' => self::OPERADORES_DECIMAL,
            'booleano' => self::OPERADORES_BOOLEANO,
            default => self::OPERADORES_TEXTO,
        };
    }
}
