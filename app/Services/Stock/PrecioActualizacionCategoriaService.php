<?php

namespace App\Services\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Categoria;
use App\Models\Stock\Listaprecio;
use App\Models\Stock\Precio;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Stock\ArticuloSeleccionOperativaSupport;
use App\Support\Stock\PrecioListaVigenteSupport;
use App\Support\Stock\PrecioSoloFacturableSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PrecioActualizacionCategoriaService
{
  /**
   * @param  array{alcance:string,criterio:string,desde_id:?int,hasta_id:?int,ids:array<int,int>}  $seleccion
   * @param  array{desde_id:?int,hasta_id:?int}  $listasSeleccion
   * @return array<string, mixed>
   */
  public function previsualizar(
    array $seleccion,
    array $listasSeleccion,
    string $fechaReferencia,
    string $nuevaFechavigencia,
    float $porcentaje
  ): array {
    $resuelto = $this->resolverSeleccion($seleccion);
    $articuloIds = $resuelto['articulo_ids'];
    $listas = $this->resolverListas($listasSeleccion['desde_id'] ?? null, $listasSeleccion['hasta_id'] ?? null);

    $vigentes = $this->preciosVigentesPorArticulos(
      $articuloIds,
      $listas['ids'],
      $fechaReferencia
    );

    $muestra = [];
    foreach (array_slice($vigentes, 0, 15) as $row) {
      $muestra[] = $this->formatearFilaPreview($row, $porcentaje);
    }

    return [
      'seleccion_texto' => $resuelto['texto'],
      'listas_texto' => $listas['texto'],
      'listaprecio_nombre' => $listas['texto'],
      'fecha_referencia' => $fechaReferencia,
      'nueva_fechavigencia' => $nuevaFechavigencia,
      'porcentaje' => $porcentaje,
      'articulos_facturables' => count($articuloIds),
      'precios_a_actualizar' => count($vigentes),
      'muestra' => $muestra,
    ];
  }

  /**
   * @param  array{alcance:string,criterio:string,desde_id:?int,hasta_id:?int,ids:array<int,int>}  $seleccion
   * @param  array{desde_id:?int,hasta_id:?int}  $listasSeleccion
   * @return array{creados: int, omitidos: int}
   */
  public function aplicar(
    array $seleccion,
    array $listasSeleccion,
    string $fechaReferencia,
    string $nuevaFechavigencia,
    float $porcentaje
  ): array {
    $resuelto = $this->resolverSeleccion($seleccion);
    $listas = $this->resolverListas($listasSeleccion['desde_id'] ?? null, $listasSeleccion['hasta_id'] ?? null);
    $vigentes = $this->preciosVigentesPorArticulos(
      $resuelto['articulo_ids'],
      $listas['ids'],
      $fechaReferencia
    );

    $nuevaFecha = Carbon::parse($nuevaFechavigencia)->format('Y-m-d');
    $usuarioId = Auth::id();
    $creados = 0;
    $omitidos = 0;

    DB::transaction(function () use ($vigentes, $porcentaje, $nuevaFecha, $usuarioId, &$creados, &$omitidos) {
      foreach ($vigentes as $row) {
        $precioActual = (float) $row['precio'];
        $precioNuevo = $this->calcularPrecio($precioActual, $porcentaje);

        if ($precioNuevo <= 0) {
          $omitidos++;

          continue;
        }

        $fvExistente = Carbon::parse($row['fechavigencia'])->format('Y-m-d');
        if ($fvExistente === $nuevaFecha && abs($precioActual - $precioNuevo) < 0.0001) {
          $omitidos++;

          continue;
        }

        $existeMismaVigencia = Precio::query()
          ->where('articulo_id', $row['articulo_id'])
          ->where('listaprecio_id', $row['listaprecio_id'])
          ->whereDate('fechavigencia', $nuevaFecha)
          ->exists();

        if ($existeMismaVigencia) {
          $omitidos++;

          continue;
        }

        Precio::create([
          'articulo_id' => $row['articulo_id'],
          'listaprecio_id' => $row['listaprecio_id'],
          'fechavigencia' => $nuevaFecha,
          'moneda_id' => $row['moneda_id'],
          'precio' => $precioNuevo,
          'precioanterior' => $precioActual,
          'usuarioultcambio_id' => $usuarioId,
        ]);
        $creados++;
      }
    });

    return [
      'creados' => $creados,
      'omitidos' => $omitidos,
    ];
  }

  /**
   * @param  array{alcance:string,criterio:string,desde_id:?int,hasta_id:?int,ids:array<int,int>}  $seleccion
   * @return array{articulo_ids:array<int,int>,texto:string}
   */
  private function resolverSeleccion(array $seleccion): array
  {
    $alcance = $seleccion['alcance'];
    $criterio = $seleccion['criterio'];

    if ($criterio === 'lista') {
      $ids = array_values(array_unique(array_filter(array_map('intval', $seleccion['ids']))));
      $codigos = $this->codigosDeIds($alcance, $ids);
      $articuloIds = $this->articuloIds($alcance, 'lista', null, null, $ids);

      return [
        'articulo_ids' => $articuloIds,
        'texto' => $this->textoLista($alcance, $codigos),
      ];
    }

    $desde = $this->codigoDeId($alcance, $seleccion['desde_id']);
    $hasta = $this->codigoDeId($alcance, $seleccion['hasta_id']);
    if ($desde !== null && $hasta !== null && ! $this->codigoQuedaAntes($desde, $hasta)) {
      throw new InvalidArgumentException('El código desde queda después del hasta.');
    }

    return [
      'articulo_ids' => $this->articuloIds($alcance, 'rango', $desde, $hasta, []),
      'texto' => $this->textoRango($alcance, $desde, $hasta),
    ];
  }

  /**
   * @param  array<int, int>  $ids
   * @return array<int, int>
   */
  private function articuloIds(string $alcance, string $criterio, ?string $desde, ?string $hasta, array $ids): array
  {
    $q = Articulo::query()->select('articulo.id');
    PrecioSoloFacturableSupport::aplicarFiltroQuery($q, 'articulo.nofactura');
    ArticuloSeleccionOperativaSupport::aplicarSoloActivos($q);

    if ($alcance === 'categoria') {
      if ($criterio === 'lista') {
        $q->whereIn('articulo.categoria_id', $ids);
      } else {
        $q->join('categoria', 'categoria.id', '=', 'articulo.categoria_id');
        $this->aplicarRangoCodigo($q, 'categoria.codigo', $desde, $hasta);
      }
    } elseif ($criterio === 'lista') {
      $q->whereIn('articulo.id', $ids);
    } else {
      $this->aplicarRangoCodigo($q, 'articulo.sku', $desde, $hasta);
    }

    return $q->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
  }

  /**
   * @param  \Illuminate\Database\Eloquent\Builder  $query
   */
  private function aplicarRangoCodigo($query, string $columna, ?string $desde, ?string $hasta): void
  {
    $desde = trim((string) $desde);
    $hasta = trim((string) $hasta);
    $numerico = ($desde === '' || ctype_digit($desde))
      && ($hasta === '' || ctype_digit($hasta))
      && ($desde !== '' || $hasta !== '');

    if ($numerico) {
      $query->whereRaw(SqlDialectSupport::coincideRegex($columna), ['^[0-9]+$']);
      $expr = SqlDialectSupport::castEntero($columna);
      if ($desde !== '') {
        $query->whereRaw($expr.' >= ?', [(int) $desde]);
      }
      if ($hasta !== '') {
        $query->whereRaw($expr.' <= ?', [(int) $hasta]);
      }

      return;
    }

    if ($desde !== '') {
      $query->where($columna, '>=', $desde);
    }
    if ($hasta !== '') {
      $query->where($columna, '<=', $hasta);
    }
  }

  private function codigoDeId(string $alcance, ?int $id): ?string
  {
    if ($id === null || $id <= 0) {
      return null;
    }

    if ($alcance === 'categoria') {
      $codigo = Categoria::query()->whereKey($id)->value('codigo');
    } else {
      $codigo = Articulo::query()->whereKey($id)->value('sku');
    }

    if ($codigo === null || trim((string) $codigo) === '') {
      throw new InvalidArgumentException('No se encontró el código indicado.');
    }

    return trim((string) $codigo);
  }

  /**
   * @param  array<int, int>  $ids
   * @return array<int, string>
   */
  private function codigosDeIds(string $alcance, array $ids): array
  {
    if ($ids === []) {
      return [];
    }

    if ($alcance === 'categoria') {
      return Categoria::query()
        ->whereIn('id', $ids)
        ->orderBy('codigo')
        ->pluck('codigo')
        ->map(fn ($codigo) => trim((string) $codigo))
        ->filter(fn ($codigo) => $codigo !== '')
        ->values()
        ->all();
    }

    return Articulo::query()
      ->whereIn('id', $ids)
      ->orderBy('sku')
      ->pluck('sku')
      ->map(fn ($sku) => trim((string) $sku))
      ->filter(fn ($sku) => $sku !== '')
      ->values()
      ->all();
  }

  private function codigoQuedaAntes(string $desde, string $hasta): bool
  {
    if (ctype_digit($desde) && ctype_digit($hasta)) {
      return (int) $desde <= (int) $hasta;
    }

    return strcmp($desde, $hasta) <= 0;
  }

  /**
   * @param  array<int, string>  $codigos
   */
  private function textoLista(string $alcance, array $codigos): string
  {
    $que = $this->nombreAlcance($alcance, false);
    if ($codigos === []) {
      return 'Sin '.$que.' en la lista';
    }
    $muestra = array_slice($codigos, 0, 8);
    $extra = count($codigos) - count($muestra);
    $texto = count($codigos).' '.$que.': '.implode(', ', $muestra);
    if ($extra > 0) {
      $texto .= ' y '.$extra.' más';
    }

    return $texto;
  }

  private function textoRango(string $alcance, ?string $desde, ?string $hasta): string
  {
    $que = $this->nombreAlcance($alcance, true);
    if ($desde !== null && $desde !== '' && $hasta !== null && $hasta !== '') {
      return $que.' del código '.$desde.' al '.$hasta;
    }
    if ($desde !== null && $desde !== '') {
      return $que.' desde el código '.$desde;
    }

    return $que.' hasta el código '.(string) $hasta;
  }

  /**
  /**
   * @return array{ids:?array<int,int>,texto:string}
   */
  private function resolverListas(?int $desdeId, ?int $hastaId): array
  {
    $desdeId = $desdeId !== null && $desdeId > 0 ? $desdeId : null;
    $hastaId = $hastaId !== null && $hastaId > 0 ? $hastaId : null;

    if ($desdeId === null && $hastaId === null) {
      return ['ids' => null, 'texto' => 'Todas las listas'];
    }

    if ($desdeId !== null && ($hastaId === null || $hastaId === $desdeId)) {
      return $this->listaUnica($desdeId);
    }
    if ($hastaId !== null && $desdeId === null) {
      return $this->listaUnica($hastaId);
    }

    $desde = $this->datosLista($desdeId);
    $hasta = $this->datosLista($hastaId);
    if (! $this->codigoQuedaAntes($desde['codigo'], $hasta['codigo'])) {
      throw new InvalidArgumentException('La lista desde queda después de la hasta.');
    }

    $q = Listaprecio::query()->select('id');
    $this->aplicarRangoCodigo($q, 'codigo', $desde['codigo'], $hasta['codigo']);
    $ids = $q->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    if ($ids === []) {
      throw new InvalidArgumentException('No hay listas de precios entre esos códigos.');
    }

    return [
      'ids' => $ids,
      'texto' => 'Listas del código '.$desde['codigo'].' al '.$hasta['codigo'],
    ];
  }

  /**
   * @return array{ids:array<int,int>,texto:string}
   */
  private function listaUnica(int $id): array
  {
    $lista = $this->datosLista($id);
    $texto = 'Lista '.$lista['codigo'];
    if ($lista['nombre'] !== '') {
      $texto .= ' — '.$lista['nombre'];
    }

    return ['ids' => [$id], 'texto' => $texto];
  }

  /**
   * @return array{codigo:string,nombre:string}
   */
  private function datosLista(int $id): array
  {
    $fila = Listaprecio::query()->whereKey($id)->first(['codigo', 'nombre']);
    if ($fila === null) {
      throw new InvalidArgumentException('No se encontró la lista de precios indicada.');
    }
    $codigo = trim((string) $fila->codigo);
    if ($codigo === '') {
      throw new InvalidArgumentException('No se encontró la lista de precios indicada.');
    }

    return [
      'codigo' => $codigo,
      'nombre' => trim((string) ($fila->nombre ?? '')),
    ];
  }

  private function nombreAlcance(string $alcance, bool $titulo): string
  {
    if ($alcance === 'articulo') {
      return $titulo ? 'Artículos' : 'artículos';
    }

    if (EntornoEmpresaSupport::esElBierzo()) {
      return $titulo ? 'Grupos' : 'grupos';
    }

    return $titulo ? 'Categorías' : 'categorías';
  }

  /**
   * @param  array<int, int>  $articuloIds
   * @param  array<int, int>|null  $listaprecioIds  null = todas las listas
   * @return array<int, array<string, mixed>>
   */
  private function preciosVigentesPorArticulos(
    array $articuloIds,
    ?array $listaprecioIds,
    string $fechaReferencia
  ): array {
    if ($articuloIds === []) {
      return [];
    }

    $q = Precio::query()
      ->select([
        'precio.id',
        'precio.articulo_id',
        'precio.listaprecio_id',
        'precio.fechavigencia',
        'precio.precio',
        'precio.moneda_id',
        'articulo.sku',
        'articulo.descripcion',
        'articulo.detalle',
        'listaprecio.nombre as listaprecio_nombre',
      ])
      ->join('articulo', 'articulo.id', '=', 'precio.articulo_id')
      ->join('listaprecio', 'listaprecio.id', '=', 'precio.listaprecio_id')
      ->whereIn('precio.articulo_id', $articuloIds);
    PrecioListaVigenteSupport::aplicarFiltroVigenteEnQuery(
      $q,
      $fechaReferencia,
      'precio',
      $articuloIds,
      null,
      $listaprecioIds
    );

    $rows = $q->orderBy('articulo.sku')->orderBy('listaprecio.nombre')->get();

    return $rows->map(function ($row) {
      return [
        'id' => (int) $row->id,
        'articulo_id' => (int) $row->articulo_id,
        'listaprecio_id' => (int) $row->listaprecio_id,
        'fechavigencia' => Carbon::parse($row->fechavigencia)->format('Y-m-d'),
        'precio' => (float) $row->precio,
        'moneda_id' => (int) $row->moneda_id,
        'sku' => (string) $row->sku,
        'descripcion' => $this->descripcionArticulo($row),
        'listaprecio_nombre' => (string) $row->listaprecio_nombre,
      ];
    })->all();
  }

  private function calcularPrecio(float $precioActual, float $porcentaje): float
  {
    return round($precioActual * (1 + ($porcentaje / 100)), 2);
  }

  /**
   * @param  array<string, mixed>  $row
   * @return array<string, mixed>
   */
  private function formatearFilaPreview(array $row, float $porcentaje): array
  {
    $precioNuevo = $this->calcularPrecio((float) $row['precio'], $porcentaje);

    return [
      'sku' => $row['sku'],
      'descripcion' => $row['descripcion'],
      'listaprecio_nombre' => $row['listaprecio_nombre'],
      'precio_actual' => (float) $row['precio'],
      'precio_nuevo' => $precioNuevo,
    ];
  }

  private function descripcionArticulo(object $row): string
  {
    $descripcion = trim((string) ($row->descripcion ?? ''));
    if ($descripcion === '') {
      $descripcion = trim((string) ($row->detalle ?? ''));
    }
    if ($descripcion === '') {
      $descripcion = (string) ($row->sku ?? '');
    }

    return $descripcion;
  }
}
