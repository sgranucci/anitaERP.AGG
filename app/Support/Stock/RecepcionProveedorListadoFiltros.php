<?php

namespace App\Support\Stock;

use App\Support\Compras\ComprobanteProveedorListadoFiltros;
use App\Support\Database\SqlDialectSupport;
use App\Support\Listado\CoincidenciaFlexibleTexto;
use App\Support\Listado\FiltrosListadoRequest;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeFormulaSupport;
use App\Support\Listado\ListadoQbeSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros del listado de recepciones de proveedor (workbench: chips Empresa + Estado
 * + Diferencia, búsqueda rápida y consulta avanzada QBE).
 */
class RecepcionProveedorListadoFiltros
{
    public const MODO_TODOS = 'todos';

    public const MODO_QBE = 'qbe';

    public const DIFERENCIA_CUALQUIERA = 'cualquiera';

    /** @var array<string, array{label: string, title: string, column: string, btn: string, outline: string}> */
    public const DIFERENCIAS = [
        'precio_oc' => [
            'label' => '$ OC',
            'title' => 'Precios de remito distintos a la OC (Compras notificado)',
            'column' => 'recepcion_proveedor.fl_precio_pendiente_aprobacion',
            'btn' => 'btn-info',
            'outline' => 'btn-outline-info',
        ],
        'precio' => [
            'label' => 'P Precio',
            'title' => 'Diferencia de precio',
            'column' => 'recepcion_proveedor.fl_precio_diferencia',
            'btn' => 'btn-warning',
            'outline' => 'btn-outline-warning',
        ],
        'cantidad' => [
            'label' => 'C Cantidad',
            'title' => 'Diferencia de cantidad',
            'column' => 'recepcion_proveedor.fl_diferencia_cantidad',
            'btn' => 'btn-warning',
            'outline' => 'btn-outline-warning',
        ],
        'extra' => [
            'label' => 'A Extra',
            'title' => 'Artículo extra o sustituto',
            'column' => 'recepcion_proveedor.fl_articulo_extra',
            'btn' => 'btn-info',
            'outline' => 'btn-outline-info',
        ],
        'faltante' => [
            'label' => 'F Faltante',
            'title' => 'Faltante de OC',
            'column' => 'recepcion_proveedor.fl_faltante_oc',
            'btn' => 'btn-danger',
            'outline' => 'btn-outline-danger',
        ],
        'laboratorio' => [
            'label' => 'LAB',
            'title' => 'Recepción de laboratorio',
            'column' => 'recepcion_proveedor.fl_laboratorio',
            'btn' => 'btn-primary',
            'outline' => 'btn-outline-primary',
        ],
    ];

    /** @var array<string, string> */
    public const OPERADORES_TEXTO_QBE = ComprobanteProveedorListadoFiltros::OPERADORES_TEXTO_QBE;

    /** @var array<string, string> */
    public const OPERADORES_ENTERO_QBE = ComprobanteProveedorListadoFiltros::OPERADORES_ENTERO_QBE;

    /** @var array<string, string> */
    public const OPERADORES_FECHA_QBE = ListadoQbeSupport::OPERADORES_FECHA;

    /** @var array<string, string> */
    public const OPERADORES_DECIMAL = ListadoQbeSupport::OPERADORES_DECIMAL;

    /** @var array<string, string> */
    public const OPERADORES_BOOLEANO = ComprobanteProveedorListadoFiltros::OPERADORES_BOOLEANO;

    /** @var list<string> */
    private const COLUMNAS_COINCIDENCIA_FLEXIBLE = [
        'proveedor.nombre',
        'empresa.nombre',
        'recepcion_proveedor.numerofactura',
    ];

    public static function resolverDesdeRequest(Request $request, ?string $busquedaRuta = null, ?int $empresaDefault = null): array
    {
        [$empresaId, $empresaScope] = self::resolverEmpresaExterna($request, $empresaDefault);
        $estado = self::resolverEstadoExterno($request);
        $diferencias = self::resolverDiferenciasExternas($request);

        if (FiltrosListadoRequest::solicitudLimpiaFiltros($request)) {
            return array_merge(self::filtrosVacios(), [
                'empresa_id' => $empresaId,
                'empresa_scope' => $empresaScope,
                'estado' => $estado,
                'diferencias' => $diferencias,
                '_limpiar' => true,
            ]);
        }

        $valor = FiltrosListadoRequest::valorBusqueda($request, $busquedaRuta);
        $busquedaRapida = $request->boolean('filtro_busqueda_rapida');

        $modo = (string) $request->input('filtro_modo', self::MODO_TODOS);
        if (! in_array($modo, [self::MODO_TODOS, self::MODO_QBE], true)) {
            $modo = self::MODO_TODOS;
        }

        $qbe = ListadoQbeSupport::resolverDesdeRequest(
            $request,
            self::camposQbeDisponibles(),
            static fn (string $op, string $campoQbe): string => self::normalizarOperadorQbe($op, $campoQbe)
        );
        $sort = ListadoOrdenamientoSupport::resolverDesdeRequest($request, self::camposOrdenables());
        $agrupar = ListadoAgrupacionSupport::resolverDesdeRequest($request, self::camposOrdenables());

        if ($busquedaRapida) {
            $modo = self::MODO_TODOS;
            $qbe = ListadoQbeSupport::vacio();
        } elseif (ListadoQbeSupport::tieneCriterios($qbe)) {
            $modo = self::MODO_QBE;
        }

        $out = [
            'modo' => $modo,
            'valor' => $valor,
            'busqueda' => $valor,
            'busqueda_rapida' => $busquedaRapida,
            'empresa_id' => $empresaId,
            'empresa_scope' => $empresaScope,
            'estado' => $estado,
            'diferencias' => $diferencias,
            'qbe' => $qbe,
            'sort' => $sort,
            'agrupar' => $agrupar,
        ];
        if ($request->filled('vista_id')) {
            $out['vista_id'] = (int) $request->input('vista_id');
        }
        if ($request->boolean('vista_estandar') || $request->input('vista_modo') === 'estandar') {
            $out['vista_estandar'] = 1;
        }
        $columnas = trim((string) $request->input('columnas', ''));
        if ($columnas !== '') {
            $out['columnas'] = $columnas;
        }

        return $out;
    }

    /**
     * @return array<string, array{column: string, type: string, label: string}>
     */
    public static function camposQbeDisponibles(): array
    {
        $out = [];
        foreach (RecepcionProveedorListadoColumnas::camposFiltrables() as $key => $meta) {
            $out[$key] = [
                'column' => $meta['column'],
                'type' => $meta['type'],
                'label' => $meta['label'],
            ];
        }

        return $out;
    }

    /**
     * Campos que una fórmula puede referenciar (sin los que viven en el join de circuito).
     *
     * @return array<string, array{column: string, type: string, label: string}>
     */
    public static function camposFormula(): array
    {
        $out = self::camposQbeDisponibles();
        foreach (RecepcionProveedorListadoColumnas::CLAVES_CIRCUITO as $key) {
            unset($out[$key]);
        }

        return $out;
    }

    /**
     * @return array<string, array{label: string, type: string, column: string}>
     */
    public static function camposOrdenables(): array
    {
        return RecepcionProveedorListadoColumnas::camposOrdenables();
    }

    /**
     * @return array{0:?int,1:string}  [empresa_id, empresa_scope]
     */
    private static function resolverEmpresaExterna(Request $request, ?int $empresaDefault): array
    {
        if ($request->boolean('empresa_todas') || $request->input('empresa_scope') === 'todas') {
            return [null, 'todas'];
        }
        if ($request->filled('empresa_id')) {
            return [(int) $request->input('empresa_id'), 'una'];
        }
        if ($empresaDefault !== null && $empresaDefault > 0) {
            return [$empresaDefault, 'una'];
        }

        return [null, 'todas'];
    }

    private static function resolverEstadoExterno(Request $request): string
    {
        if ($request->boolean('estado_todas') || $request->input('estado_scope') === RecepcionProveedorEstados::FILTRO_TODOS) {
            return RecepcionProveedorEstados::FILTRO_TODOS;
        }

        $estado = trim((string) $request->input('estado', RecepcionProveedorEstados::FILTRO_TODOS));
        if (! RecepcionProveedorEstados::esFiltroListadoValido($estado)) {
            return RecepcionProveedorEstados::FILTRO_TODOS;
        }

        return $estado;
    }

    /**
     * @return list<string>
     */
    private static function resolverDiferenciasExternas(Request $request): array
    {
        $raw = $request->input('diferencia', []);
        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', $raw) ?: [];
        }
        if (! is_array($raw)) {
            return [];
        }

        return self::normalizarDiferencias($raw);
    }

    /**
     * @param  list<mixed>|array<int|string, mixed>  $raw
     * @return list<string>
     */
    public static function normalizarDiferencias(array $raw): array
    {
        $out = [];
        foreach ($raw as $item) {
            $codigo = strtolower(trim((string) $item));
            if ($codigo === '' || $codigo === 'todas') {
                continue;
            }
            if ($codigo === self::DIFERENCIA_CUALQUIERA) {
                return [self::DIFERENCIA_CUALQUIERA];
            }
            if (isset(self::DIFERENCIAS[$codigo]) && ! in_array($codigo, $out, true)) {
                $out[] = $codigo;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $diferencias
     */
    public static function etiquetaDiferencias(array $diferencias): string
    {
        $diferencias = self::normalizarDiferencias($diferencias);
        if ($diferencias === []) {
            return '';
        }
        if ($diferencias === [self::DIFERENCIA_CUALQUIERA]) {
            return 'Cualquiera';
        }
        $partes = [];
        foreach ($diferencias as $codigo) {
            $partes[] = self::DIFERENCIAS[$codigo]['label'] ?? $codigo;
        }

        return implode(', ', $partes);
    }

    /**
     * Criterios de texto (búsqueda rápida o QBE), sin los chips externos.
     */
    public static function tieneCriteriosTexto(array $filtros): bool
    {
        if (ListadoQbeSupport::tieneCriterios((array) ($filtros['qbe'] ?? []))) {
            return true;
        }

        return trim((string) ($filtros['valor'] ?? '')) !== '';
    }

    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        return self::tieneCriteriosTexto($filtros);
    }

    /**
     * @return array<string, mixed>
     */
    public static function filtrosVacios(): array
    {
        return [
            'modo' => self::MODO_TODOS,
            'valor' => '',
            'busqueda' => '',
            'empresa_id' => null,
            'empresa_scope' => 'una',
            'estado' => RecepcionProveedorEstados::FILTRO_TODOS,
            'diferencias' => [],
            'qbe' => ListadoQbeSupport::vacio(),
            'sort' => [],
            'agrupar' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $params = self::paraQueryStringExternos($filtros);

        if (($filtros['modo'] ?? self::MODO_TODOS) !== self::MODO_TODOS) {
            $params['filtro_modo'] = $filtros['modo'];
        }
        if (! empty($filtros['valor'])) {
            $params['filtro_valor'] = $filtros['valor'];
        }
        if (! empty($filtros['busqueda_rapida'])) {
            $params['filtro_busqueda_rapida'] = '1';
        }

        $params = array_merge($params, ListadoQbeSupport::paraQueryString((array) ($filtros['qbe'] ?? [])));
        $params = array_merge($params, ListadoOrdenamientoSupport::paraQueryString((array) ($filtros['sort'] ?? [])));
        $params = array_merge($params, ListadoAgrupacionSupport::paraQueryString((array) ($filtros['agrupar'] ?? [])));
        if (! empty($filtros['vista_id'])) {
            $params['vista_id'] = (int) $filtros['vista_id'];
        }
        if (! empty($filtros['vista_estandar'])) {
            $params['vista_estandar'] = 1;
        }
        if (! empty($filtros['columnas'])) {
            $params['columnas'] = (string) $filtros['columnas'];
        }

        return $params;
    }

    /**
     * Solo el filtro externo de empresa.
     *
     * @return array<string, int>
     */
    public static function paraQueryStringEmpresa(array $filtros): array
    {
        if (($filtros['empresa_scope'] ?? 'una') === 'todas') {
            return ['empresa_todas' => 1];
        }
        if (! empty($filtros['empresa_id'])) {
            return ['empresa_id' => (int) $filtros['empresa_id']];
        }

        return [];
    }

    /**
     * @return array<string, string>
     */
    public static function paraQueryStringEstado(array $filtros): array
    {
        $estado = (string) ($filtros['estado'] ?? RecepcionProveedorEstados::FILTRO_TODOS);
        if ($estado === '' || $estado === RecepcionProveedorEstados::FILTRO_TODOS) {
            return [];
        }

        return ['estado' => $estado];
    }

    /**
     * @return array<string, string>
     */
    public static function paraQueryStringDiferencia(array $filtros): array
    {
        $diferencias = self::normalizarDiferencias((array) ($filtros['diferencias'] ?? []));
        if ($diferencias === []) {
            return [];
        }

        return ['diferencia' => implode(',', $diferencias)];
    }

    /**
     * Empresa + estado + diferencia (chips externos). Limpiar texto no los pierde.
     *
     * @return array<string, int|string>
     */
    public static function paraQueryStringExternos(array $filtros): array
    {
        return array_merge(
            self::paraQueryStringEmpresa($filtros),
            self::paraQueryStringEstado($filtros),
            self::paraQueryStringDiferencia($filtros),
        );
    }

    /**
     * Empresa y estado (chips) no los pisa una vista guardada.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $desdeVista
     * @return array<string, mixed>
     */
    public static function fusionarDesdeVista(array $base, array $desdeVista): array
    {
        $externos = [
            'empresa_id' => $base['empresa_id'] ?? null,
            'empresa_scope' => $base['empresa_scope'] ?? 'una',
            'estado' => $base['estado'] ?? RecepcionProveedorEstados::FILTRO_TODOS,
            'diferencias' => self::normalizarDiferencias((array) ($base['diferencias'] ?? [])),
        ];
        $campos = self::camposOrdenables();
        $ordenVista = ListadoOrdenamientoSupport::normalizar($desdeVista['sort'] ?? $desdeVista['orden'] ?? [], $campos);
        $ordenBase = ListadoOrdenamientoSupport::normalizar($base['sort'] ?? [], $campos);
        $agruparVista = ListadoAgrupacionSupport::normalizar($desdeVista['agrupar'] ?? $desdeVista['group'] ?? [], $campos);
        $agruparBase = ListadoAgrupacionSupport::normalizar($base['agrupar'] ?? [], $campos);

        if (! empty($base['_limpiar'])) {
            unset($base['_limpiar'], $base['_qbe_explicito']);

            return array_merge($base, $externos, [
                'modo' => self::MODO_TODOS,
                'valor' => '',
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
            self::camposQbeDisponibles(),
            static fn (string $op, string $campo): string => self::normalizarOperadorQbe($op, $campo)
        );
        $modo = (string) ($desdeVista['modo'] ?? self::MODO_TODOS);
        if (ListadoQbeSupport::tieneCriterios($qbe)) {
            $modo = self::MODO_QBE;
        }

        return array_merge($base, $externos, [
            'modo' => $modo === self::MODO_QBE ? self::MODO_QBE : self::MODO_TODOS,
            'valor' => (string) ($desdeVista['valor'] ?? ''),
            'busqueda' => (string) ($desdeVista['valor'] ?? $desdeVista['busqueda'] ?? ''),
            'qbe' => $qbe,
            'sort' => $ordenBase !== [] ? $ordenBase : $ordenVista,
            'agrupar' => $agruparBase !== [] ? $agruparBase : $agruparVista,
        ]);
    }

    /**
     * @param  Builder<\App\Models\Stock\Recepcion_Proveedor>  $query
     */
    public static function aplicar(Builder $query, array $filtros): void
    {
        if (! empty($filtros['empresa_id'])) {
            $query->where('recepcion_proveedor.empresa_id', (int) $filtros['empresa_id']);
        }

        $estado = (string) ($filtros['estado'] ?? RecepcionProveedorEstados::FILTRO_TODOS);
        if ($estado !== '' && $estado !== RecepcionProveedorEstados::FILTRO_TODOS) {
            $query->where('recepcion_proveedor.estado', $estado);
        }

        self::aplicarDiferencias($query, (array) ($filtros['diferencias'] ?? []));

        if (! self::tieneCriteriosTexto($filtros)) {
            return;
        }

        // Hay criterios QBE (pantalla, vista guardada o consulta inteligente): mandan sobre la búsqueda rápida.
        if (ListadoQbeSupport::tieneCriterios((array) ($filtros['qbe'] ?? []))) {
            self::aplicarQbe($query, (array) ($filtros['qbe'] ?? []));

            return;
        }

        self::aplicarBusquedaGlobal($query, trim((string) ($filtros['valor'] ?? '')));
    }

    /**
     * @param  Builder<\App\Models\Stock\Recepcion_Proveedor>  $query
     * @param  list<string>|array<int|string, mixed>  $diferencias
     */
    private static function aplicarDiferencias(Builder $query, array $diferencias): void
    {
        $diferencias = self::normalizarDiferencias($diferencias);
        if ($diferencias === []) {
            return;
        }

        if ($diferencias === [self::DIFERENCIA_CUALQUIERA]) {
            $query->where(function (Builder $q): void {
                foreach (self::DIFERENCIAS as $meta) {
                    $q->orWhere($meta['column'], true);
                }
            });

            return;
        }

        $query->where(function (Builder $q) use ($diferencias): void {
            foreach ($diferencias as $codigo) {
                $col = self::DIFERENCIAS[$codigo]['column'] ?? null;
                if ($col !== null) {
                    $q->orWhere($col, true);
                }
            }
        });
    }

    /**
     * Orden elegido; sin orden, el de instalación (ID descendente).
     *
     * @param  Builder<\App\Models\Stock\Recepcion_Proveedor>  $query
     * @param  array<string, mixed>  $filtros
     */
    public static function aplicarOrden(Builder $query, array $filtros): void
    {
        $campos = self::camposOrdenables();
        $agrupar = ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
        $sort = ListadoOrdenamientoSupport::normalizar($filtros['sort'] ?? [], $campos);
        if ($agrupar !== []) {
            ListadoAgrupacionSupport::aplicarOrdenPrefijo($query, $agrupar, $campos);
        }
        if ($sort !== []) {
            ListadoOrdenamientoSupport::aplicar($query, $sort, $campos, [
                'campo' => 'id',
                'dir' => ListadoOrdenamientoSupport::DIR_DESC,
            ]);

            return;
        }

        $query->orderByDesc('recepcion_proveedor.id');
    }

    /**
     * @param  Builder<\App\Models\Stock\Recepcion_Proveedor>  $query
     */
    private static function aplicarBusquedaGlobal(Builder $query, string $valor): void
    {
        if ($valor === '') {
            return;
        }

        $like = '%'.self::escapeLike($valor).'%';

        $query->where(function ($q) use ($valor, $like) {
            foreach ([
                'recepcion_proveedor.numerorecepcion',
                'ordencompra.numeroordencompra',
            ] as $col) {
                $q->orWhereRaw(SqlDialectSupport::castTexto($col).' like ?', [$like]);
            }

            foreach ([
                'recepcion_proveedor.numerofactura',
                'recepcion_proveedor.estado',
                'recepcion_proveedor.tipo',
                'proveedor.nombre',
                'empresa.nombre',
            ] as $col) {
                $q->orWhere($col, 'like', $like);
                if (self::usaCoincidenciaFlexibleEnColumna($col)) {
                    CoincidenciaFlexibleTexto::aplicar(
                        $q,
                        $col,
                        $valor,
                        true,
                        CoincidenciaFlexibleTexto::LONGITUD_MINIMA_DEFAULT
                    );
                }
            }

            foreach (RecepcionProveedorListadoColumnas::CLAVES_CIRCUITO as $campo) {
                $q->orWhere(function ($sub) use ($campo, $valor): void {
                    RecepcionCircuitoRelacion::aplicarFiltro($sub, $campo, 'contiene', $valor, '');
                });
            }
        });
    }

    private static function usaCoincidenciaFlexibleEnColumna(string $column): bool
    {
        return in_array($column, self::COLUMNAS_COINCIDENCIA_FLEXIBLE, true);
    }

    /**
     * @param  Builder<\App\Models\Stock\Recepcion_Proveedor>  $query
     * @param  array<string, mixed>  $qbe
     */
    private static function aplicarQbe(Builder $query, array $qbe): void
    {
        $norm = ListadoQbeSupport::normalizar(
            $qbe,
            self::camposQbeDisponibles(),
            static fn (string $op, string $campo): string => self::normalizarOperadorQbe($op, $campo)
        );

        ListadoQbeSupport::aplicar(
            $query,
            $norm,
            static function (Builder $q, array $criterio, string $boolean = 'and'): void {
                $formula = trim((string) ($criterio['formula'] ?? ''));
                if ($formula !== '') {
                    $compiled = ListadoQbeFormulaSupport::compilar($formula, self::camposFormula());
                    if ($compiled === null) {
                        return;
                    }
                    $aplicar = static function (Builder $destino) use ($compiled, $criterio): void {
                        ListadoQbeFormulaSupport::aplicarComparacion(
                            $destino,
                            $compiled,
                            (string) ($criterio['op'] ?? 'contiene'),
                            trim((string) ($criterio['valor'] ?? '')),
                            trim((string) ($criterio['valor_hasta'] ?? ''))
                        );
                    };
                    if ($boolean === ListadoQbeSupport::LOGIC_OR) {
                        $q->orWhere(function (Builder $inner) use ($aplicar) {
                            $aplicar($inner);
                        });

                        return;
                    }
                    $aplicar($q);

                    return;
                }
                self::aplicarEnCampoQbe(
                    $q,
                    (string) ($criterio['campo'] ?? 'nombreproveedor'),
                    (string) ($criterio['op'] ?? 'contiene'),
                    trim((string) ($criterio['valor'] ?? '')),
                    trim((string) ($criterio['valor_hasta'] ?? '')),
                    $boolean
                );
            }
        );
    }

    /**
     * @param  Builder<\App\Models\Stock\Recepcion_Proveedor>  $query
     */
    private static function aplicarEnCampoQbe(
        Builder $query,
        string $campoKey,
        string $operador,
        string $valor,
        string $valorHasta = '',
        string $boolean = 'and'
    ): void {
        if ($boolean === ListadoQbeSupport::LOGIC_OR) {
            $query->orWhere(function (Builder $q) use ($campoKey, $operador, $valor, $valorHasta) {
                self::aplicarEnCampoQbe($q, $campoKey, $operador, $valor, $valorHasta);
            });

            return;
        }

        if (in_array($campoKey, RecepcionProveedorListadoColumnas::CLAVES_CIRCUITO, true)) {
            RecepcionCircuitoRelacion::aplicarFiltro($query, $campoKey, $operador, $valor, $valorHasta);

            return;
        }

        $def = self::camposQbeDisponibles()[$campoKey] ?? null;
        if ($def === null) {
            return;
        }
        $type = $def['type'] ?? 'texto';
        $column = (string) $def['column'];

        if ($campoKey === 'estado' && in_array($operador, ['contiene', 'igual'], true)) {
            $codigos = self::codigosEstadoPorEtiqueta($valor);
            if ($codigos !== []) {
                $query->whereIn($column, $codigos);

                return;
            }
        }
        if ($type === 'entero') {
            if ($operador === 'vacio') {
                $query->whereNull($column);

                return;
            }
            self::aplicarEnteroQbe($query, $column, $operador, $valor, $valorHasta);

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

        self::aplicarTextoQbe($query, $column, $operador, $valor, $valorHasta);
    }

    /**
     * @return list<string>
     */
    private static function codigosEstadoPorEtiqueta(string $valor): array
    {
        $valor = trim($valor);
        if ($valor === '') {
            return [];
        }
        $codigos = [];
        foreach (RecepcionProveedorEstados::todos() as $cod) {
            if (stripos($cod, $valor) !== false || stripos(RecepcionProveedorEstados::etiqueta($cod), $valor) !== false) {
                $codigos[] = $cod;
            }
        }

        return $codigos;
    }

    /**
     * @param  Builder<\App\Models\Stock\Recepcion_Proveedor>  $query
     */
    private static function aplicarTextoQbe(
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
                    $like = '%'.self::escapeLike($valor).'%';
                    $q->whereNull($column)->orWhere($column, '')->orWhere($column, 'not like', $like);
                });
                break;
            case 'contiene':
            default:
                $query->where(function ($q) use ($column, $valor) {
                    $q->where($column, 'like', '%'.self::escapeLike($valor).'%');
                    if (self::usaCoincidenciaFlexibleEnColumna($column)) {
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

    /**
     * @param  Builder<\App\Models\Stock\Recepcion_Proveedor>  $query
     */
    private static function aplicarEnteroQbe(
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

        $id = filter_var($valor, FILTER_VALIDATE_INT);
        if ($id === false) {
            return;
        }
        $id = (int) $id;
        switch ($operador) {
            case 'mayor':
                $query->where($column, '>', $id);
                break;
            case 'mayor_igual':
                $query->where($column, '>=', $id);
                break;
            case 'menor':
                $query->where($column, '<', $id);
                break;
            case 'menor_igual':
                $query->where($column, '<=', $id);
                break;
            case 'igual':
            default:
                $query->where($column, '=', $id);
                break;
        }
    }

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    public static function normalizarOperadorQbe(string $operador, string $campoKey): string
    {
        $type = self::camposQbeDisponibles()[$campoKey]['type'] ?? 'texto';
        $permitidos = match ($type) {
            'entero' => array_keys(self::OPERADORES_ENTERO_QBE),
            'fecha' => array_keys(self::OPERADORES_FECHA_QBE),
            'decimal' => array_keys(self::OPERADORES_DECIMAL),
            'booleano' => array_keys(self::OPERADORES_BOOLEANO),
            default => array_keys(self::OPERADORES_TEXTO_QBE),
        };

        if (in_array($operador, $permitidos, true)) {
            return $operador;
        }

        return $permitidos[0] ?? 'contiene';
    }
}
