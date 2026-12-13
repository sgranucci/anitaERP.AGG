<?php

namespace App\Http\Controllers\Ventas\FacturacionLocal;

use App\Http\Controllers\Controller;
use App\Http\Requests\ValidacionRemitoInternoPos;
use App\Models\Stock\Articulo;
use App\Models\Stock\Color;
use App\Models\Stock\Numeracion;
use App\Models\Stock\Talle;
use App\Models\Ventas\LocalVenta;
use Illuminate\Support\Collection;
use App\Services\Ventas\FacturacionLocal\RemitoInternoService;
use App\Services\Ventas\FacturacionLocal\StockLocalConsultaService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\FacturacionLocal\ArticuloCanalSupport;
use App\Support\Stock\ArticuloCombinacionFotoSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalMedioPresentacionSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalPrecioArticuloSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalRexUsoCuentacajaSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalUsoCuentacajaSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalVarianteArticuloSupport;
use App\Support\Ventas\FacturacionLocal\LocalVentaAsignacionSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoNumeracionSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Remitos internos con UX estilo POS (opción nueva / prueba).
 * Reutiliza RemitoInternoService (stock RINT + cobro REX).
 */
class RemitoInternoPosController extends Controller
{
    public function __construct(
        private readonly RemitoInternoService $service,
        private readonly StockLocalConsultaService $stockConsultaService,
    ) {
    }

    public function index(Request $request)
    {
        $this->assertFerli();
        $this->assertPuedeUsar();

        $locales = LocalVentaAsignacionSupport::localesParaUsuario();
        $localId = (int) $request->input('local_id', 0);
        if ($localId > 0 && $locales->contains('id', $localId)) {
            session(['facturacion_local.local_id' => $localId]);
        } else {
            $localId = (int) session('facturacion_local.local_id', $locales->first()?->id ?? 0);
        }
        if ($localId > 0 && ! $locales->contains('id', $localId)) {
            $localId = (int) ($locales->first()?->id ?? 0);
            session(['facturacion_local.local_id' => $localId]);
        }

        $tipo = RemitoInternoTiposSupport::normalizar((string) $request->input('tipo', RemitoInternoTiposSupport::RIN));
        if ($request->filled('tipo')) {
            session(['facturacion_local.remito_tipo' => $tipo]);
        } else {
            $tipo = RemitoInternoTiposSupport::normalizar(
                (string) session('facturacion_local.remito_tipo', RemitoInternoTiposSupport::RIN)
            );
        }

        $local = $localId > 0
            ? LocalVenta::query()->with([
                'cuentacajas',
                'puntoventa:id,codigo,nombre',
                'deposito:id,codigo,nombre',
                'listaprecio:id,codigo,nombre',
            ])->find($localId)
            : null;

        $empresaIdPos = (int) ($local?->empresa_id ?? 0);
        $usocuentacajaLocalId = FacturacionLocalUsoCuentacajaSupport::resolverId() ?? 0;
        $usocuentacajaRexId = FacturacionLocalRexUsoCuentacajaSupport::resolverId() ?? 0;

        // REX: medios del local con tema permitido (efectivo/fondo fijo, transferencias, LISTO),
        // unidos a las del uso REX por si faltan en el pivot.
        $idsLocal = ($local?->cuentacajas ?? collect())->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $cuentasRexUso = FacturacionLocalRexUsoCuentacajaSupport::cuentas(
            $empresaIdPos > 0 ? $empresaIdPos : null,
            $idsLocal !== [] ? $idsLocal : null
        );
        if ($cuentasRexUso->isEmpty() && $local) {
            $efectivoId = (int) ($local->cuentacaja_efectivo_id ?? 0);
            if ($efectivoId > 0) {
                $cuentasRexUso = FacturacionLocalRexUsoCuentacajaSupport::cuentas(
                    $empresaIdPos > 0 ? $empresaIdPos : null,
                    null
                )->filter(static fn ($c) => (int) $c->id === $efectivoId)->values();
            }
        }
        $porId = [];
        foreach (($local?->cuentacajas ?? collect())->concat($cuentasRexUso) as $c) {
            if (! (bool) ($c->operativa ?? true)) {
                continue;
            }
            $presentacion = FacturacionLocalMedioPresentacionSupport::presentacion(
                (string) $c->nombre,
                (string) $c->codigo,
                (bool) ($c->es_tarjeta ?? false)
            );
            if (! FacturacionLocalRexUsoCuentacajaSupport::esTemaPosPermitido((string) ($presentacion['tema'] ?? ''))) {
                continue;
            }
            $porId[(int) $c->id] = [
                'id' => (int) $c->id,
                'codigo' => (string) $c->codigo,
                'nombre' => (string) $c->nombre,
                'icono' => $presentacion['icono'],
                'icono_color' => $presentacion['icono_color'],
                'tema' => $presentacion['tema'],
                'etiqueta_boton' => $presentacion['etiqueta'],
                'pide_cupon' => $presentacion['pide_cupon'],
                'es_tarjeta' => (bool) ($c->es_tarjeta ?? false),
            ];
        }
        $cuentasPos = array_values($porId);
        usort($cuentasPos, static function (array $a, array $b): int {
            $ordenTema = ['efectivo' => 1, 'transfer' => 2, 'listo' => 3];
            $oa = $ordenTema[$a['tema'] ?? ''] ?? 9;
            $ob = $ordenTema[$b['tema'] ?? ''] ?? 9;
            if ($oa !== $ob) {
                return $oa <=> $ob;
            }

            return strcmp((string) ($a['codigo'] ?? ''), (string) ($b['codigo'] ?? ''));
        });

        $efectivoRex = null;
        foreach ($cuentasPos as $cuentaPos) {
            if (($cuentaPos['tema'] ?? '') === 'efectivo') {
                $efectivoRex = $cuentaPos;
                break;
            }
        }
        if ($efectivoRex === null) {
            $efectivoRex = $cuentasPos[0] ?? null;
        }
        if ($efectivoRex === null && $local) {
            $efectivoIdLocal = (int) ($local->cuentacaja_efectivo_id ?? 0);
            if ($efectivoIdLocal > 0) {
                $efectivoRex = [
                    'id' => $efectivoIdLocal,
                    'codigo' => '',
                    'nombre' => 'Efectivo',
                    'tema' => 'efectivo',
                    'etiqueta_boton' => 'Efectivo',
                ];
            }
        }

        $contextoPos = $this->armarContexto($local, $tipo);

        return view('ventas.facturacion_local.remito_interno_pos.index', [
            'locales' => $locales,
            'local' => $local,
            'tipo' => $tipo,
            'tiposRemito' => RemitoInternoTiposSupport::opcionesSelect(),
            'cuentasPos' => $cuentasPos,
            'efectivoRex' => $efectivoRex,
            'usocuentacajaLocalId' => $usocuentacajaLocalId,
            'usocuentacajaRexId' => $usocuentacajaRexId,
            'empresaIdPos' => $empresaIdPos,
            'contextoPos' => $contextoPos,
        ]);
    }

    public function apiContexto(Request $request)
    {
        $this->assertFerli();
        $this->assertPuedeConsultar();

        $local = $this->localOperable($request);
        if (! $local) {
            return response()->json(['ok' => false, 'error' => 'Local no habilitado para este usuario.'], 403);
        }

        $tipo = RemitoInternoTiposSupport::normalizar((string) $request->input('tipo', RemitoInternoTiposSupport::RIN));

        return response()->json([
            'ok' => true,
            'contexto' => $this->armarContexto($local, $tipo),
        ]);
    }

    public function apiBuscarArticulo(Request $request)
    {
        $this->assertFerli();
        $this->assertPuedeConsultar();

        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $query = Articulo::query()
            ->select(['id', 'sku', 'descripcion', 'maneja_stock_color_talle', 'nofactura'])
            ->where(function ($w) use ($q) {
                $w->where('sku', 'like', '%'.$q.'%')
                    ->orWhere('descripcion', 'like', '%'.$q.'%');
            });
        ArticuloCanalSupport::scopeArticulosPosLocal($query);
        $rows = $query->orderBy('sku')->limit(30)->get()->map(function (Articulo $a) {
            return [
                'id' => (int) $a->id,
                'sku' => (string) $a->sku,
                'descripcion' => (string) $a->descripcion,
                'modo_variante' => FacturacionLocalVarianteArticuloSupport::modo($a),
            ];
        });

        return response()->json(['data' => $rows]);
    }

    public function apiVariantesArticulo(Request $request, int $articuloId)
    {
        $this->assertFerli();
        $this->assertPuedeConsultar();

        $articulo = Articulo::query()->with('lineas')->findOrFail($articuloId);
        $modo = FacturacionLocalVarianteArticuloSupport::modo($articulo);
        if ($modo === FacturacionLocalVarianteArticuloSupport::MODO_SIN_VARIANTE) {
            return response()->json([
                'modo' => $modo,
                'talles' => [],
                'colores' => [],
                'combinaciones' => [],
                'stock' => ['ok' => false, 'por_combinacion' => [], 'por_talle' => []],
            ]);
        }

        $talles = $this->tallesDeNumeracionArticulo($articulo);
        $payload = [
            'modo' => $modo,
            'talles' => $talles->values()->all(),
            'numeracion' => $this->numeracionResumenArticulo($articulo),
            'colores' => [],
            'combinaciones' => [],
        ];
        if ($modo === FacturacionLocalVarianteArticuloSupport::MODO_COLOR_TALLE) {
            $payload['colores'] = Color::query()->orderBy('nombre')->limit(500)->get(['id', 'nombre', 'codigo']);
        } else {
            $sku = (string) ($articulo->sku ?? '');
            $payload['combinaciones'] = FacturacionLocalVarianteArticuloSupport::queryCombinacionesActivas($articuloId)
                ->get(['id', 'codigo', 'nombre', 'observacion', 'estado', 'foto'])
                ->map(static function ($c) use ($sku) {
                    return [
                        'id' => (int) $c->id,
                        'codigo' => (string) ($c->codigo ?? ''),
                        'nombre' => (string) ($c->nombre ?? ''),
                        'observacion' => (string) ($c->observacion ?? ''),
                        'estado' => (string) ($c->estado ?? ''),
                        'foto_url' => ArticuloCombinacionFotoSupport::urlPublica(
                            $c->foto !== null ? (string) $c->foto : null,
                            $sku,
                            $c->codigo !== null ? (string) $c->codigo : null
                        ),
                    ];
                })
                ->values();
        }

        $payload['stock'] = $this->stockVariantesParaLocal($request, $articulo, $payload['combinaciones'] ?? [], $talles);

        // Marca stock_total en cada combinación (para ordenar/badge en UI con fotos).
        if (($payload['combinaciones'] ?? null) instanceof \Illuminate\Support\Collection
            || is_array($payload['combinaciones'] ?? null)
        ) {
            $porComb = $payload['stock']['por_combinacion'] ?? [];
            $payload['combinaciones'] = collect($payload['combinaciones'])->map(static function ($c) use ($porComb) {
                $arr = is_array($c) ? $c : (array) $c;
                $id = (string) ((int) ($arr['id'] ?? 0));
                $arr['stock_total'] = (float) ($porComb[$id]['total'] ?? 0);
                $arr['stock_talles'] = $porComb[$id]['talles'] ?? [];

                return $arr;
            })->values()->all();
        }

        return response()->json($payload);
    }

    /**
     * Talles de la numeración del zapato (desde/hasta de la línea), no todo el catálogo.
     *
     * @return Collection<int, array{id:int,nombre:string,codigo:string}>
     */
    private function tallesDeNumeracionArticulo(Articulo $articulo): Collection
    {
        $todos = Talle::query()->orderBy('nombre')->get(['id', 'nombre', 'codigo']);
        $rango = $this->rangoNumeracionArticulo($articulo);
        if ($rango === null) {
            return $todos->map(static fn (Talle $t) => [
                'id' => (int) $t->id,
                'nombre' => (string) ($t->nombre ?? ''),
                'codigo' => (string) ($t->codigo ?? ''),
            ]);
        }
        [$desde, $hasta] = $rango;

        return $todos
            ->filter(function (Talle $t) use ($desde, $hasta) {
                $n = $this->numeroTalle($t->nombre ?? null, $t->codigo ?? null);
                if ($n === null) {
                    return false;
                }

                return $n >= $desde && $n <= $hasta;
            })
            ->map(static fn (Talle $t) => [
                'id' => (int) $t->id,
                'nombre' => (string) ($t->nombre ?? ''),
                'codigo' => (string) ($t->codigo ?? ''),
            ])
            ->values();
    }

    /**
     * @return array{0:int,1:int}|null
     */
    private function rangoNumeracionArticulo(Articulo $articulo): ?array
    {
        $numeracionId = (int) ($articulo->lineas?->numeracion_id ?: 0);
        if ($numeracionId <= 0) {
            return null;
        }
        $numer = Numeracion::query()->find($numeracionId);
        if (! $numer) {
            return null;
        }
        $desde = (int) ($numer->desde_nro ?? 0);
        $hasta = (int) ($numer->hasta_nro ?? 0);
        if ($desde <= 0 || $hasta < $desde || ($hasta - $desde) > 80) {
            return null;
        }

        return [$desde, $hasta];
    }

    /**
     * @return array{id:int,nombre:string,desde:int,hasta:int}|null
     */
    private function numeracionResumenArticulo(Articulo $articulo): ?array
    {
        $numeracionId = (int) ($articulo->lineas?->numeracion_id ?: 0);
        if ($numeracionId <= 0) {
            return null;
        }
        $numer = Numeracion::query()->find($numeracionId);
        if (! $numer) {
            return null;
        }
        $desde = (int) ($numer->desde_nro ?? 0);
        $hasta = (int) ($numer->hasta_nro ?? 0);
        if ($desde <= 0 || $hasta < $desde) {
            return null;
        }

        return [
            'id' => (int) $numer->id,
            'nombre' => (string) ($numer->nombre ?? ''),
            'desde' => $desde,
            'hasta' => $hasta,
        ];
    }

    private function numeroTalle(mixed $nombre, mixed $codigo): ?int
    {
        foreach ([$nombre, $codigo] as $raw) {
            $s = trim((string) $raw);
            if ($s === '') {
                continue;
            }
            if (ctype_digit($s)) {
                return (int) $s;
            }
            if (is_numeric($s) && (float) $s == (int) $s) {
                return (int) $s;
            }
        }

        return null;
    }

    /**
     * Stock del depósito del local: total por combinación + curva de talles.
     *
     * @param  \Illuminate\Support\Collection|list<array<string, mixed>>  $combinaciones
     * @param  \Illuminate\Support\Collection|list<\App\Models\Stock\Talle>|list<array<string, mixed>>  $talles
     * @return array{
     *   ok:bool,
     *   deposito:?array{id:int,codigo:string,nombre:string},
     *   saldo_total:float,
     *   por_combinacion:array<string, array{total:float, talles:array<string, float>}>,
     *   por_talle:array<string, float>
     * }
     */
    private function stockVariantesParaLocal(Request $request, Articulo $articulo, $combinaciones, $talles): array
    {
        $vacio = [
            'ok' => false,
            'deposito' => null,
            'saldo_total' => 0.0,
            'por_combinacion' => [],
            'por_talle' => [],
        ];

        $local = $this->localOperable($request);
        if (! $local) {
            return $vacio;
        }
        $depositoId = (int) ($local->deposito_id ?: 0);
        if ($depositoId <= 0) {
            return $vacio;
        }

        $resultado = $this->stockConsultaService->consultarStockLocal(
            $local,
            (string) $articulo->id,
            depositoId: $depositoId
        );
        if (! ($resultado['ok'] ?? false)) {
            return array_merge($vacio, [
                'deposito' => $resultado['deposito'] ?? [
                    'id' => $depositoId,
                    'codigo' => '',
                    'nombre' => '',
                ],
            ]);
        }

        /** @var array<string, array{total:float, talles:array<string, float>}> $porCombCodigo */
        $porCombCodigo = [];
        /** @var array<string, float> $porTalleClave */
        $porTalleClave = [];

        foreach ($resultado['filas'] ?? [] as $fila) {
            $combCodigo = trim((string) ($fila['color'] ?? ''));
            $cantidades = $fila['cantidades'] ?? [];
            if (! is_array($cantidades)) {
                continue;
            }
            $totalFila = (float) ($fila['total'] ?? 0);
            if ($combCodigo !== '') {
                if (! isset($porCombCodigo[$combCodigo])) {
                    $porCombCodigo[$combCodigo] = ['total' => 0.0, 'talles' => []];
                }
                $porCombCodigo[$combCodigo]['total'] += $totalFila;
                foreach ($cantidades as $medida => $cant) {
                    $k = (string) $medida;
                    $porCombCodigo[$combCodigo]['talles'][$k] = ($porCombCodigo[$combCodigo]['talles'][$k] ?? 0.0) + (float) $cant;
                    $porTalleClave[$k] = ($porTalleClave[$k] ?? 0.0) + (float) $cant;
                }
            } else {
                foreach ($cantidades as $medida => $cant) {
                    $k = (string) $medida;
                    $porTalleClave[$k] = ($porTalleClave[$k] ?? 0.0) + (float) $cant;
                }
            }
        }

        // Enriquecer combinaciones con stock (por código) y mapa id → stock.
        $porCombId = [];
        foreach ($combinaciones as $c) {
            $arr = is_array($c) ? $c : (array) $c;
            $codigo = trim((string) ($arr['codigo'] ?? ''));
            $id = (int) ($arr['id'] ?? 0);
            $stock = $porCombCodigo[$codigo] ?? ['total' => 0.0, 'talles' => []];
            if ($id > 0) {
                $porCombId[(string) $id] = $stock;
            }
        }

        // Mapa talle_id → stock (match por código/nombre/medida).
        $porTalleId = [];
        foreach ($talles as $t) {
            $tid = (int) (is_object($t) ? ($t->id ?? 0) : ($t['id'] ?? 0));
            $codigo = trim((string) (is_object($t) ? ($t->codigo ?? '') : ($t['codigo'] ?? '')));
            $nombre = trim((string) (is_object($t) ? ($t->nombre ?? '') : ($t['nombre'] ?? '')));
            $stock = 0.0;
            foreach ([$codigo, $nombre, ltrim($codigo, '0'), ltrim($nombre, '0')] as $clave) {
                if ($clave !== '' && isset($porTalleClave[$clave])) {
                    $stock = (float) $porTalleClave[$clave];
                    break;
                }
            }
            if ($tid > 0) {
                $porTalleId[(string) $tid] = $stock;
            }
        }

        return [
            'ok' => true,
            'deposito' => $resultado['deposito'] ?? null,
            'saldo_total' => (float) ($resultado['saldo_total'] ?? 0),
            'por_combinacion' => $porCombId !== [] ? $porCombId : $porCombCodigo,
            'por_talle' => $porTalleId !== [] ? $porTalleId : $porTalleClave,
            'medidas' => $resultado['medidas'] ?? [],
        ];
    }

    public function apiPrecio(Request $request)
    {
        $this->assertFerli();
        $this->assertPuedeConsultar();

        $local = $this->localOperable($request);
        if (! $local) {
            return response()->json(['ok' => false, 'error' => 'Local no habilitado para este usuario.'], 403);
        }

        return response()->json(array_merge(
            ['ok' => true],
            FacturacionLocalPrecioArticuloSupport::paraLocal(
                (int) $local->id,
                (int) $request->input('articulo_id'),
                (int) $request->input('combinacion_id', 0),
                (int) $request->input('talle_id', 0),
                $request->input('fecha') ? (string) $request->input('fecha') : null,
            )
        ));
    }

    public function apiEmitir(ValidacionRemitoInternoPos $request)
    {
        $this->assertFerli();
        $this->assertPuedeUsar();

        $local = $this->localOperable($request);
        if (! $local) {
            return response()->json(['ok' => false, 'error' => 'Local no habilitado para este usuario.'], 403);
        }

        $data = $request->validated();
        $data['local_venta_id'] = (int) $local->id;
        $data['fecha'] = $data['fecha'] ?? now()->toDateString();
        $tipo = RemitoInternoTiposSupport::normalizar((string) ($data['tipo'] ?? RemitoInternoTiposSupport::RIN));
        $data['tipo'] = $tipo;

        $lineas = $request->lineasNormalizadas();
        if ($lineas === []) {
            return response()->json(['ok' => false, 'error' => 'Agregá al menos un artículo.'], 422);
        }

        try {
            $medios = [];
            if ($tipo === RemitoInternoTiposSupport::REX) {
                $medios = $request->mediosNormalizados();
                if ($medios === []) {
                    // Sin medios en pantalla: efectivo del local (fondo fijo), como antes.
                    $medios = $this->mediosEfectivoRexAutomaticos($local, $lineas);
                }
            }
            $remito = $this->service->emitir($data, $lineas, $medios);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (UniqueConstraintViolationException $e) {
            return response()->json([
                'ok' => false,
                'error' => 'No se pudo asignar el número de remito. Reintentá; si persiste, avisá a sistemas.',
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'error' => 'Error al emitir: '.$e->getMessage()], 500);
        }

        $pdfUrl = '';
        if (can('pdf-remito-interno-facturacion-local', false)) {
            $pdfUrl = route('pdf_remito_interno', $remito->id);
        }

        $mensaje = $tipo === RemitoInternoTiposSupport::REX
            ? 'REX Nº '.$remito->numero.' confirmado.'
            : 'RIN Nº '.$remito->numero.' confirmado.';

        return response()->json([
            'ok' => true,
            'mensaje' => $mensaje,
            'remito_id' => (int) $remito->id,
            'numero' => (int) $remito->numero,
            'tipo' => $tipo,
            'pdf_url' => $pdfUrl,
            'contexto' => $this->armarContexto($local->fresh([
                'puntoventa:id,codigo,nombre',
                'deposito:id,codigo,nombre',
                'listaprecio:id,codigo,nombre',
            ]), $tipo),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function armarContexto(?LocalVenta $local, string $tipo): array
    {
        $tipo = RemitoInternoTiposSupport::normalizar($tipo);
        $vacio = [
            'puntoventa_codigo' => '',
            'puntoventa_nombre' => '',
            'deposito_codigo' => '',
            'deposito_nombre' => '',
            'listaprecio_codigo' => '',
            'listaprecio_nombre' => '',
            'proxima_etiqueta' => '—',
            'proxima_numero' => 0,
            'tipo' => $tipo,
            'tipo_etiqueta' => RemitoInternoTiposSupport::etiqueta($tipo),
        ];

        if (! $local) {
            return $vacio;
        }

        $local->loadMissing([
            'puntoventa:id,codigo,nombre',
            'deposito:id,codigo,nombre',
            'listaprecio:id,codigo,nombre',
        ]);

        $pv = $local->puntoventaDefault() ?? $local->puntoventa;
        $dep = $local->deposito;
        $lista = $local->listaprecio;
        $prox = RemitoInternoNumeracionSupport::consultarProximo($local, $tipo);

        return [
            'puntoventa_codigo' => (string) ($pv->codigo ?? ''),
            'puntoventa_nombre' => (string) ($pv->nombre ?? ''),
            'deposito_codigo' => (string) ($dep->codigo ?? ''),
            'deposito_nombre' => (string) ($dep->nombre ?? ''),
            'listaprecio_codigo' => (string) ($lista->codigo ?? ''),
            'listaprecio_nombre' => (string) ($lista->nombre ?? ''),
            'proxima_etiqueta' => (string) ($prox['etiqueta'] ?? '—'),
            'proxima_numero' => (int) ($prox['proximo'] ?? 0),
            'tipo' => $tipo,
            'tipo_etiqueta' => RemitoInternoTiposSupport::etiqueta($tipo),
        ];
    }

    /**
     * Fallback REX: cuenta efectivo del uso REX × total neto de líneas (con descuentos).
     *
     * @param  list<array<string, mixed>>  $lineas
     * @return list<array<string, mixed>>
     */
    private function mediosEfectivoRexAutomaticos(LocalVenta $local, array $lineas): array
    {
        $total = 0.0;
        foreach ($lineas as $linea) {
            $cantidad = (float) ($linea['cantidad'] ?? 0);
            $precio = (float) ($linea['precio'] ?? 0);
            $dto = (float) ($linea['descuento'] ?? 0);
            $dtoImp = abs((float) ($linea['descuento_importe'] ?? 0));
            $bruto = round(abs($cantidad) * $precio * (1 - $dto / 100), 2);
            $neto = $dtoImp > 0.00001 ? max(0.0, round($bruto - $dtoImp, 2)) : $bruto;
            $total += $cantidad < 0 ? -$neto : $neto;
        }
        $total = round($total, 2);
        if ($total <= 0.009) {
            // Cambio equivalente / neto 0: sin cobro automático.
            return [];
        }

        $cuentaId = $this->resolverCuentaEfectivoRexId($local);
        if ($cuentaId <= 0) {
            throw new InvalidArgumentException(
                'No hay cuenta de efectivo con uso REX para este local. Asigná el uso REX a la cuenta de efectivo.'
            );
        }

        return [[
            'id' => null,
            'cuentacaja_id' => $cuentaId,
            'moneda_id' => 1,
            'monto' => $total,
            'cotizacion' => 1.0,
            'observacion' => 'Cobro automático efectivo REX',
        ]];
    }

    private function resolverCuentaEfectivoRexId(LocalVenta $local): int
    {
        $empresaId = (int) ($local->empresa_id ?? 0);
        $local->loadMissing('cuentacajas:id');
        $idsLocal = $local->cuentacajas->pluck('id')->map(static fn ($id) => (int) $id)->all();

        $cuentas = FacturacionLocalRexUsoCuentacajaSupport::cuentas(
            $empresaId > 0 ? $empresaId : null,
            $idsLocal !== [] ? $idsLocal : null
        );
        if ($cuentas->isEmpty()) {
            $cuentas = FacturacionLocalRexUsoCuentacajaSupport::cuentas(
                $empresaId > 0 ? $empresaId : null,
                null
            );
            $efectivoId = (int) ($local->cuentacaja_efectivo_id ?? 0);
            if ($efectivoId > 0) {
                $cuentas = $cuentas->filter(static fn ($c) => (int) $c->id === $efectivoId)->values();
            }
        }

        $primera = $cuentas->first();
        if ($primera) {
            return (int) $primera->id;
        }

        return (int) ($local->cuentacaja_efectivo_id ?? 0);
    }

    private function localOperable(Request $request): ?LocalVenta
    {
        $localId = (int) $request->input('local_id', $request->input('local_venta_id', 0));
        if ($localId <= 0 || ! LocalVentaAsignacionSupport::puedeOperarLocal($localId)) {
            return null;
        }

        return LocalVenta::query()->find($localId);
    }

    private function assertFerli(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            abort(404);
        }
    }

    private function assertPuedeUsar(): void
    {
        if (
            can('usar-remito-interno-pos-facturacion-local', false)
            || can('crear-remito-interno-facturacion-local', false)
        ) {
            return;
        }
        can('usar-remito-interno-pos-facturacion-local');
    }

    private function assertPuedeConsultar(): void
    {
        if (
            can('usar-remito-interno-pos-facturacion-local', false)
            || can('crear-remito-interno-facturacion-local', false)
            || can('actualizar-remito-interno-facturacion-local', false)
            || can('ver-remito-interno-facturacion-local', false)
        ) {
            return;
        }
        can('usar-remito-interno-pos-facturacion-local');
    }
}
