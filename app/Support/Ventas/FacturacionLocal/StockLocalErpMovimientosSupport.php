<?php

namespace App\Support\Ventas\FacturacionLocal;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lectura de articulo_movimiento para stock de locales (Ferli).
 * Los talles calzado viven en articulo_movimiento_talle (am.talle_id suele ser null).
 */
final class StockLocalErpMovimientosSupport
{
    /** @var list<array{abreviatura:string,nombre:string}>|null */
    private static ?array $catalogoTiposComprobante = null;

    /**
     * Depósitos legacy de locales (no fábrica) usados antes de Pinamar y locales nuevos.
     * El alcance real sale de {@see codigosDepositoLocal()} (esta lista ∪ depósitos de local_venta).
     *
     * @var list<string>
     */
    public const CODIGOS_DEPOSITO_LOCAL = ['10', '11', '12', '13', '27', '30'];

    /** @var list<string>|null */
    private static ?array $codigosDepositoLocalCache = null;

    /**
     * Códigos de depósito del alcance "locales": legacy + depósitos asignados a local_venta.
     * Así un local nuevo (ej. Pinamar 28) aparece sin redeploy de la constante.
     *
     * @return list<string>
     */
    public static function codigosDepositoLocal(): array
    {
        if (self::$codigosDepositoLocalCache !== null) {
            return self::$codigosDepositoLocalCache;
        }

        $desdeLocales = DB::table('local_venta as lv')
            ->join('depmae as d', 'd.id', '=', 'lv.deposito_id')
            ->whereNotNull('lv.deposito_id')
            ->where('d.codigo', '!=', '')
            ->distinct()
            ->orderBy('d.codigo')
            ->pluck('d.codigo')
            ->map(static fn ($c) => trim((string) $c))
            ->filter(static fn (string $c) => $c !== '')
            ->values()
            ->all();

        $codigos = array_values(array_unique(array_merge(self::CODIGOS_DEPOSITO_LOCAL, $desdeLocales)));
        usort($codigos, static fn (string $a, string $b): int => ((int) $a) <=> ((int) $b) ?: strcmp($a, $b));

        return self::$codigosDepositoLocalCache = $codigos;
    }

    public static function etiquetaCodigosDepositoLocal(): string
    {
        $codigos = self::codigosDepositoLocal();
        if ($codigos === []) {
            return '';
        }
        if (count($codigos) === 1) {
            return $codigos[0];
        }
        $ultimo = array_pop($codigos);

        return implode(', ', $codigos).' y '.$ultimo;
    }

    /**
     * Filas firmadas por artículo × color/combinación × medida.
     * Si el movimiento tiene talles hijos con cantidad != 0, usa esos;
     * si no, usa am.cantidad con medida de am.talle_id (o 0).
     *
     * @param  list<int>  $articuloIds
     * @return Collection<int, object{
     *   am_id:int,
     *   articulo_id:int|string,
     *   cantidad:float|string,
     *   fecha:mixed,
     *   combinacion_codigo:?string,
     *   combinacion_nombre:?string,
     *   color_codigo_m:?string,
     *   color_nombre:?string,
     *   medida:?string,
     *   medida_nombre:?string,
     *   tipo_abreviatura:?string,
     *   tipo_nombre:?string,
     *   tipo_venta_abreviatura:?string,
     *   tipo_venta_nombre:?string,
     *   venta_id:?int,
     *   venta_codigo:?string,
     *   movimientostock_id:?int,
     *   movimiento_codigo:?string,
     *   concepto:?string
     * }>
     */
    public static function filasPorDepositoYArticulos(
        int $depositoId,
        array $articuloIds,
        ?string $fechaHasta = null,
        ?string $fechaDesde = null
    ): Collection {
        if ($depositoId <= 0 || $articuloIds === []) {
            return collect();
        }

        return self::filasPorArticulos($articuloIds, $depositoId, $fechaHasta, $fechaDesde);
    }

    /**
     * Igual que filasPorDepositoYArticulos, pero $depositoId null recorre todos los depósitos
     * (o solo $depositoCodigos, si viene informado).
     *
     * @param  list<int>  $articuloIds
     * @param  list<string>|null  $depositoCodigos
     */
    public static function filasPorArticulos(
        array $articuloIds,
        ?int $depositoId = null,
        ?string $fechaHasta = null,
        ?string $fechaDesde = null,
        ?array $depositoCodigos = null,
    ): Collection {
        if ($articuloIds === []) {
            return collect();
        }

        $out = collect();
        foreach (array_chunk($articuloIds, 500) as $chunk) {
            $query = DB::table('articulo_movimiento as am')
                ->leftJoin('depmae as dep', 'dep.id', '=', 'am.deposito_id')
                ->leftJoin('combinacion as c', 'c.id', '=', 'am.combinacion_id')
                ->leftJoin('color as col', 'col.id', '=', 'am.color_id')
                ->leftJoin('articulo_movimiento_talle as amt', function ($join) {
                    $join->on('amt.articulo_movimiento_id', '=', 'am.id')
                        ->whereRaw('ABS(amt.cantidad) > 0.000001');
                })
                ->leftJoin('talle as t_amt', 't_amt.id', '=', 'amt.talle_id')
                ->leftJoin('talle as t_am', 't_am.id', '=', 'am.talle_id')
                ->leftJoin('tipotransaccion_stock as ts', 'ts.id', '=', 'am.tipotransaccion_stock_id')
                ->leftJoin('tipotransaccion as tt', 'tt.id', '=', 'am.tipotransaccion_id')
                ->leftJoin('venta as v', 'v.id', '=', 'am.venta_id')
                ->leftJoin('tipotransaccion as tt_v', 'tt_v.id', '=', 'v.tipotransaccion_id')
                ->leftJoin('movimientostock as ms', 'ms.id', '=', 'am.movimientostock_id')
                ->whereIn('am.articulo_id', $chunk)
                ->whereNotNull('am.articulo_id');

            if ($depositoId !== null && $depositoId > 0) {
                $query->where('am.deposito_id', $depositoId);
            } elseif ($depositoCodigos !== null && $depositoCodigos !== []) {
                $query->whereIn('dep.codigo', array_values($depositoCodigos));
            }

            if ($fechaDesde !== null && $fechaDesde !== '') {
                $query->whereDate('am.fecha', '>=', $fechaDesde);
            }
            if ($fechaHasta !== null && $fechaHasta !== '') {
                $query->whereDate('am.fecha', '<=', $fechaHasta);
            }

            $rows = $query->select([
                'am.id as am_id',
                'am.articulo_id',
                'am.deposito_id',
                'dep.codigo as deposito_codigo',
                'dep.nombre as deposito_nombre',
                'am.cantidad as am_cantidad',
                'am.fecha',
                'am.concepto',
                'am.venta_id',
                'am.movimientostock_id',
                'amt.id as amt_id',
                'amt.cantidad as amt_cantidad',
                'c.codigo as combinacion_codigo',
                'c.nombre as combinacion_nombre',
                'col.codigo as color_codigo_m',
                'col.nombre as color_nombre',
                't_amt.codigo as medida_amt',
                't_amt.nombre as medida_nombre_amt',
                't_am.codigo as medida_am',
                't_am.nombre as medida_nombre_am',
                'v.codigo as venta_codigo',
                'tt_v.abreviatura as tipo_venta_abreviatura',
                'tt_v.nombre as tipo_venta_nombre',
                'ms.codigo as movimiento_codigo',
                DB::raw('COALESCE(ts.nombre, tt.nombre) AS tipo_nombre'),
                DB::raw('COALESCE(ts.abreviatura, tt.abreviatura) AS tipo_abreviatura'),
            ])->get();

            foreach ($rows as $row) {
                $amCant = (float) ($row->am_cantidad ?? 0);
                if ($row->amt_id !== null) {
                    $cant = (float) ($row->amt_cantidad ?? 0);
                    $medida = self::normalizarMedida($row->medida_amt ?? null, $row->medida_nombre_amt ?? null);
                } else {
                    $cant = $amCant;
                    $medida = self::normalizarMedida($row->medida_am ?? null, $row->medida_nombre_am ?? null);
                }
                if (abs($cant) < 0.000001) {
                    continue;
                }

                $out->push((object) [
                    'am_id' => (int) $row->am_id,
                    'articulo_id' => (int) $row->articulo_id,
                    'deposito_id' => (int) ($row->deposito_id ?? 0),
                    'deposito_codigo' => trim((string) ($row->deposito_codigo ?? '')),
                    'deposito_nombre' => trim((string) ($row->deposito_nombre ?? '')),
                    'cantidad' => $cant,
                    'fecha' => $row->fecha,
                    'combinacion_codigo' => $row->combinacion_codigo,
                    'combinacion_nombre' => $row->combinacion_nombre,
                    'color_codigo_m' => $row->color_codigo_m,
                    'color_nombre' => $row->color_nombre,
                    'medida' => is_int($medida) || is_string($medida) ? (string) $medida : '0',
                    'medida_nombre' => $row->amt_id !== null
                        ? (string) ($row->medida_nombre_amt ?? '')
                        : (string) ($row->medida_nombre_am ?? ''),
                    'tipo_abreviatura' => $row->tipo_abreviatura,
                    'tipo_nombre' => $row->tipo_nombre,
                    'tipo_venta_abreviatura' => $row->tipo_venta_abreviatura,
                    'tipo_venta_nombre' => $row->tipo_venta_nombre,
                    'venta_id' => $row->venta_id !== null ? (int) $row->venta_id : null,
                    'venta_codigo' => $row->venta_codigo,
                    'movimientostock_id' => $row->movimientostock_id !== null ? (int) $row->movimientostock_id : null,
                    'movimiento_codigo' => $row->movimiento_codigo,
                    'concepto' => $row->concepto,
                ]);
            }
        }

        return $out;
    }

    /**
     * @return int|string
     */
    public static function normalizarMedida(mixed $codigo, mixed $nombre): int|string
    {
        $medida = trim((string) ($codigo ?? ''));
        if ($medida !== '' && ctype_digit($medida)) {
            return (int) $medida;
        }
        if ($medida !== '') {
            return $medida;
        }
        $nom = trim((string) ($nombre ?? ''));
        if ($nom !== '' && ctype_digit($nom)) {
            return (int) $nom;
        }
        if ($nom !== '') {
            return $nom;
        }

        return 0;
    }

    /**
     * Clave de orden del color: numérica (1, 2, 13), no lexicográfica (1, 13, 2).
     */
    public static function claveOrdenColor(string $colorCodigo): string
    {
        $color = trim($colorCodigo);
        if ($color !== '' && ctype_digit($color)) {
            return sprintf('%06d', (int) $color);
        }

        return $color;
    }

    /**
     * Talle de columna: entero sin decimales (23, no 23.00). 48 = UN.
     */
    public static function etiquetaMedida(mixed $med): string
    {
        if ((string) $med === '48') {
            return 'UN';
        }
        if (is_int($med) || (is_string($med) && ctype_digit(trim($med)))) {
            $n = (int) $med;

            return $n === 0 ? '—' : (string) $n;
        }
        if (is_numeric($med)) {
            $n = (float) $med;
            if (abs($n) < 0.000001) {
                return '—';
            }
            if (abs($n - round($n)) < 0.000001) {
                return (string) (int) round($n);
            }

            return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        }
        $texto = trim((string) $med);

        return $texto !== '' ? $texto : '—';
    }

    /**
     * Cantidad en pantalla/PDF: pares enteros sin decimales; si hay fracción, máximo 2.
     * Cero queda vacío (un 0.00 de más confunde al contar).
     */
    public static function cantidadVisible(float $val, string $cero = ''): string
    {
        if (abs($val) < 0.000001) {
            return $cero;
        }
        if (abs($val - round($val)) < 0.000001) {
            return number_format($val, 0, ',', '.');
        }

        return number_format($val, 2, ',', '.');
    }

    /**
     * Cantidad para Excel: número con punto decimal, sin miles (Excel aplica el formato).
     */
    public static function cantidadExcel(float $val): string
    {
        if (abs($val) < 0.000001) {
            return '';
        }
        if (abs($val - round($val)) < 0.000001) {
            return (string) (int) round($val);
        }

        return number_format($val, 2, '.', '');
    }

    /**
     * @param  object{combinacion_codigo?:mixed,combinacion_nombre?:mixed,color_codigo_m?:mixed,color_nombre?:mixed}  $row
     * @return array{0:string,1:string}
     */
    public static function colorDesdeFila(object $row): array
    {
        $colorCodigo = trim((string) ($row->combinacion_codigo ?? ''));
        $colorDesc = trim((string) ($row->combinacion_nombre ?? ''));
        if ($colorCodigo === '') {
            $colorCodigo = trim((string) ($row->color_codigo_m ?? ''));
            $colorDesc = trim((string) ($row->color_nombre ?? ''));
        }
        if ($colorCodigo === '') {
            $colorCodigo = '0';
        }

        return [$colorCodigo, $colorDesc];
    }

    /**
     * Columna de talle del informe de stock del local.
     * "0" es sin talle. Una medida no numérica conserva el texto.
     */
    public static function medidaKeyDesdeFila(object $row): string
    {
        $medidaNorm = self::normalizarMedida($row->medida ?? null, $row->medida_nombre ?? null);
        $medida = is_numeric($medidaNorm) ? (int) $medidaNorm : 0;
        if (! is_numeric($medidaNorm) && $medidaNorm !== 0 && $medidaNorm !== '0') {
            return (string) $medidaNorm;
        }

        return (string) ($medida > 0 ? $medida : 0);
    }

    /**
     * Tipos que se pueden filtrar en el informe: los de stock y los de venta
     * que ya generaron un movimiento. Una abreviatura, un renglón.
     *
     * @return list<array{abreviatura:string,nombre:string}>
     */
    public static function catalogoTiposComprobante(): array
    {
        if (self::$catalogoTiposComprobante !== null) {
            return self::$catalogoTiposComprobante;
        }

        /** @var array<string, array{abreviatura:string,nombre:string}> $map */
        $map = [];

        $stock = DB::table('tipotransaccion_stock')
            ->whereNull('deleted_at')
            ->where('abreviatura', '!=', '')
            ->orderBy('abreviatura')
            ->get(['abreviatura', 'nombre']);
        foreach ($stock as $row) {
            self::sumarTipoCatalogo($map, (string) $row->abreviatura, (string) $row->nombre);
        }

        $ventas = DB::table('articulo_movimiento as am')
            ->join('tipotransaccion as tt', 'tt.id', '=', 'am.tipotransaccion_id')
            ->whereNull('tt.deleted_at')
            ->where('tt.abreviatura', '!=', '')
            ->groupBy('tt.abreviatura', 'tt.nombre')
            ->orderBy('tt.abreviatura')
            ->get(['tt.abreviatura', 'tt.nombre']);
        foreach ($ventas as $row) {
            self::sumarTipoCatalogo($map, (string) $row->abreviatura, (string) $row->nombre);
        }

        ksort($map, SORT_STRING);
        self::$catalogoTiposComprobante = array_values($map);

        return self::$catalogoTiposComprobante;
    }

    /**
     * @return array{abreviatura:string,nombre:string}|null
     */
    public static function buscarTipoComprobante(string $codigo): ?array
    {
        $codigo = strtoupper(trim($codigo));
        if ($codigo === '') {
            return null;
        }
        foreach (self::catalogoTiposComprobante() as $fila) {
            if ($fila['abreviatura'] === $codigo) {
                return $fila;
            }
        }

        return null;
    }

    /**
     * Tipo de comprobante (misma lógica que kardex / RecuentoMovimientosArticuloSupport).
     */
    public static function tipoComprobanteDesdeFila(object $row): string
    {
        $tipoVenta = trim((string) ($row->tipo_venta_abreviatura ?? $row->tipo_venta_nombre ?? ''));
        if (! empty($row->venta_id) && $tipoVenta !== '') {
            return $tipoVenta;
        }

        return trim((string) ($row->tipo_abreviatura ?: $row->tipo_nombre ?: '—')) ?: '—';
    }

    /**
     * Número / código de comprobante (venta, mov. stock o concepto).
     */
    public static function numeroComprobanteDesdeFila(object $row): string
    {
        $ventaCodigo = trim((string) ($row->venta_codigo ?? ''));
        if ($ventaCodigo !== '') {
            return $ventaCodigo;
        }
        $movCodigo = trim((string) ($row->movimiento_codigo ?? ''));
        if ($movCodigo !== '') {
            return $movCodigo;
        }
        $concepto = trim((string) ($row->concepto ?? ''));

        return $concepto !== '' ? $concepto : '—';
    }

    /**
     * @param  array<string, array{abreviatura:string,nombre:string}>  $map
     */
    private static function sumarTipoCatalogo(array &$map, string $abreviatura, string $nombre): void
    {
        $codigo = strtoupper(trim($abreviatura));
        if ($codigo === '' || isset($map[$codigo])) {
            return;
        }
        $map[$codigo] = [
            'abreviatura' => $codigo,
            'nombre' => trim($nombre),
        ];
    }
}
