<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Stock\Recepcion_Proveedor;
use App\Support\Stock\MovimientoStockVisibilidadSupport;
use App\Support\Stock\RecepcionProveedorEstados;
use App\Support\Stock\TransferenciaMercaderiaEstados;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * TRA confirmadas posteriores a cada línea de COM, hasta la siguiente COM
 * confirmada del mismo artículo, empresa y depósito.
 *
 * La TRA no guarda vínculo con la recepción: la asociación es por artículo de
 * origen, depósito de salida y fechas.
 */
final class OrdencompraRecepcionTraAsociadaSupport
{
    /**
     * @param  Collection<int, Recepcion_Proveedor>  $recepciones
     * @param  list<array<string, mixed>>  $items
     */
    public static function adjuntar(Collection $recepciones, array &$items): void
    {
        $anclas = self::armarAnclas($recepciones);
        if ($anclas === []) {
            foreach ($items as &$item) {
                foreach ($item['lineas'] as &$linea) {
                    $linea['tras'] = [];
                    $linea['tra_cantidad'] = 0;
                }
                unset($linea);
            }
            unset($item);

            return;
        }

        $siguientes = self::siguientesComPorAncla($anclas);
        $trasPorAncla = self::trasPorAncla($anclas, $siguientes);
        $puedeConsultar = MovimientoStockVisibilidadSupport::puedeConsultarTransferencia();

        foreach ($items as &$item) {
            foreach ($item['lineas'] as &$linea) {
                $rpaId = (int) ($linea['id'] ?? 0);
                $tras = $trasPorAncla[$rpaId] ?? [];
                if (! $puedeConsultar) {
                    foreach ($tras as &$tra) {
                        $tra['url_consulta'] = null;
                    }
                    unset($tra);
                }
                $linea['tras'] = $tras;
                $linea['tra_cantidad'] = count($tras);
            }
            unset($linea);
        }
        unset($item);
    }

    /**
     * @return array<int, list<array<string, mixed>>>
     */
    public static function mapaPorLinea(Recepcion_Proveedor $recepcion): array
    {
        $recepcion->loadMissing('recepcion_proveedor_articulos');
        $items = [[
            'lineas' => $recepcion->recepcion_proveedor_articulos
                ->map(static fn ($linea): array => [
                    'id' => (int) $linea->id,
                    'tras' => [],
                    'tra_cantidad' => 0,
                ])
                ->all(),
        ]];
        self::adjuntar(collect([$recepcion]), $items);

        $out = [];
        foreach ($items[0]['lineas'] as $linea) {
            $out[(int) $linea['id']] = $linea['tras'] ?? [];
        }

        return $out;
    }

    /**
     * @param  Collection<int, Recepcion_Proveedor>  $recepciones
     * @return list<array{
     *     rpa_id: int,
     *     recepcion_id: int,
     *     fecha: string,
     *     empresa_id: int,
     *     deposito_id: int,
     *     articulo_id: int,
     *     articulo_ids: list<int>
     * }>
     */
    private static function armarAnclas(Collection $recepciones): array
    {
        $anclas = [];

        foreach ($recepciones as $rec) {
            if ((string) $rec->tipo !== Recepcion_Proveedor::TIPO_RECEPCION) {
                continue;
            }
            if ((string) $rec->estado !== RecepcionProveedorEstados::CONFIRMADA) {
                continue;
            }

            $fecha = $rec->fecha?->format('Y-m-d');
            $empresaId = (int) ($rec->empresa_id ?? 0);
            if ($fecha === null || $fecha === '' || $empresaId <= 0) {
                continue;
            }

            foreach ($rec->recepcion_proveedor_articulos as $linea) {
                $articuloId = (int) ($linea->articulo_id ?? 0);
                $depositoId = (int) ($linea->deposito_id ?: $rec->deposito_id ?: 0);
                if ($articuloId <= 0 || $depositoId <= 0 || (float) ($linea->cantidad ?? 0) <= 0) {
                    continue;
                }

                $articuloIds = [$articuloId];
                $stockId = (int) ($linea->articulo_stock_id ?? 0);
                if ($stockId > 0 && $stockId !== $articuloId) {
                    $articuloIds[] = $stockId;
                }

                $anclas[] = [
                    'rpa_id' => (int) $linea->id,
                    'recepcion_id' => (int) $rec->id,
                    'fecha' => $fecha,
                    'empresa_id' => $empresaId,
                    'deposito_id' => $depositoId,
                    'articulo_id' => $articuloId,
                    'articulo_ids' => $articuloIds,
                ];
            }
        }

        return $anclas;
    }

    /**
     * @param  list<array<string, mixed>>  $anclas
     * @return array<int, array{fecha: string, recepcion_id: int}|null>
     */
    private static function siguientesComPorAncla(array $anclas): array
    {
        $articuloIds = array_values(array_unique(array_map(
            static fn (array $a): int => (int) $a['articulo_id'],
            $anclas
        )));
        $empresaIds = array_values(array_unique(array_map(
            static fn (array $a): int => (int) $a['empresa_id'],
            $anclas
        )));
        $fechaMin = min(array_map(static fn (array $a): string => (string) $a['fecha'], $anclas));

        $coms = DB::table('recepcion_proveedor_articulo as rpa')
            ->join('recepcion_proveedor as rp', 'rp.id', '=', 'rpa.recepcion_proveedor_id')
            ->where('rp.tipo', Recepcion_Proveedor::TIPO_RECEPCION)
            ->where('rp.estado', RecepcionProveedorEstados::CONFIRMADA)
            ->whereIn('rp.empresa_id', $empresaIds)
            ->whereIn('rpa.articulo_id', $articuloIds)
            ->where('rpa.cantidad', '>', 0)
            ->where('rp.fecha', '>=', $fechaMin)
            ->orderBy('rp.fecha')
            ->orderBy('rp.id')
            ->get([
                'rpa.articulo_id',
                'rpa.deposito_id as deposito_linea_id',
                'rp.deposito_id as deposito_cabecera_id',
                'rp.empresa_id',
                'rp.fecha',
                'rp.id as recepcion_id',
            ]);

        $porClave = [];
        foreach ($coms as $com) {
            $depositoId = (int) ($com->deposito_linea_id ?: $com->deposito_cabecera_id ?: 0);
            if ($depositoId <= 0) {
                continue;
            }
            $clave = self::claveVentana((int) $com->empresa_id, (int) $com->articulo_id, $depositoId);
            $porClave[$clave][] = [
                'fecha' => substr((string) $com->fecha, 0, 10),
                'recepcion_id' => (int) $com->recepcion_id,
            ];
        }

        $out = [];
        foreach ($anclas as $ancla) {
            $clave = self::claveVentana(
                (int) $ancla['empresa_id'],
                (int) $ancla['articulo_id'],
                (int) $ancla['deposito_id']
            );
            $siguiente = null;
            foreach ($porClave[$clave] ?? [] as $com) {
                if ($com['fecha'] > $ancla['fecha']
                    || ($com['fecha'] === $ancla['fecha'] && $com['recepcion_id'] > $ancla['recepcion_id'])
                ) {
                    $siguiente = $com;
                    break;
                }
            }
            $out[(int) $ancla['rpa_id']] = $siguiente;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $anclas
     * @param  array<int, array{fecha: string, recepcion_id: int}|null>  $siguientes
     * @return array<int, list<array<string, mixed>>>
     */
    private static function trasPorAncla(array $anclas, array $siguientes): array
    {
        $articuloIds = [];
        foreach ($anclas as $ancla) {
            foreach ($ancla['articulo_ids'] as $id) {
                $articuloIds[(int) $id] = true;
            }
        }
        $articuloIds = array_map('intval', array_keys($articuloIds));
        $empresaIds = array_values(array_unique(array_map(
            static fn (array $a): int => (int) $a['empresa_id'],
            $anclas
        )));
        $depositoIds = array_values(array_unique(array_map(
            static fn (array $a): int => (int) $a['deposito_id'],
            $anclas
        )));
        $fechaMin = min(array_map(static fn (array $a): string => (string) $a['fecha'], $anclas));

        $filas = DB::table('transferencia_mercaderia_articulo as tma')
            ->join('transferencia_mercaderia as tm', 'tm.id', '=', 'tma.transferencia_mercaderia_id')
            ->leftJoin('articulo as ao', 'ao.id', '=', 'tma.articulo_origen_id')
            ->leftJoin('articulo as ad', 'ad.id', '=', 'tma.articulo_destino_id')
            ->leftJoin('unidadmedida as uo', 'uo.id', '=', 'ao.unidadmedida_id')
            ->leftJoin('unidadmedida as ud', 'ud.id', '=', 'ad.unidadmedida_id')
            ->leftJoin('depmae as dpo', 'dpo.id', '=', 'tm.deposito_origen_id')
            ->leftJoin('depmae as dpd', 'dpd.id', '=', 'tm.deposito_destino_id')
            ->where('tm.estado', TransferenciaMercaderiaEstados::CONFIRMADA)
            ->whereIn('tm.empresa_id', $empresaIds)
            ->whereIn('tm.deposito_origen_id', $depositoIds)
            ->whereIn('tma.articulo_origen_id', $articuloIds)
            ->where('tm.fecha', '>=', $fechaMin)
            ->orderBy('tm.fecha')
            ->orderBy('tm.id')
            ->orderBy('tma.item')
            ->get([
                'tma.id as tma_id',
                'tm.id as tm_id',
                'tm.codigo',
                'tm.fecha',
                'tm.estado',
                'tm.empresa_id',
                'tm.deposito_origen_id',
                'tma.articulo_origen_id',
                'tma.articulo_destino_id',
                'tma.cantidad_origen',
                'tma.cantidad_destino',
                'tma.coeficienteconversion',
                'tma.fl_conversion_formula',
                'tma.precio_costo_origen',
                'tma.precio_costo_destino',
                'ao.sku as sku_origen',
                'ad.sku as sku_destino',
                'uo.abreviatura as um_origen',
                'ud.abreviatura as um_destino',
                'dpo.codigo as deposito_origen_codigo',
                'dpo.nombre as deposito_origen_nombre',
                'dpd.codigo as deposito_destino_codigo',
                'dpd.nombre as deposito_destino_nombre',
            ]);

        $out = [];
        foreach ($anclas as $ancla) {
            $rpaId = (int) $ancla['rpa_id'];
            $siguiente = $siguientes[$rpaId] ?? null;
            $hastaExclusiva = is_array($siguiente) ? (string) $siguiente['fecha'] : null;
            $idsOrigen = array_fill_keys($ancla['articulo_ids'], true);
            $tras = [];

            foreach ($filas as $fila) {
                if ((int) $fila->empresa_id !== (int) $ancla['empresa_id']) {
                    continue;
                }
                if ((int) $fila->deposito_origen_id !== (int) $ancla['deposito_id']) {
                    continue;
                }
                if (! isset($idsOrigen[(int) $fila->articulo_origen_id])) {
                    continue;
                }

                $fechaTra = substr((string) $fila->fecha, 0, 10);
                if ($fechaTra < $ancla['fecha']) {
                    continue;
                }
                if ($hastaExclusiva !== null && $fechaTra >= $hastaExclusiva) {
                    continue;
                }

                $tras[] = [
                    'id' => (int) $fila->tm_id,
                    'linea_id' => (int) $fila->tma_id,
                    'codigo' => (string) ($fila->codigo ?? ''),
                    'fecha' => $fechaTra,
                    'estado' => (string) ($fila->estado ?? ''),
                    'deposito_origen' => self::etiquetaDeposito(
                        $fila->deposito_origen_codigo ?? null,
                        $fila->deposito_origen_nombre ?? null
                    ),
                    'deposito_destino' => self::etiquetaDeposito(
                        $fila->deposito_destino_codigo ?? null,
                        $fila->deposito_destino_nombre ?? null
                    ),
                    'sku_origen' => (string) ($fila->sku_origen ?? ''),
                    'sku_destino' => (string) ($fila->sku_destino ?? ''),
                    'um_origen' => (string) ($fila->um_origen ?? ''),
                    'um_destino' => (string) ($fila->um_destino ?? ''),
                    'cantidad_origen' => (float) $fila->cantidad_origen,
                    'cantidad_destino' => (float) $fila->cantidad_destino,
                    'coeficienteconversion' => (float) $fila->coeficienteconversion,
                    'fl_conversion_formula' => (bool) $fila->fl_conversion_formula,
                    'precio_costo_origen' => (float) $fila->precio_costo_origen,
                    'precio_costo_destino' => (float) $fila->precio_costo_destino,
                    'url_consulta' => route('consultar_transferencia_movimientostock', [
                        'id' => (int) $fila->tm_id,
                    ]),
                ];
            }

            $out[$rpaId] = $tras;
        }

        return $out;
    }

    private static function claveVentana(int $empresaId, int $articuloId, int $depositoId): string
    {
        return $empresaId.'|'.$articuloId.'|'.$depositoId;
    }

    private static function etiquetaDeposito(mixed $codigo, mixed $nombre): string
    {
        $codigo = trim((string) $codigo);
        $nombre = trim((string) $nombre);
        if ($codigo !== '' && $nombre !== '') {
            return $codigo.' — '.$nombre;
        }

        return $codigo !== '' ? $codigo : $nombre;
    }
}
