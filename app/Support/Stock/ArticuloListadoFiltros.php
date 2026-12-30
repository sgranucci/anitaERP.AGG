<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo_Cuentacontable;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Listado\CoincidenciaFlexibleTexto;
use App\Support\Listado\ListadoRelacionCatalogo;
use App\Support\Listado\FiltrosListadoRequest;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoOrdenamientoSupport;
use App\Support\Listado\ListadoQbeSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros del listado de artículos (index / exportaciones).
 *
 * El estado (activo/inactivo) es filtro externo principal; el panel inteligente
 * aplica sobre el subconjunto ya filtrado por estado.
 * En Ferli: filtro externo adicional por canal (LOCAL / sin canal / todos).
 */
class ArticuloListadoFiltros
{
    public const MODO_TODOS = 'todos';

    public const MODO_CAMPO = 'campo';

    public const MODO_QBE = 'qbe';

    public const ESTADO_ACTIVO = 'ACTIVO';

    public const ESTADO_INACTIVO = 'INACTIVO';

    /** Sin filtro de canal (todos los artículos). */
    public const CANAL_TODOS = '';

    /** Artículos sin ninguna fila en articulo_canal. */
    public const CANAL_SIN = 'SIN';

    /** Tipos de imputación de articulo_cuentacontable (venta / compra / gasto). */
    private const TIPOS_IMPUTACION_FILTRO = [
        'cuentaventa' => 'VENTAS',
        'cuentacompra' => 'COMPRAS',
        'cuentagasto' => 'GASTOS',
    ];

    /** @var array<string, array{column: string, type: string, label: string}> */
    public const CAMPOS = [
        'id' => ['column' => 'articulo.id', 'type' => 'entero', 'label' => 'ID'],
        'sku' => ['column' => 'articulo.sku', 'type' => 'texto', 'label' => 'SKU'],
        'codigobarra' => ['column' => 'articulo.codigobarra', 'type' => 'texto', 'label' => 'Cód. barra'],
        'descripcion' => ['column' => 'articulo.descripcion', 'type' => 'texto', 'label' => 'Descripción'],
        'unidadmedida' => ['column' => 'unidadmedida.nombre', 'type' => 'texto', 'label' => 'Unidad'],
        'categoria' => ['column' => 'categoria.nombre', 'type' => 'texto', 'label' => 'Categoría'],
        'tipoarticulo' => ['column' => 'tipoarticulo.nombre', 'type' => 'texto', 'label' => 'Tipo'],
        'usoarticulo' => ['column' => 'usoarticulo.nombre', 'type' => 'texto', 'label' => 'Uso'],
        'empresa' => ['column' => 'empresa.nombre', 'type' => 'texto', 'label' => 'Empresa'],
        'numeroparte' => ['column' => 'articulo.numeroparte', 'type' => 'texto', 'label' => 'Parte'],
        'ubicacionparte' => ['column' => 'articulo.ubicacionparte', 'type' => 'texto', 'label' => 'Ubic.'],
        'cuentaventa' => ['column' => 'cuentacontable.codigo', 'type' => 'cuenta_imputacion', 'label' => 'Cta. contable venta'],
        'cuentacompra' => ['column' => 'cuentacontable.codigo', 'type' => 'cuenta_imputacion', 'label' => 'Cta. contable compra'],
        'cuentagasto' => ['column' => 'cuentacontable.codigo', 'type' => 'cuenta_imputacion', 'label' => 'Cta. contable gasto'],
        'saldo' => ['column' => 'saldo_dep.saldo', 'type' => 'decimal', 'label' => 'Saldo'],
        'proveedor_art' => ['column' => 'art_prov.proveedor_nombre', 'type' => 'texto', 'label' => 'Proveedor'],
        'precio_proveedor' => ['column' => 'art_prov.precio_min', 'type' => 'decimal', 'label' => 'Precio proveedor'],
        'nofactura' => ['column' => 'articulo.nofactura', 'type' => 'texto', 'label' => 'Facturable (0/1)'],
        'skualternativo' => ['column' => 'articulo.skualternativo', 'type' => 'texto', 'label' => 'SKU Alt./Insumo'],
        'unidadesxenvase' => ['column' => 'articulo.unidadesxenvase', 'type' => 'decimal', 'label' => 'Unidades x envase'],
        'peso' => ['column' => 'articulo.peso', 'type' => 'decimal', 'label' => 'Peso'],
        'coeficienteconversion' => ['column' => 'articulo.coeficienteconversion', 'type' => 'decimal', 'label' => 'Coeficiente de conversión'],
        'formula' => ['column' => 'articulo.formula', 'type' => 'entero', 'label' => 'Fórmula'],
        'fecha_alta' => ['column' => 'articulo.created_at', 'type' => 'fecha', 'label' => 'Fecha de alta'],
        'fecha_modificacion' => ['column' => 'articulo.updated_at', 'type' => 'fecha', 'label' => 'Fecha de modificación'],
    ];

    public static function filtroEmpresaActivo(): bool
    {
        return (bool) config('articulo.filtro_empresa', false);
    }

    /**
     * Normaliza empresa_id en create/update ABM.
     * Flag off: no toca el campo (comportamiento histórico AGG).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizarEmpresaIdEnData(array $data): array
    {
        if (! self::filtroEmpresaActivo()) {
            unset($data['empresa_id']);

            return $data;
        }

        if (! array_key_exists('empresa_id', $data) || $data['empresa_id'] === '' || $data['empresa_id'] === null) {
            $data['empresa_id'] = null;
        } else {
            $data['empresa_id'] = (int) $data['empresa_id'];
            if ($data['empresa_id'] <= 0) {
                $data['empresa_id'] = null;
            }
        }

        return $data;
    }

    /**
     * empresa_id al persistir desde Anita (stkmae).
     * Flag on: usa el id indicado (null = todas). Flag off: histórico 1, salvo El Bierzo (maestro compartido → null).
     */
    public static function empresaIdDesdeSyncAnita(?int $empresaId = null): ?int
    {
        if (self::filtroEmpresaActivo()) {
            return ($empresaId !== null && $empresaId > 0) ? $empresaId : null;
        }

        if (strtoupper((string) config('app.empresa')) === 'EL BIERZO') {
            return null;
        }

        return 1;
    }

    /** @var array<string, string> */
    public const OPERADORES_TEXTO = [
        'contiene' => 'Contiene (en cualquier parte)',
        'empieza' => 'Empieza con',
        'termina' => 'Termina con',
        'igual' => 'Igual a',
        'distinto' => 'Distinto de',
        'vacio' => 'Vacío',
    ];

    /**
     * Códigos: comparación directa (la collation ya es insensible a mayúsculas)
     * para que el índice de SKU sirva. La coincidencia flexible no aplica: un
     * sufijo corto de un código («23») arrastra decenas de artículos ajenos.
     *
     * @var list<string>
     */
    private const COLUMNAS_CODIGO = [
        'articulo.sku',
        'articulo.codigobarra',
        'articulo.numeroparte',
        'articulo.skualternativo',
    ];

    /**
     * Columnas donde aplica coincidencia flexible (tolerancia a errores de tipeo).
     *
     * @var list<string>
     */
    private const COLUMNAS_COINCIDENCIA_FLEXIBLE = [
        'articulo.descripcion',
        'unidadmedida.nombre',
        'articulo.ubicacionparte',
        'categoria.nombre',
        'tipoarticulo.nombre',
        'usoarticulo.nombre',
        'empresa.nombre',
        'cuentacontable.nombre',
    ];

    /** @var array<string, string> */
    public const OPERADORES_ENTERO = [
        'igual' => 'Igual a',
        'mayor' => 'Mayor que',
        'mayor_igual' => 'Mayor o igual que',
        'menor' => 'Menor que',
        'menor_igual' => 'Menor o igual que',
        'entre' => 'Entre',
    ];

    /** @var array<string, string> */
    public const OPERADORES_FECHA = ListadoQbeSupport::OPERADORES_FECHA;

    /** @var array<string, string> */
    public const OPERADORES_DECIMAL = ListadoQbeSupport::OPERADORES_DECIMAL;

    /** @var array<string, string> */
    public const OPERADORES_BOOLEANO = [];

    public static function filtroCanalActivo(): bool
    {
        return EntornoEmpresaSupport::esFerli();
    }

    public static function resolverDesdeRequest(Request $request, ?string $busquedaRuta = null, ?int $empresaDefault = null): array
    {
        $estado = self::resolverEstadoExterno($request);
        $canal = self::filtroCanalActivo()
            ? self::resolverCanalExterno($request)
            : self::CANAL_TODOS;
        [$empresaId, $empresaScope] = self::filtroEmpresaActivo()
            ? self::resolverEmpresaExterna($request, $empresaDefault)
            : [null, 'todas'];

        if (FiltrosListadoRequest::solicitudLimpiaFiltros($request)) {
            return array_merge(self::filtrosVacios(), [
                'estado' => $estado,
                'canal' => $canal,
                'empresa_id' => $empresaId,
                'empresa_scope' => $empresaScope,
            ]);
        }

        $valor = FiltrosListadoRequest::valorBusqueda($request, $busquedaRuta);
        $busquedaRapida = $request->boolean('filtro_busqueda_rapida');

        $modo = (string) $request->input('filtro_modo', self::MODO_TODOS);
        if (! in_array($modo, [self::MODO_TODOS, self::MODO_CAMPO, self::MODO_QBE], true)) {
            $modo = self::MODO_TODOS;
        }

        $campo = (string) $request->input('filtro_campo', 'descripcion');
        if (! isset(self::CAMPOS[$campo])) {
            $campo = 'descripcion';
        }
        if ($campo === 'empresa' && ! self::filtroEmpresaActivo()) {
            $campo = 'descripcion';
        }

        $operador = (string) $request->input('filtro_operador', 'contiene');

        $qbe = ListadoQbeSupport::resolverDesdeRequest(
            $request,
            self::camposQbeDisponibles(),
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
            $operador = self::normalizarOperador($operador, $modo === self::MODO_CAMPO ? $campo : 'descripcion');
        }

        return [
            'modo' => $modo,
            'campo' => $campo,
            'operador' => $operador,
            'valor' => $valor,
            'valor_hasta' => trim((string) $request->input('filtro_valor_hasta', '')),
            'busqueda' => $valor,
            'busqueda_rapida' => $busquedaRapida,
            'estado' => $estado,
            'canal' => $canal,
            'empresa_id' => $empresaId,
            'empresa_scope' => $empresaScope,
            'qbe' => $qbe,
            'sort' => $sort,
            'agrupar' => $agrupar,
        ];
    }

    /**
     * @return array{0:?int,1:string}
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

    /**
     * Filtro externo principal: estado del artículo (default Activo).
     * Marcador para expandir: filtro_estado=TODOS.
     */
    private static function resolverEstadoExterno(Request $request): string
    {
        $estadoInput = $request->input('filtro_estado', null);
        if ($estadoInput === 'TODOS' || $request->boolean('estado_todos')) {
            return '';
        }
        if (in_array($estadoInput, [
            self::ESTADO_ACTIVO,
            self::ESTADO_INACTIVO,
            ArticuloAprobacionAltaSupport::ESTADO_PENDIENTE,
            ArticuloAprobacionAltaSupport::ESTADO_RECHAZADO,
        ], true)) {
            return (string) $estadoInput;
        }

        return self::ESTADO_ACTIVO;
    }

    /**
     * Filtro externo Ferli: canal de venta (default todos).
     * filtro_canal=TODOS | SIN | LOCAL (u otro código de canal activo).
     */
    private static function resolverCanalExterno(Request $request): string
    {
        $canalInput = strtoupper(trim((string) $request->input('filtro_canal', '')));
        if ($canalInput === '' || $canalInput === 'TODOS' || $request->boolean('canal_todos')) {
            return self::CANAL_TODOS;
        }
        if ($canalInput === self::CANAL_SIN) {
            return self::CANAL_SIN;
        }
        if (preg_match('/^[A-Z0-9_-]{1,30}$/', $canalInput) === 1) {
            return $canalInput;
        }

        return self::CANAL_TODOS;
    }

    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        if (self::tieneCriteriosTexto($filtros)) {
            return true;
        }

        if (($filtros['estado'] ?? self::ESTADO_ACTIVO) !== self::ESTADO_ACTIVO) {
            return true;
        }

        if (self::filtroCanalActivo() && ($filtros['canal'] ?? self::CANAL_TODOS) !== self::CANAL_TODOS) {
            return true;
        }

        return false;
    }

    /**
     * Criterios del panel inteligente (sin el filtro externo de estado).
     */
    public static function tieneCriteriosTexto(array $filtros): bool
    {
        if (($filtros['operador'] ?? '') === 'vacio') {
            return true;
        }

        if (($filtros['modo'] ?? '') === self::MODO_QBE && ListadoQbeSupport::tieneCriterios($filtros['qbe'] ?? [])) {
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

        if (($filtros['operador'] ?? 'contiene') !== 'contiene') {
            return true;
        }

        return false;
    }

    /**
     * @return array{modo: string, campo: string, operador: string, valor: string, valor_hasta: string, busqueda: string, estado: string, canal: string, empresa_id: ?int, empresa_scope: string}
     */
    public static function filtrosVacios(): array
    {
        return [
            'modo' => self::MODO_TODOS,
            'campo' => 'descripcion',
            'operador' => 'contiene',
            'valor' => '',
            'valor_hasta' => '',
            'busqueda' => '',
            'estado' => self::ESTADO_ACTIVO,
            'canal' => self::CANAL_TODOS,
            'empresa_id' => null,
            'empresa_scope' => 'una',
            'qbe' => ListadoQbeSupport::vacio(),
            'sort' => [],
            'agrupar' => [],
        ];
    }

    /**
     * @return array<string, int>
     */
    public static function paraQueryStringEmpresa(array $filtros): array
    {
        if (! self::filtroEmpresaActivo()) {
            return [];
        }
        if (($filtros['empresa_scope'] ?? 'una') === 'todas') {
            return ['empresa_todas' => 1];
        }
        if (! empty($filtros['empresa_id'])) {
            return ['empresa_id' => (int) $filtros['empresa_id']];
        }

        return [];
    }

    /**
     * @return array<string, string|int|bool>
     */
    public static function paraQueryString(array $filtros): array
    {
        $params = self::paraQueryStringEmpresa($filtros);
        if (($filtros['modo'] ?? self::MODO_TODOS) !== self::MODO_TODOS) {
            $params['filtro_modo'] = $filtros['modo'];
        }
        if (($filtros['modo'] ?? '') === self::MODO_CAMPO) {
            $params['filtro_campo'] = $filtros['campo'] ?? 'descripcion';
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
        $estado = $filtros['estado'] ?? self::ESTADO_ACTIVO;
        if ($estado === '') {
            $params['filtro_estado'] = 'TODOS';
        } elseif ($estado !== self::ESTADO_ACTIVO) {
            $params['filtro_estado'] = $estado;
        }

        if (self::filtroCanalActivo()) {
            $canal = (string) ($filtros['canal'] ?? self::CANAL_TODOS);
            if ($canal !== self::CANAL_TODOS) {
                $params['filtro_canal'] = $canal;
            }
        }

        if (($filtros['modo'] ?? '') === self::MODO_QBE) {
            $params['filtro_modo'] = self::MODO_QBE;
            $params = array_merge($params, ListadoQbeSupport::paraQueryString(
                ListadoQbeSupport::normalizar(
                    $filtros['qbe'] ?? [],
                    self::camposQbeDisponibles(),
                    static fn (string $op, string $campo): string => self::normalizarOperador($op, $campo)
                )
            ));
        }
        if (($filtros['sort'] ?? []) !== []) {
            $params = array_merge($params, ListadoOrdenamientoSupport::paraQueryString($filtros['sort']));
        }
        if (($filtros['agrupar'] ?? []) !== []) {
            $params = array_merge($params, ListadoAgrupacionSupport::paraQueryString($filtros['agrupar']));
        }

        return $params;
    }

    /**
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    public static function aplicar(Builder $query, array $filtros): void
    {
        if (self::filtroEmpresaActivo() && ! empty($filtros['empresa_id'])) {
            $eid = (int) $filtros['empresa_id'];
            $query->where(function ($q) use ($eid) {
                $q->where('articulo.empresa_id', $eid)
                    ->orWhereNull('articulo.empresa_id');
            });
        }

        $estado = $filtros['estado'] ?? self::ESTADO_ACTIVO;
        if ($estado !== '') {
            $canal = (string) ($filtros['canal'] ?? self::CANAL_TODOS);
            \App\Support\Stock\ArticuloEstadoCanalSupport::aplicarFiltroEstadoListado($query, $estado, $canal);
        }

        self::aplicarCanalExterno($query, $filtros);

        $modo = $filtros['modo'] ?? self::MODO_TODOS;
        if ($modo === self::MODO_QBE && ListadoQbeSupport::tieneCriterios($filtros['qbe'] ?? [])) {
            ListadoQbeSupport::aplicar(
                $query,
                ListadoQbeSupport::normalizar(
                    $filtros['qbe'] ?? [],
                    self::camposQbeDisponibles(),
                    static fn (string $op, string $campo): string => self::normalizarOperador($op, $campo)
                ),
                static function (Builder $q, array $criterio, string $boolean = 'and'): void {
                    self::aplicarEnCampo(
                        $q,
                        (string) ($criterio['campo'] ?? 'descripcion'),
                        (string) ($criterio['op'] ?? 'contiene'),
                        (string) ($criterio['valor'] ?? ''),
                        (string) ($criterio['valor_hasta'] ?? ''),
                        $boolean
                    );
                }
            );

            return;
        }

        $valor = trim((string) ($filtros['valor'] ?? ''));
        if ($valor === '' && ($filtros['operador'] ?? '') !== 'vacio') {
            return;
        }

        $operador = $filtros['operador'] ?? 'contiene';

        if ($modo === self::MODO_CAMPO) {
            self::aplicarEnCampo($query, $filtros['campo'] ?? 'descripcion', $operador, $valor, $filtros['valor_hasta'] ?? '');

            return;
        }

        self::aplicarBusquedaGlobal($query, $operador, $valor);
    }

    /**
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    private static function aplicarCanalExterno(Builder $query, array $filtros): void
    {
        if (! self::filtroCanalActivo()) {
            return;
        }

        $canal = (string) ($filtros['canal'] ?? self::CANAL_TODOS);
        if ($canal === self::CANAL_TODOS) {
            return;
        }

        if ($canal === self::CANAL_SIN) {
            $query->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('articulo_canal')
                    ->whereColumn('articulo_canal.articulo_id', 'articulo.id');
            });

            return;
        }

        $query->whereExists(function ($q) use ($canal) {
            $q->selectRaw('1')
                ->from('articulo_canal')
                ->join('canal', 'canal.id', '=', 'articulo_canal.canal_id')
                ->whereColumn('articulo_canal.articulo_id', 'articulo.id')
                ->where('canal.codigo', $canal)
                ->where('canal.activo', true);
        });
    }

    /**
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    private static function aplicarBusquedaGlobal(Builder $query, string $operador, string $valor): void
    {
        if ($operador === 'vacio') {
            $query->where(function ($q) {
                foreach (['articulo.sku', 'articulo.descripcion'] as $col) {
                    $q->where(function ($w) use ($col) {
                        $w->whereNull($col)->orWhere($col, '');
                    });
                }
            });

            return;
        }

        if ($valor === '') {
            return;
        }

        if (self::terminoPareceCodigo($valor) && in_array($operador, ['contiene', 'empieza', 'termina', 'igual'], true)) {
            self::aplicarBusquedaCodigo($query, $operador, $valor);

            return;
        }

        $id = filter_var($valor, FILTER_VALIDATE_INT);
        $like = self::patronLike($operador, $valor);

        $query->where(function ($q) use ($valor, $like, $id, $operador) {
            if ($id !== false) {
                $q->orWhere('articulo.id', (int) $id);
            }
            $textCols = [
                'articulo.sku',
                'articulo.codigobarra',
                'articulo.descripcion',
                'unidadmedida.nombre',
                'articulo.ubicacionparte',
                'articulo.numeroparte',
                'categoria.nombre',
                'tipoarticulo.nombre',
                'usoarticulo.nombre',
                'articulo.nofactura',
            ];
            if (self::filtroEmpresaActivo()) {
                $textCols[] = 'empresa.nombre';
            }
            foreach ($textCols as $col) {
                // Collation spanish_ci: LIKE ya ignora mayúsculas. LOWER() impedía usar índices y el OR flexible en cada join pasaba de 1 s.
                if (SqlDialectSupport::esPostgres()) {
                    $q->orWhereRaw(self::expresionTextoMinusculas($col).' LIKE ?', [self::normalizarTextoBusqueda($like)]);
                } else {
                    $q->orWhere($col, 'like', $like);
                }
                if ($operador === 'contiene' && $col === 'articulo.descripcion') {
                    CoincidenciaFlexibleTexto::aplicar(
                        $q,
                        $col,
                        $valor,
                        true,
                        CoincidenciaFlexibleTexto::LONGITUD_MINIMA_ARTICULO
                    );
                }
            }
            if ($operador === 'distinto') {
                foreach (array_values(self::TIPOS_IMPUTACION_FILTRO) as $tipoImputacion) {
                    $q->orWhere(function ($sub) use ($tipoImputacion, $operador, $valor) {
                        self::aplicarCuentaImputacion($sub, $tipoImputacion, $operador, $valor);
                    });
                }
            } else {
                self::orWhereCuentaImputacionCualquiera($q, $operador, $valor);
            }
        });
    }

    /**
     * Un solo IN por las tres imputaciones: tres whereHas anidados por artículo
     * recorren articulo_cuentacontable fila por fila en cada búsqueda.
     *
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    private static function orWhereCuentaImputacionCualquiera(Builder $query, string $operador, string $valor): void
    {
        // Resolver cuentas en PHP: el IN anidado hacía que MySQL recorriera
        // articulo_cuentacontable (~200k) aunque ninguna cuenta coincidiera.
        $cuentaIds = (new Articulo_Cuentacontable())->cuentacontables()->getRelated()->newQuery()
            ->where(function ($w) use ($operador, $valor) {
                self::aplicarTexto($w, 'cuentacontable.codigo', $operador, $valor);
                $w->orWhere(function ($nombre) use ($operador, $valor) {
                    self::aplicarTexto($nombre, 'cuentacontable.nombre', $operador, $valor);
                });
            })
            ->pluck('cuentacontable.id')
            ->all();
        if ($cuentaIds === []) {
            return;
        }

        $articuloIds = Articulo_Cuentacontable::query()
            ->whereIn('tipoimputacion', array_values(self::TIPOS_IMPUTACION_FILTRO))
            ->whereIn('cuentacontable_id', $cuentaIds)
            ->distinct()
            ->pluck('articulo_id')
            ->all();
        if ($articuloIds === []) {
            return;
        }

        $query->orWhereIn('articulo.id', $articuloIds);
    }

    private static function usaCoincidenciaFlexibleEnColumna(string $column): bool
    {
        return in_array($column, self::COLUMNAS_COINCIDENCIA_FLEXIBLE, true);
    }

    /**
     * Un SKU o código (MAN0000004323, 203967, LAB6888): sin espacios, con algún dígito.
     * Un texto de descripción («tornillo») no entra y sigue por la búsqueda amplia.
     */
    public static function terminoPareceCodigo(string $valor): bool
    {
        $valor = trim($valor);
        $len = mb_strlen($valor);
        if ($len < 4 || $len > 64 || preg_match('/\s/u', $valor)) {
            return false;
        }

        return preg_match('/^[\p{L}0-9._\-\/]+$/u', $valor) === 1
            && preg_match('/\d/u', $valor) === 1;
    }

    /**
     * Búsqueda de un código contra SKU, barra, parte y descripción.
     * Evita el OR con LOWER() y la coincidencia flexible, que no pueden usar el índice.
     *
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    private static function aplicarBusquedaCodigo(Builder $query, string $operador, string $valor): void
    {
        $columnas = [
            'articulo.sku',
            'articulo.codigobarra',
            'articulo.numeroparte',
            'articulo.skualternativo',
            'articulo.descripcion',
        ];

        $query->where(function ($q) use ($columnas, $operador, $valor) {
            foreach ($columnas as $col) {
                $q->orWhere(function ($inner) use ($col, $operador, $valor) {
                    if ($operador === 'igual') {
                        self::whereCodigoIgual($inner, $col, $valor);

                        return;
                    }
                    self::whereTextoInsensitive($inner, $col, self::patronLike($operador, $valor));
                });
            }
            $id = filter_var($valor, FILTER_VALIDATE_INT);
            if ($id !== false && in_array($operador, ['contiene', 'igual'], true)) {
                $q->orWhere('articulo.id', (int) $id);
            }
        });
    }

    /**
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    private static function whereCodigoIgual(Builder $query, string $column, string $valor): void
    {
        if (! SqlDialectSupport::esPostgres()) {
            $query->where($column, $valor);

            return;
        }

        $query->whereRaw(self::expresionTextoMinusculas($column).' = ?', [self::normalizarTextoBusqueda($valor)]);
    }

    private static function esColumnaCodigo(string $column): bool
    {
        return in_array($column, self::COLUMNAS_CODIGO, true);
    }

    /**
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    private static function aplicarEnCampo(Builder $query, string $campoKey, string $operador, string $valor, string $valorHasta, string $boolean = 'and'): void
    {
        if ($boolean === ListadoQbeSupport::LOGIC_OR) {
            $query->orWhere(function (Builder $q) use ($campoKey, $operador, $valor, $valorHasta) {
                self::aplicarEnCampo($q, $campoKey, $operador, $valor, $valorHasta, ListadoQbeSupport::LOGIC_AND);
            });

            return;
        }

        if (ListadoRelacionCatalogo::aplica(ArticuloListadoColumnas::RECURSO, $campoKey)) {
            ListadoRelacionCatalogo::aplicar(
                $query,
                ArticuloListadoColumnas::RECURSO,
                $campoKey,
                $operador,
                $valor,
                $valorHasta,
                ''
            );

            return;
        }

        $def = self::CAMPOS[$campoKey] ?? self::CAMPOS['descripcion'];
        $type = $def['type'];

        if ($type === 'decimal') {
            ListadoQbeSupport::aplicarDecimal($query, (string) $def['column'], $operador, $valor, $valorHasta);

            return;
        }

        if ($type === 'entero') {
            self::aplicarEntero($query, (string) $def['column'], $operador, $valor, $valorHasta);

            return;
        }

        if ($type === 'fecha') {
            ListadoQbeSupport::aplicarFecha($query, (string) $def['column'], $operador, $valor, $valorHasta);

            return;
        }

        if ($type === 'cuenta_imputacion') {
            $tipoImputacion = self::TIPOS_IMPUTACION_FILTRO[$campoKey] ?? 'VENTAS';
            self::aplicarCuentaImputacion($query, $tipoImputacion, $operador, $valor);

            return;
        }

        self::aplicarTexto($query, (string) $def['column'], $operador, $valor);
    }

    /**
     * Filtra por código o nombre de cuenta contable del tipo de imputación (VENTAS/COMPRAS/GASTOS).
     *
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    public static function aplicarCampoCuenta(Builder $query, string $campoKey, string $operador, string $valor): void
    {
        $tipoImputacion = self::TIPOS_IMPUTACION_FILTRO[$campoKey] ?? '';
        if ($tipoImputacion === '') {
            return;
        }
        self::aplicarCuentaImputacion($query, $tipoImputacion, $operador, $valor);
    }

    private static function aplicarCuentaImputacion(Builder $query, string $tipoImputacion, string $operador, string $valor): void
    {
        if ($operador === 'vacio') {
            $query->whereDoesntHave('articulo_cuentacontables', function ($q) use ($tipoImputacion) {
                $q->where('tipoimputacion', $tipoImputacion)
                    ->whereNotNull('cuentacontable_id')
                    ->where('cuentacontable_id', '>', 0);
            });

            return;
        }

        if ($valor === '') {
            return;
        }

        $query->whereHas('articulo_cuentacontables', function ($q) use ($tipoImputacion, $operador, $valor) {
            $q->where('tipoimputacion', $tipoImputacion)
                ->whereHas('cuentacontables', function ($c) use ($operador, $valor) {
                    if ($operador === 'distinto') {
                        // Ningún campo debe coincidir con el valor.
                        $c->where(function ($w) use ($operador, $valor) {
                            self::aplicarTexto($w, 'cuentacontable.codigo', $operador, $valor);
                        })->where(function ($w) use ($operador, $valor) {
                            self::aplicarTexto($w, 'cuentacontable.nombre', $operador, $valor);
                        });

                        return;
                    }

                    $c->where(function ($w) use ($operador, $valor) {
                        self::aplicarTexto($w, 'cuentacontable.codigo', $operador, $valor);
                        $w->orWhere(function ($nombre) use ($operador, $valor) {
                            self::aplicarTexto($nombre, 'cuentacontable.nombre', $operador, $valor);
                        });
                    });
                });
        });
    }

    /**
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    private static function aplicarTexto(Builder $query, string $column, string $operador, string $valor): void
    {
        if ($operador === 'vacio') {
            $query->where(function ($q) use ($column) {
                $q->whereNull($column)->orWhere($column, '');
            });

            return;
        }
        if ($valor === '') {
            return;
        }
        switch ($operador) {
            case 'empieza':
                self::whereTextoInsensitive($query, $column, self::escapeLike($valor).'%');
                break;
            case 'termina':
                self::whereTextoInsensitive($query, $column, '%'.self::escapeLike($valor));
                break;
            case 'igual':
                self::whereCodigoIgual($query, $column, $valor);
                break;
            case 'distinto':
                $query->whereRaw(self::expresionTextoMinusculas($column).' != ?', [self::normalizarTextoBusqueda($valor)]);
                break;
            case 'contiene':
            default:
                $query->where(function ($q) use ($column, $valor) {
                    self::whereTextoInsensitive($q, $column, '%'.self::escapeLike($valor).'%');
                    if (self::usaCoincidenciaFlexibleEnColumna($column)) {
                        CoincidenciaFlexibleTexto::aplicar(
                            $q,
                            $column,
                            $valor,
                            true,
                            CoincidenciaFlexibleTexto::LONGITUD_MINIMA_ARTICULO
                        );
                    }
                });
                break;
        }
    }

    /**
     * LIKE insensible a mayúsculas (ej. «lab» coincide con SKU «LAB001»).
     *
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    private static function whereTextoInsensitive(Builder $query, string $column, string $patronLike): void
    {
        if (! SqlDialectSupport::esPostgres()) {
            $query->where($column, 'like', $patronLike);

            return;
        }

        $query->whereRaw(self::expresionTextoMinusculas($column).' LIKE ?', [self::normalizarTextoBusqueda($patronLike)]);
    }

    private static function expresionTextoMinusculas(string $column): string
    {
        return SqlDialectSupport::lower($column);
    }

    private static function normalizarTextoBusqueda(string $valor): string
    {
        return mb_strtolower($valor, 'UTF-8');
    }

    /**
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    private static function aplicarEntero(Builder $query, string $column, string $operador, string $valor, string $valorHasta = ''): void
    {
        if (! ListadoOrdenamientoSupport::esColumnaSqlSegura($column)) {
            return;
        }
        $id = filter_var($valor, FILTER_VALIDATE_INT);
        $hasta = filter_var($valorHasta, FILTER_VALIDATE_INT);
        if ($operador === 'entre') {
            if ($id !== false) {
                $query->where($column, '>=', (int) $id);
            }
            if ($hasta !== false) {
                $query->where($column, '<=', (int) $hasta);
            }

            return;
        }
        if ($id === false) {
            return;
        }
        $id = (int) $id;
        match ($operador) {
            'mayor' => $query->where($column, '>', $id),
            'mayor_igual' => $query->where($column, '>=', $id),
            'menor' => $query->where($column, '<', $id),
            'menor_igual' => $query->where($column, '<=', $id),
            default => $query->where($column, '=', $id),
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
        $type = self::CAMPOS[$campoKey]['type'] ?? 'texto';
        $permitidos = match ($type) {
            'entero' => array_keys(self::OPERADORES_ENTERO),
            'decimal' => array_keys(self::OPERADORES_DECIMAL),
            'fecha' => array_keys(self::OPERADORES_FECHA),
            'cuenta_imputacion' => array_keys(self::OPERADORES_TEXTO),
            default => array_keys(self::OPERADORES_TEXTO),
        };

        if (in_array($operador, $permitidos, true)) {
            return $operador;
        }

        return $permitidos[0] ?? 'contiene';
    }

    /**
     * @return array<string, string>
     */
    public static function operadoresParaCampo(string $campoKey): array
    {
        $type = self::CAMPOS[$campoKey]['type'] ?? 'texto';

        return match ($type) {
            'entero' => self::OPERADORES_ENTERO,
            'decimal' => self::OPERADORES_DECIMAL,
            'fecha' => self::OPERADORES_FECHA,
            'cuenta_imputacion' => self::OPERADORES_TEXTO,
            default => self::OPERADORES_TEXTO,
        };
    }

    /**
     * Campos del QBE. Las cuentas se ofrecen como texto (código o nombre) para el operador de pantalla.
     *
     * @return array<string, array{column: string, type: string, label: string}>
     */
    public static function camposQbeDisponibles(): array
    {
        $out = self::CAMPOS;
        if (! self::filtroEmpresaActivo()) {
            unset($out['empresa']);
        }
        foreach ($out as $key => $meta) {
            if (($meta['type'] ?? '') === 'cuenta_imputacion') {
                $out[$key]['type'] = 'texto';
            }
        }

        return $out;
    }

    /**
     * @return array<string, array{column: string, type: string, label: string, attr: string}>
     */
    public static function camposOrdenables(): array
    {
        $out = [];
        foreach (self::CAMPOS as $key => $meta) {
            if (($meta['type'] ?? '') === 'cuenta_imputacion') {
                $out[$key] = [
                    'column' => ArticuloListadoCuentasSupport::columnaSql($key),
                    'type' => 'texto',
                    'label' => $meta['label'],
                    'attr' => $key,
                ];

                continue;
            }
            if ($key === 'empresa' && ! self::filtroEmpresaActivo()) {
                continue;
            }
            $out[$key] = [
                'column' => $meta['column'],
                'type' => $meta['type'],
                'label' => $meta['label'],
                'attr' => $key,
            ];
        }

        return $out;
    }

    /**
     * @param  Builder<\App\Models\Stock\Articulo>  $query
     */
    public static function aplicarOrden(Builder $query, array $filtros): void
    {
        $campos = self::camposOrdenables();
        $sort = ListadoOrdenamientoSupport::normalizar($filtros['sort'] ?? [], $campos);
        $agrupar = ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
        if ($agrupar !== []) {
            ListadoAgrupacionSupport::aplicarOrdenPrefijo($query, $agrupar, $campos);
        }
        if ($sort !== []) {
            ListadoOrdenamientoSupport::aplicar($query, $sort, $campos, [
                'campo' => 'sku',
                'dir' => ListadoOrdenamientoSupport::DIR_ASC,
            ]);

            return;
        }
        $query->orderBy('articulo.sku', 'asc');
    }

    /**
     * Empresa, canal y estado de la pantalla mandan sobre la vista guardada.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $desdeVista
     * @return array<string, mixed>
     */
    public static function fusionarDesdeVista(array $base, array $desdeVista): array
    {
        $externos = [
            'estado' => $base['estado'] ?? self::ESTADO_ACTIVO,
            'canal' => $base['canal'] ?? self::CANAL_TODOS,
            'empresa_id' => $base['empresa_id'] ?? null,
            'empresa_scope' => $base['empresa_scope'] ?? 'una',
        ];

        $qbeExplicito = ! empty($base['_qbe_explicito']);
        unset($base['_qbe_explicito']);

        if ($qbeExplicito || self::tieneCriteriosTexto($base) || ($base['sort'] ?? []) !== [] || ($base['agrupar'] ?? []) !== []) {
            if (($base['sort'] ?? []) === [] && ! empty($desdeVista['sort']) && is_array($desdeVista['sort'])) {
                $base['sort'] = $desdeVista['sort'];
            }
            if (($base['agrupar'] ?? []) === [] && ! empty($desdeVista['agrupar']) && is_array($desdeVista['agrupar'])) {
                $base['agrupar'] = $desdeVista['agrupar'];
            }

            return array_merge($base, $externos);
        }

        $qbe = ListadoQbeSupport::normalizar(
            $desdeVista['qbe'] ?? [],
            self::camposQbeDisponibles(),
            static fn (string $op, string $campo): string => self::normalizarOperador($op, $campo)
        );
        $modo = (string) ($desdeVista['modo'] ?? self::MODO_TODOS);
        if (ListadoQbeSupport::tieneCriterios($qbe)) {
            $modo = self::MODO_QBE;
        }

        return array_merge($base, $externos, [
            'modo' => $modo,
            'qbe' => $qbe,
            'sort' => is_array($desdeVista['sort'] ?? null) ? $desdeVista['sort'] : ($base['sort'] ?? []),
            'agrupar' => is_array($desdeVista['agrupar'] ?? null) ? $desdeVista['agrupar'] : ($base['agrupar'] ?? []),
        ]);
    }
}
