<?php

namespace App\Services\Ventas\FacturacionLocal;

use App\Models\Stock\Articulo;
use App\Models\Stock\Tipotransaccion_Stock;
use App\Models\Ventas\LocalVenta;
use App\Models\Ventas\RemitoInterno;
use App\Models\Ventas\RemitoInternoLinea;
use App\Services\Stock\MovimientoStockService;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalVarianteArticuloSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoEstadosSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoListadoFiltros;
use App\Support\Ventas\FacturacionLocal\RemitoInternoNumeracionSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoStockSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
use App\Support\Ventas\RemitoPdfAgrupacionFerliSupport;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use InvalidArgumentException;

/**
 * Remitos internos de locales (Facturación Local Ferli).
 * Confirmar genera un único movimiento de stock (salida RINT).
 * REX además materializa cobro en caja (sin venta ni contabilidad).
 */
class RemitoInternoService
{
    public function __construct(
        private readonly MovimientoStockService $movimientoStockService,
        private readonly RemitoInternoCobroService $cobroService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return LengthAwarePaginator|Collection
     */
    public function leeListado(array $filtros, bool $paginar = true)
    {
        $query = RemitoInterno::query()
            ->select('remito_interno.*')
            ->leftJoin('local_venta', 'local_venta.id', '=', 'remito_interno.local_venta_id')
            ->with([
                'localVenta:id,codigo,nombre',
                'deposito:id,codigo,nombre',
                'empresa:id,nombre',
                'lineas' => static fn ($q) => $q->orderBy('orden'),
                'lineas.articulo:id,sku,descripcion',
                'medios' => static fn ($q) => $q->orderBy('orden'),
                'medios.cuentacaja:id,codigo,nombre',
                'movimientoStock:id,created_at',
                'cajaMovimiento:id,caja_movimiento_revertido_por_id',
            ])
            // Cada tipo (RIN/REX) y local tiene su propia serie de número: ordenar solo
            // por numero esconde los REX (1..N) detrás de los RIN de Lugano (6000+).
            ->orderByDesc('remito_interno.fecha')
            ->orderByDesc('remito_interno.id');

        RemitoInternoListadoFiltros::aplicar($query, $filtros);

        $resultado = $paginar ? $query->paginate(10) : $query->get();
        foreach ($resultado as $row) {
            $row->nombreempresa = $row->empresa->nombre ?? '';
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lineas
     * @param  list<array<string, mixed>>  $medios
     */
    public function crear(array $data, array $lineas, array $medios = []): RemitoInterno
    {
        return DB::transaction(function () use ($data, $lineas, $medios) {
            $local = LocalVenta::query()
                ->with(['puntoventa', 'puntoventas'])
                ->findOrFail((int) $data['local_venta_id']);
            $depositoId = (int) ($local->deposito_id ?: 0);
            if ($depositoId <= 0) {
                throw new InvalidArgumentException('El local no tiene depósito asignado.');
            }

            $tipo = RemitoInternoTiposSupport::normalizar($data['tipo'] ?? RemitoInternoTiposSupport::RIN);

            $remito = RemitoInterno::query()->create([
                'numero' => RemitoInternoNumeracionSupport::reservarSiguiente($local, $tipo),
                'tipo' => $tipo,
                'fecha' => $data['fecha'],
                'local_venta_id' => (int) $local->id,
                'empresa_id' => (int) ($local->empresa_id ?: 0) ?: null,
                'deposito_id' => $depositoId,
                'usuario_id' => (int) (Auth::id() ?: 0),
                'estado' => RemitoInternoEstadosSupport::BORRADOR,
                'destinatario' => $data['destinatario'] ?? null,
                'leyenda' => $data['leyenda'] ?? null,
                'observacion' => $data['observacion'] ?? null,
                'total' => 0,
            ]);

            $this->sincronizarLineas($remito, $lineas, $tipo);
            $this->cobroService->sincronizarMedios($remito->fresh(), $medios);

            return $remito->fresh([
                'lineas.articulo', 'lineas.combinacion', 'lineas.talle',
                'medios.cuentacaja', 'localVenta', 'deposito',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lineas
     * @param  list<array<string, mixed>>  $medios
     */
    public function actualizar(RemitoInterno $remito, array $data, array $lineas, array $medios = []): RemitoInterno
    {
        if (! RemitoInternoEstadosSupport::esEditable($remito->estado)) {
            throw new InvalidArgumentException('Solo se puede editar un remito en borrador.');
        }

        return DB::transaction(function () use ($remito, $data, $lineas, $medios) {
            $local = LocalVenta::query()->findOrFail((int) $data['local_venta_id']);
            $depositoId = (int) ($local->deposito_id ?: 0);
            if ($depositoId <= 0) {
                throw new InvalidArgumentException('El local no tiene depósito asignado.');
            }

            $tipo = RemitoInternoTiposSupport::normalizar($data['tipo'] ?? $remito->tipo);
            $payloadUpdate = [
                'fecha' => $data['fecha'],
                'local_venta_id' => (int) $local->id,
                'empresa_id' => (int) ($local->empresa_id ?: 0) ?: null,
                'deposito_id' => $depositoId,
                'destinatario' => $data['destinatario'] ?? null,
                'leyenda' => $data['leyenda'] ?? null,
                'observacion' => $data['observacion'] ?? null,
            ];

            if ($tipo !== RemitoInternoTiposSupport::normalizar((string) $remito->tipo)) {
                $localConPv = LocalVenta::query()
                    ->with(['puntoventa', 'puntoventas'])
                    ->findOrFail((int) $local->id);
                $payloadUpdate['tipo'] = $tipo;
                $payloadUpdate['numero'] = RemitoInternoNumeracionSupport::reservarSiguiente($localConPv, $tipo);
            }

            $remito->update($payloadUpdate);

            $this->sincronizarLineas($remito, $lineas, $tipo);
            $this->cobroService->sincronizarMedios($remito->fresh(), $medios);

            return $remito->fresh([
                'lineas.articulo', 'lineas.combinacion', 'lineas.talle',
                'medios.cuentacaja', 'localVenta', 'deposito',
            ]);
        });
    }

    /**
     * Alta + confirmación en un solo paso (pantalla POS de remitos).
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lineas
     * @param  list<array<string, mixed>>  $medios
     */
    public function emitir(array $data, array $lineas, array $medios = []): RemitoInterno
    {
        return DB::transaction(function () use ($data, $lineas, $medios) {
            $remito = $this->crear($data, $lineas, $medios);

            return $this->confirmar($remito);
        });
    }

    public function confirmar(RemitoInterno $remito): RemitoInterno
    {
        if ($remito->estado !== RemitoInternoEstadosSupport::BORRADOR) {
            throw new InvalidArgumentException('Solo se puede confirmar un remito en borrador.');
        }

        $remito->load(['lineas', 'medios', 'localVenta.puntoventa', 'localVenta.puntoventas']);
        if ($remito->lineas->isEmpty()) {
            throw new InvalidArgumentException('El remito no tiene líneas.');
        }

        $tipoDoc = RemitoInternoTiposSupport::normalizar((string) $remito->tipo);

        return DB::transaction(function () use ($remito, $tipoDoc) {
            $cajaMovId = 0;
            if ($tipoDoc === RemitoInternoTiposSupport::REX) {
                $cajaMovId = $this->cobroService->materializarAlConfirmar($remito);
            }

            $tipoId = $this->tipoStockId(RemitoInternoStockSupport::ABREVIATURA);
            $payload = $this->armarPayloadMovimiento(
                $remito,
                $tipoId,
                'R',
                $tipoDoc.' Nº '.$remito->numero
            );

            $resultado = $this->movimientoStockService->guardaMovimientoStock($payload, 'create');
            $movId = (int) ($resultado['id'] ?? 0);
            if ($movId <= 0) {
                throw new InvalidArgumentException('No se pudo generar el movimiento de stock.');
            }

            $update = [
                'estado' => RemitoInternoEstadosSupport::CONFIRMADO,
                'movimientostock_id' => $movId,
            ];
            if ($cajaMovId > 0) {
                $update['caja_movimiento_id'] = $cajaMovId;
            }
            $remito->update($update);

            return $remito->fresh([
                'lineas.articulo', 'lineas.combinacion', 'lineas.talle',
                'medios.cuentacaja', 'localVenta', 'deposito', 'movimientoStock', 'cajaMovimiento',
            ]);
        });
    }

    public function anular(RemitoInterno $remito): RemitoInterno
    {
        if ($remito->estado === RemitoInternoEstadosSupport::ANULADO) {
            throw new InvalidArgumentException('El remito ya está anulado.');
        }

        if ($remito->estado === RemitoInternoEstadosSupport::BORRADOR) {
            return DB::transaction(function () use ($remito) {
                $remito->update([
                    'estado' => RemitoInternoEstadosSupport::ANULADO,
                ]);

                return $remito->fresh(['lineas.articulo', 'lineas.combinacion', 'lineas.talle', 'localVenta', 'deposito']);
            });
        }

        if ($remito->estado !== RemitoInternoEstadosSupport::CONFIRMADO) {
            throw new InvalidArgumentException('Solo se puede anular un remito en borrador o confirmado.');
        }

        $remito->load(['lineas', 'localVenta', 'cajaMovimiento']);

        return DB::transaction(function () use ($remito) {
            if ((int) ($remito->movimientostock_id ?: 0) > 0) {
                $tipoId = $this->tipoStockId(RemitoInternoStockSupport::ABREVIATURA_REVERSO);
                $tipoDoc = RemitoInternoTiposSupport::normalizar((string) $remito->tipo);
                $payload = $this->armarPayloadMovimiento(
                    $remito,
                    $tipoId,
                    'S',
                    'Reverso anulación '.$tipoDoc.' Nº '.$remito->numero
                );
                $this->movimientoStockService->guardaMovimientoStock($payload, 'create');
            }

            $this->cobroService->revertirAlAnular($remito);

            $remito->update([
                'estado' => RemitoInternoEstadosSupport::ANULADO,
            ]);

            return $remito->fresh(['lineas.articulo', 'lineas.combinacion', 'lineas.talle', 'localVenta', 'deposito']);
        });
    }

    /**
     * Genera PDF del remito y devuelve path absoluto del archivo.
     */
    public function generarPdfArchivo(RemitoInterno $remito): string
    {
        $remito->load([
            'lineas.articulo',
            'lineas.combinacion',
            'lineas.talle',
            'lineas.color',
            'medios.cuentacaja',
            'localVenta.empresa',
            'localVenta.puntoventa',
            'localVenta.puntoventas',
            'deposito',
            'empresa',
        ]);

        $items = [];
        foreach ($remito->lineas as $linea) {
            $articulo = $linea->articulo;
            $comb = $linea->combinacion;
            $talle = $linea->talle;
            $color = $linea->color;
            $detalle = trim((string) ($linea->descripcion ?: ($articulo->descripcion ?? '')));
            $colorTxt = trim((string) ($comb->nombre ?? $color->nombre ?? ''));
            $medida = trim((string) ($talle->nombre ?? $talle->codigo ?? ''));

            $items[] = [
                'articulo_id' => (int) $linea->articulo_id,
                'combinacion_id' => (int) ($linea->combinacion_id ?: 0),
                'talle_id' => (int) ($linea->talle_id ?: 0),
                'sku' => (string) ($articulo->sku ?? ''),
                'detalle' => $detalle,
                'color' => $colorTxt,
                'medida' => $medida,
                'talle_nombre' => $medida,
                'cantidad' => (float) $linea->cantidad,
                'pieza' => (float) $linea->cantidad,
                'caja' => 0,
            ];
        }

        $itemsAgrupados = RemitoPdfAgrupacionFerliSupport::agruparItems($items);
        $totalPares = array_sum(array_map(static fn ($i) => (float) ($i['cantidad'] ?? 0), $itemsAgrupados));

        $html = View::make('ventas.facturacion_local.remito_interno.pdf', [
            'remito' => $remito,
            'items' => $itemsAgrupados,
            'totalPares' => $totalPares,
        ])->render();

        $path = storage_path('pdf/remitos_internos');
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
        $tipoDoc = RemitoInternoTiposSupport::normalizar((string) $remito->tipo);
        $nombre = 'remito_'.strtolower($tipoDoc).'_'.$remito->numero.'.pdf';
        $full = $path.'/'.$nombre;

        $pdf = \App::make('dompdf.wrapper');
        $pdf->setPaper('A4', 'portrait');
        $pdf->loadHTML($html)->save($full);

        return $full;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private function sincronizarLineas(RemitoInterno $remito, array $lineas, string $tipo): void
    {
        $esRex = RemitoInternoTiposSupport::normalizar($tipo) === RemitoInternoTiposSupport::REX;
        $idsConservar = [];
        $orden = 0;
        $total = 0.0;
        foreach ($lineas as $raw) {
            $articuloId = (int) ($raw['articulo_id'] ?? 0);
            $cantidad = (float) ($raw['cantidad'] ?? 0);
            // REX admite cantidad firmada (+/-) para cambio/canje; RIN solo positiva.
            if ($articuloId <= 0 || abs($cantidad) < 0.0001) {
                continue;
            }
            if (! $esRex && $cantidad <= 0) {
                continue;
            }

            $orden++;
            $variante = FacturacionLocalVarianteArticuloSupport::validarLinea(
                $articuloId,
                (($t = (int) ($raw['talle_id'] ?? 0)) > 0) ? $t : null,
                (($col = (int) ($raw['color_id'] ?? 0)) > 0) ? $col : null,
                (($c = (int) ($raw['combinacion_id'] ?? 0)) > 0) ? $c : null,
            );
            if (! ($variante['ok'] ?? false)) {
                throw new InvalidArgumentException('Línea '.$orden.': '.($variante['error'] ?? 'variante inválida'));
            }
            $precio = $esRex ? round((float) ($raw['precio'] ?? 0), 4) : 0.0;
            $importe = $esRex ? round($cantidad * $precio, 2) : 0.0;
            $total += $importe;
            $payload = [
                'orden' => $orden,
                'articulo_id' => $articuloId,
                'combinacion_id' => $variante['combinacion_id'],
                'talle_id' => $variante['talle_id'],
                'color_id' => $variante['color_id'],
                'modulo_id' => (($m = (int) ($raw['modulo_id'] ?? 0)) > 0) ? $m : null,
                'cantidad' => $cantidad,
                'precio' => $precio,
                'importe' => $importe,
                'descripcion' => $this->resolverDescripcionLinea($raw, $articuloId),
            ];

            $lineaId = (int) ($raw['id'] ?? 0);
            if ($lineaId > 0) {
                $linea = RemitoInternoLinea::query()
                    ->where('remito_interno_id', $remito->id)
                    ->whereKey($lineaId)
                    ->first();
                if ($linea) {
                    $linea->update($payload);
                    $idsConservar[] = (int) $linea->id;
                    continue;
                }
            }

            $nueva = $remito->lineas()->create($payload);
            $idsConservar[] = (int) $nueva->id;
        }

        if ($orden === 0) {
            throw new InvalidArgumentException('Debe cargar al menos una línea con artículo y cantidad.');
        }

        $borrar = RemitoInternoLinea::query()
            ->where('remito_interno_id', $remito->id);
        if ($idsConservar !== []) {
            $borrar->whereNotIn('id', $idsConservar);
        }
        EloquentAuditDeleteSupport::each($borrar);

        $remito->update(['total' => $esRex ? round($total, 2) : 0]);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function resolverDescripcionLinea(array $raw, int $articuloId): ?string
    {
        $desc = trim((string) ($raw['descripcion'] ?? ''));
        if ($desc !== '') {
            return mb_substr($desc, 0, 255);
        }
        $art = Articulo::query()->find($articuloId, ['id', 'descripcion']);

        return $art ? mb_substr((string) $art->descripcion, 0, 255) : null;
    }

    private function tipoStockId(string $abreviatura): int
    {
        $id = (int) (Tipotransaccion_Stock::query()
            ->where('abreviatura', $abreviatura)
            ->where('estado', 'A')
            ->value('id') ?? 0);

        if ($id <= 0) {
            throw new InvalidArgumentException(
                'No está configurado el tipo de stock '.$abreviatura.' (remito interno).'
            );
        }

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function armarPayloadMovimiento(
        RemitoInterno $remito,
        int $tipotransaccionId,
        string $signoCantidad,
        string $leyenda
    ): array {
        $lineas = $remito->lineas;
        $n = $lineas->count();
        $articulosId = [];
        $combinacionesId = [];
        $tallesId = [];
        $coloresId = [];
        $modulosId = [];
        $cantidades = [];
        $medidas = [];
        $precios = [];
        $cajas = [];
        $piezas = [];
        $listas = [];
        $incluye = [];
        $monedas = [];
        $descuentos = [];
        $loteids = [];
        $numeropartes = [];
        $skus = [];

        foreach ($lineas as $linea) {
            $articulosId[] = (int) $linea->articulo_id;
            $combinacionesId[] = $linea->combinacion_id ? (int) $linea->combinacion_id : null;
            $tallesId[] = $linea->talle_id ? (int) $linea->talle_id : null;
            $coloresId[] = $linea->color_id ? (int) $linea->color_id : null;
            $modulosId[] = $linea->modulo_id ? (int) $linea->modulo_id : null;
            // Cantidad firmada: + salida (R) / − entrada (canje), igual que mov. stock canje.
            $cantFirmada = (float) $linea->cantidad;
            $cantAbs = abs($cantFirmada);
            $precioLinea = abs((float) ($linea->precio ?? 0));
            $cantidades[] = $cantFirmada;
            $precios[] = $precioLinea;
            $cajas[] = 0;
            $piezas[] = $cantAbs;
            $listas[] = null;
            $incluye[] = '0';
            $monedas[] = null;
            $descuentos[] = 0;
            $loteids[] = 0;
            $numeropartes[] = '';
            $skus[] = '';

            if ((int) ($linea->talle_id ?: 0) > 0) {
                $medidas[] = json_encode([[
                    'talle_id' => (int) $linea->talle_id,
                    'cantidad' => $cantFirmada,
                    'precio' => $precioLinea,
                    'medida' => '',
                ]], JSON_UNESCAPED_UNICODE);
            } else {
                $medidas[] = '';
            }
        }

        $fecha = $remito->fecha?->format('Y-m-d') ?: now()->toDateString();
        $sucursal = '';
        if ($remito->relationLoaded('localVenta') && $remito->localVenta) {
            $sucursal = RemitoInternoNumeracionSupport::sucursalDesdeLocal($remito->localVenta);
        } elseif ($remito->local_venta_id) {
            $local = LocalVenta::query()->with(['puntoventa', 'puntoventas'])->find($remito->local_venta_id);
            if ($local) {
                $sucursal = RemitoInternoNumeracionSupport::sucursalDesdeLocal($local);
            }
        }
        $codigo = RemitoInternoNumeracionSupport::codigoComprobante(
            (string) $remito->tipo,
            $sucursal,
            (int) $remito->numero
        );

        return [
            'tipotransaccion_stock_id' => $tipotransaccionId,
            'signo_cantidad' => $signoCantidad,
            'fecha' => $fecha,
            'fechajornada' => $fecha,
            'deposito_id' => (int) $remito->deposito_id,
            'empresa_id' => (int) ($remito->empresa_id ?: 0) ?: null,
            'lote' => 0,
            'codigo' => $codigo,
            'leyenda' => $leyenda.($remito->destinatario ? ' → '.$remito->destinatario : ''),
            'loteimportacion_id' => null,
            'omitir_asiento_contable' => true,
            'articulos_id' => $articulosId,
            'skus' => $skus,
            'combinaciones_id' => $combinacionesId,
            'modulos_id' => $modulosId,
            'items' => $n,
            'cantidades' => $cantidades,
            'cajas' => $cajas,
            'piezas' => $piezas,
            'precios' => $precios,
            'listasprecios_id' => $listas,
            'incluyeimpuestos' => $incluye,
            'monedas_id' => $monedas,
            'descuentos' => $descuentos,
            'loteids' => $loteids,
            'medidas' => $medidas,
            'numeropartes' => $numeropartes,
            'colores_id' => $coloresId,
            'talles_id' => $tallesId,
        ];
    }
}
