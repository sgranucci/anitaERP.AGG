<?php

namespace App\Support\Ventas\Ferli;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Asociación OT cliente → OT / lote de stock.
 *
 * Solo vale si es la misma pieza (artículo + combinación). Caso 30808/31169:
 * el empaque de ATENEA imprimía Kantcheff con XOANA/BELLA PIN ligados por error.
 */
final class OrdentrabajoStockAsociacionSupport
{
    public static function firma(int $articuloId, int $combinacionId): string
    {
        return $articuloId.'|'.$combinacionId;
    }

    /**
     * Firmas artículo|combinación de los renglones de una OT (por código o id).
     *
     * @return list<string>
     */
    public static function firmasDeOt(string $codigoOt): array
    {
        $codigo = trim($codigoOt);
        if ($codigo === '' || $codigo === '0') {
            return [];
        }

        $otId = (int) DB::table('ordentrabajo')
            ->where(function ($q) use ($codigo) {
                $q->where('codigo', $codigo)
                    ->orWhere('id', (int) $codigo);
            })
            ->value('id');
        if ($otId <= 0) {
            return [];
        }

        return DB::table('ordentrabajo_combinacion_talle as oct')
            ->join('pedido_combinacion_talle as pct', 'pct.id', '=', 'oct.pedido_combinacion_talle_id')
            ->join('pedido_combinacion as pc', 'pc.id', '=', 'pct.pedido_combinacion_id')
            ->where('oct.ordentrabajo_id', $otId)
            ->get(['pc.articulo_id', 'pc.combinacion_id'])
            ->map(static fn ($row) => self::firma((int) $row->articulo_id, (int) $row->combinacion_id))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Si el código es una OT con renglones, el artículo/combinación deben coincidir.
     * Si no hay OT (lote importado) o la OT aún no tiene renglones, no corta.
     */
    public static function errorSiNoCoincideConOtStock(
        string $codigoOtStock,
        int $articuloId,
        int $combinacionId
    ): ?string {
        $codigo = trim($codigoOtStock);
        if ($codigo === '' || $codigo === '0' || $articuloId <= 0 || $combinacionId <= 0) {
            return null;
        }

        $firmas = self::firmasDeOt($codigo);
        if ($firmas === []) {
            return null;
        }

        $firma = self::firma($articuloId, $combinacionId);
        if (in_array($firma, $firmas, true)) {
            return null;
        }

        // Lotes importados comparten numeración con OT viejas (lote 2122 SINNAI vs OT 2122 CUORE).
        if (self::loteTieneAltaDeLaPieza($codigo, $articuloId, $combinacionId)) {
            return null;
        }

        $etiquetaStock = self::etiquetaFirma($firmas[0] ?? '');
        $etiquetaLinea = self::etiquetaArticuloCombinacion($articuloId, $combinacionId);

        return 'La OT / lote de stock '.$codigo.' es '.$etiquetaStock
            .'; no se puede asociar '.$etiquetaLinea.'.';
    }

    public static function assertCoincideConOtStock(
        string $codigoOtStock,
        int $articuloId,
        int $combinacionId
    ): void {
        $error = self::errorSiNoCoincideConOtStock($codigoOtStock, $articuloId, $combinacionId);
        if ($error !== null) {
            throw new RuntimeException($error);
        }
    }

    /**
     * Arma tickets de empaque de OT asociadas a una OT de stock.
     * Descarta renglones de otra pieza, OT ya facturadas y líneas ya impresas por división.
     *
     * @param  list<string>  $firmasStock
     * @param  list<array{
     *     ordentrabajo_id: int,
     *     ordentrabajo_codigo: string,
     *     cliente_nombre: string,
     *     pedido_codigo: string,
     *     pedido_combinacion_id: int,
     *     articulo_id: int,
     *     combinacion_id: int,
     *     articulo: string,
     *     sku: string,
     *     combinacion: string,
     *     talle: string,
     *     cantidad: float
     * }>  $lineas
     * @param  array<int, true>  $otFacturadas
     * @param  array<int, true>  $pcYaImpresos
     * @return list<array{
     *     codigo_ot: string,
     *     codigo_ot_stock: string,
     *     pedido: string,
     *     cliente: string,
     *     articulo: string,
     *     sku: string,
     *     combinacion: string,
     *     medidas: list<array{nombretalle: string, cantidad: float}>,
     *     pares: float
     * }>
     */
    public static function armarTicketsAsociadas(
        string $codigoOtStock,
        array $firmasStock,
        array $lineas,
        array $otFacturadas = [],
        array $pcYaImpresos = []
    ): array {
        $codigoStock = trim($codigoOtStock);
        if ($codigoStock === '' || $firmasStock === [] || $lineas === []) {
            return [];
        }

        $firmasOk = array_fill_keys($firmasStock, true);
        /** @var array<string, array<string, mixed>> $grupos */
        $grupos = [];

        foreach ($lineas as $linea) {
            if (! is_array($linea)) {
                continue;
            }

            $otId = (int) ($linea['ordentrabajo_id'] ?? 0);
            if ($otId <= 0 || isset($otFacturadas[$otId])) {
                continue;
            }

            $pcId = (int) ($linea['pedido_combinacion_id'] ?? 0);
            if ($pcId > 0 && isset($pcYaImpresos[$pcId])) {
                continue;
            }

            $articuloId = (int) ($linea['articulo_id'] ?? 0);
            $combinacionId = (int) ($linea['combinacion_id'] ?? 0);
            $firma = self::firma($articuloId, $combinacionId);
            if (! isset($firmasOk[$firma])) {
                continue;
            }

            $cantidad = (float) ($linea['cantidad'] ?? 0);
            if ($cantidad <= 0.0001) {
                continue;
            }

            $codigoOt = trim((string) ($linea['ordentrabajo_codigo'] ?? ''));
            if ($codigoOt === '') {
                $codigoOt = (string) $otId;
            }
            $pedido = trim((string) ($linea['pedido_codigo'] ?? ''));
            $clave = $codigoOt.'|'.$pedido.'|'.$firma;
            if (! isset($grupos[$clave])) {
                $grupos[$clave] = [
                    'codigo_ot' => $codigoOt,
                    'codigo_ot_stock' => $codigoStock,
                    'pedido' => $pedido,
                    'cliente' => trim((string) ($linea['cliente_nombre'] ?? '')),
                    'articulo' => trim((string) ($linea['articulo'] ?? '')),
                    'sku' => trim((string) ($linea['sku'] ?? '')),
                    'combinacion' => trim((string) ($linea['combinacion'] ?? '')),
                    'medidas' => [],
                    'pares' => 0.0,
                ];
            }

            $talle = trim((string) ($linea['talle'] ?? ''));
            $grupos[$clave]['medidas'][] = [
                'nombretalle' => $talle,
                'cantidad' => $cantidad,
            ];
            $grupos[$clave]['pares'] += $cantidad;
        }

        return array_values($grupos);
    }

    /**
     * Mismo bucket que OtBucketSaldoSupport: el lote, o la OT con lote 0
     * (el reemplazo por Excel dio altas de otro color dentro de la OT de stock).
     */
    private static function loteTieneAltaDeLaPieza(string $codigo, int $articuloId, int $combinacionId): bool
    {
        $otId = (int) (DB::table('ordentrabajo')->where('codigo', $codigo)->value('id') ?? 0);

        return DB::table('articulo_movimiento')
            ->where('articulo_id', $articuloId)
            ->where('combinacion_id', $combinacionId)
            ->where('cantidad', '>', 0)
            ->where(static function ($q) use ($codigo, $otId): void {
                $q->where('lote', $codigo);
                if ($otId > 0) {
                    $q->orWhere(static function ($ot) use ($otId): void {
                        $ot->where('ordentrabajo_id', $otId)->whereIn('lote', ['0', 0]);
                    });
                }
            })
            ->exists();
    }

    private static function etiquetaFirma(string $firma): string
    {
        $partes = explode('|', $firma);
        if (count($partes) !== 2) {
            return $firma !== '' ? $firma : '(sin artículo)';
        }

        return self::etiquetaArticuloCombinacion((int) $partes[0], (int) $partes[1]);
    }

    private static function etiquetaArticuloCombinacion(int $articuloId, int $combinacionId): string
    {
        $articulo = DB::table('articulo')->where('id', $articuloId)->first(['sku', 'descripcion']);
        $combinacion = DB::table('combinacion')->where('id', $combinacionId)->value('nombre');

        $sku = trim((string) ($articulo->sku ?? ''));
        $nombre = trim((string) ($articulo->descripcion ?? ''));
        $comb = trim((string) ($combinacion ?? ''));

        $pieza = trim(($sku !== '' ? $sku.' ' : '').$nombre);
        if ($pieza === '') {
            $pieza = 'artículo '.$articuloId;
        }
        if ($comb !== '') {
            $pieza .= ' / '.$comb;
        }

        return $pieza;
    }
}
