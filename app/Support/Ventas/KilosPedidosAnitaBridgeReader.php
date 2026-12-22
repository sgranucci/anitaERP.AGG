<?php

namespace App\Support\Ventas;

use App\ApiAnita;
use App\Models\Stock\Articulo;
use RuntimeException;

/**
 * Lectura bridge de pendmae + pendmov para el mail y los reportes de kilos El Bierzo.
 * Equivale al recorrido batch de l-pedkilo -b (REPARTO_AGRUP + TOTAL, kilos teóricos).
 *
 * No hace JOIN de tres tablas en Informix: en El Bierzo `pendmae,pendmov,stkmae`
 * cuelga el bridge (timeout 300s / 0 bytes). Se lee cabecera y luego líneas por nro
 * (mismo patrón que PedidoImportarDesdeAnitaService). stkmae no se pide: categoría /
 * descripción / envase salen del ERP en el fallback / mail merge.
 */
final class KilosPedidosAnitaBridgeReader
{
    /**
     * Estados Anita de cabecera a excluir (SUSPENDIDO / ANULADO en l-pedkilo).
     * En El Bierzo penm_estado es numérico: 4 suspendido, 7 anulado. A/S son el legado.
     */
    private const ESTADOS_EXCLUIDOS = ['A', 'S', '4', '7'];

    /** Tamaño de lote para `penv_nro IN (...)` (equilibrio bridge vs. volumen). */
    private const LOTE_NROS = 30;

    private const CURL_TIMEOUT = 25;

    /**
     * @param  array{fecha_desde: string, fecha_hasta: string, reparto_desde?: string, reparto_hasta?: string}  $filtros
     * @return list<object>
     */
    public function listarLineas(array $filtros): array
    {
        $desde = $this->fechaYmdAAnita((string) ($filtros['fecha_desde'] ?? ''));
        $hasta = $this->fechaYmdAAnita((string) ($filtros['fecha_hasta'] ?? ''));
        if ($desde <= 0 || $hasta <= 0) {
            return [];
        }
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $cabeceras = $this->listarCabeceras($desde, $hasta, (string) ($filtros['reparto_desde'] ?? ''), (string) ($filtros['reparto_hasta'] ?? ''));
        if ($cabeceras === []) {
            return [];
        }

        $porNro = [];
        $nros = [];
        foreach ($cabeceras as $cab) {
            $nro = (int) round($this->numero($cab->penm_nro ?? 0));
            if ($nro <= 0) {
                continue;
            }
            $porNro[$nro] = $cab;
            $nros[$nro] = true;
        }
        $nros = array_keys($nros);
        if ($nros === []) {
            return [];
        }

        $movimientos = $this->listarMovimientosPorNros($nros);
        $filas = [];
        foreach ($movimientos as $mov) {
            $nro = (int) round($this->numero($mov->penv_nro ?? 0));
            $cab = $porNro[$nro] ?? null;
            if ($cab === null) {
                continue;
            }
            $estado = strtoupper(trim((string) ($cab->penm_estado ?? '')));
            if ($estado !== '' && in_array($estado, self::ESTADOS_EXCLUIDOS, true)) {
                continue;
            }
            $sku = trim((string) ($mov->penv_articulo ?? ''));
            if ($sku === '' || strncasecmp($sku, 'texto', 5) === 0) {
                continue;
            }
            if (! KiloPedidoListadoFiltros::pasaFiltroArticuloSku(
                $sku,
                (string) ($filtros['articulo_desde'] ?? ''),
                (string) ($filtros['articulo_hasta'] ?? ''),
            )) {
                continue;
            }
            if (! $this->pasaRepartoLinea($cab, $mov, (string) ($filtros['reparto_desde'] ?? ''), (string) ($filtros['reparto_hasta'] ?? ''))) {
                continue;
            }

            $filas[] = (object) array_merge((array) $cab, (array) $mov, [
                'stkm_agrupacion' => '',
                'stkm_unidad_xenv' => 0,
                'stkm_desc' => '',
            ]);
        }

        $this->hidratarDesdeArticuloErp($filas);

        usort($filas, static function ($a, $b) {
            $sku = strcmp((string) ($a->penv_articulo ?? ''), (string) ($b->penv_articulo ?? ''));
            if ($sku !== 0) {
                return $sku;
            }
            $rep = ((int) round((float) ($a->penv_reparto ?? 0))) <=> ((int) round((float) ($b->penv_reparto ?? 0)));
            if ($rep !== 0) {
                return $rep;
            }

            return ((int) round((float) ($a->penv_orden ?? 0))) <=> ((int) round((float) ($b->penv_orden ?? 0)));
        });

        return $filas;
    }

    /**
     * @return list<object>
     */
    private function listarCabeceras(int $desde, int $hasta, string $repartoDesde, string $repartoHasta): array
    {
        $where = " WHERE penm_tipo='PED' AND penm_letra='X'"
            ." AND penm_fecha_ent BETWEEN {$desde} AND {$hasta}"
            .$this->whereRepartoCabecera($repartoDesde, $repartoHasta);

        $api = new ApiAnita();
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'pendmae',
            'campos' => '
                penm_tipo, penm_letra, penm_sucursal, penm_nro, penm_cliente, penm_estado, penm_fecha_ent, penm_expreso
            ',
            'whereArmado' => $where,
            'curl_timeout' => self::CURL_TIMEOUT,
        ]));
        if (($parsed['error_lectura'] ?? null) !== null) {
            throw new RuntimeException('No se pudieron leer kilos Anita (pendmae): '.$parsed['error_lectura']);
        }

        return $parsed['filas'];
    }

    /**
     * @param  list<int>  $nros
     * @return list<object>
     */
    private function listarMovimientosPorNros(array $nros): array
    {
        $api = new ApiAnita();
        $out = [];
        foreach (array_chunk($nros, self::LOTE_NROS) as $lote) {
            $lista = implode(',', array_map('intval', $lote));
            $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
                'acc' => 'list',
                'sistema' => 'ventas',
                'tabla' => 'pendmov',
                'campos' => '
                    penv_tipo, penv_letra, penv_sucursal, penv_nro, penv_orden,
                    penv_reparto, penv_articulo, penv_pieza, penv_cantidad, penv_kilos_reales
                ',
                'whereArmado' => " WHERE penv_tipo='PED' AND penv_letra='X' AND penv_sucursal=1"
                    ." AND penv_nro IN ({$lista})",
                'curl_timeout' => self::CURL_TIMEOUT,
            ]));
            if (($parsed['error_lectura'] ?? null) !== null) {
                throw new RuntimeException('No se pudieron leer kilos Anita (pendmov): '.$parsed['error_lectura']);
            }
            foreach ($parsed['filas'] as $row) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * Acota cabeceras por penm_expreso cuando hay rango/lista.
     * Evita leer miles de líneas si el reparto no tiene pedidos (caso IMAZ 103 vacío).
     * Líneas con penv_reparto distinto del expreso de otra cabecera quedan fuera
     * (mismo criterio práctico que el import por expreso).
     */
    private function whereRepartoCabecera(string $desde, string $hasta): string
    {
        [$desde, $hasta] = KiloPedidoListadoFiltros::normalizarRangoRepartos($desde, $hasta);
        if ($desde === '' && $hasta === '') {
            return '';
        }

        if (KiloPedidoListadoFiltros::esListaRepartos($desde)) {
            $nums = [];
            foreach (KiloPedidoListadoFiltros::parseListaRepartos($desde) as $codigo) {
                $n = KiloPedidoListadoFiltros::codigoRepartoANumero($codigo);
                if ($n !== null) {
                    $nums[] = $n;
                }
            }
            $nums = array_values(array_unique($nums));
            if ($nums === []) {
                return '';
            }

            return ' AND penm_expreso IN ('.implode(',', $nums).')';
        }

        $desdeNum = KiloPedidoListadoFiltros::codigoRepartoANumero($desde !== '' ? $desde : '1') ?? 1;
        $hastaNum = KiloPedidoListadoFiltros::codigoRepartoANumero($hasta !== '' ? $hasta : '999999') ?? 999999;
        if ($desdeNum > $hastaNum) {
            [$desdeNum, $hastaNum] = [$hastaNum, $desdeNum];
        }
        if ($hasta === '' || KiloPedidoListadoFiltros::esRepartoHastaAbierto($hasta)) {
            return ' AND penm_expreso = '.$desdeNum;
        }

        return " AND penm_expreso BETWEEN {$desdeNum} AND {$hastaNum}";
    }

    private function pasaRepartoLinea(object $cab, object $mov, string $desde, string $hasta): bool
    {
        [$desde, $hasta] = KiloPedidoListadoFiltros::normalizarRangoRepartos($desde, $hasta);
        if ($desde === '' && $hasta === '') {
            return true;
        }

        $repartoMov = (int) round($this->numero($mov->penv_reparto ?? 0));
        $repartoCab = (int) round($this->numero($cab->penm_expreso ?? 0));
        $codigo = $repartoMov > 0 ? (string) $repartoMov : ($repartoCab > 0 ? (string) $repartoCab : '');
        if ($codigo === '') {
            return false;
        }

        if (KiloPedidoListadoFiltros::esListaRepartos($desde)) {
            foreach (KiloPedidoListadoFiltros::parseListaRepartos($desde) as $item) {
                $itemNum = KiloPedidoListadoFiltros::codigoRepartoANumero($item);
                $codigoNum = KiloPedidoListadoFiltros::codigoRepartoANumero($codigo);
                if ($itemNum !== null && $codigoNum !== null && $itemNum === $codigoNum) {
                    return true;
                }
            }

            return false;
        }

        $desdeNum = KiloPedidoListadoFiltros::codigoRepartoANumero($desde);
        if ($desdeNum === null) {
            return true;
        }
        $codigoNum = KiloPedidoListadoFiltros::codigoRepartoANumero($codigo);
        if ($codigoNum === null) {
            return false;
        }
        $hastaNum = KiloPedidoListadoFiltros::codigoRepartoANumero($hasta);
        if ($hasta === '' || $hastaNum === null || KiloPedidoListadoFiltros::esRepartoHastaAbierto($hasta)) {
            return $codigoNum === $desdeNum;
        }
        if ($desdeNum > $hastaNum) {
            [$desdeNum, $hastaNum] = [$hastaNum, $desdeNum];
        }

        return $codigoNum >= $desdeNum && $codigoNum <= $hastaNum;
    }

    /**
     * Completa descripción / agrupación / unidadesxenvase desde el ERP (evita JOIN a stkmae).
     *
     * @param  list<object>  $filas
     */
    private function hidratarDesdeArticuloErp(array $filas): void
    {
        if ($filas === []) {
            return;
        }

        $skus = [];
        foreach ($filas as $fila) {
            $sku = trim((string) ($fila->penv_articulo ?? ''));
            if ($sku !== '') {
                $skus[$sku] = true;
                $sinCeros = ltrim($sku, '0');
                if ($sinCeros !== '' && $sinCeros !== $sku) {
                    $skus[$sinCeros] = true;
                }
            }
        }
        if ($skus === []) {
            return;
        }

        $map = [];
        $articulos = Articulo::query()
            ->with('categorias:id,codigo')
            ->whereIn('sku', array_keys($skus))
            ->get(['id', 'sku', 'descripcion', 'categoria_id', 'unidadesxenvase']);
        foreach ($articulos as $articulo) {
            foreach ([$articulo->sku, ltrim((string) $articulo->sku, '0')] as $clave) {
                $clave = trim((string) $clave);
                if ($clave !== '' && ! isset($map[$clave])) {
                    $map[$clave] = $articulo;
                }
            }
        }

        foreach ($filas as $fila) {
            $sku = trim((string) ($fila->penv_articulo ?? ''));
            $articulo = $map[$sku] ?? $map[ltrim($sku, '0')] ?? null;
            if ($articulo === null) {
                continue;
            }
            $fila->stkm_desc = (string) $articulo->descripcion;
            $fila->stkm_unidad_xenv = (float) ($articulo->unidadesxenvase ?? 0);
            $fila->stkm_agrupacion = (string) ($articulo->categorias->codigo ?? '');
        }
    }

    private function fechaYmdAAnita(string $ymd): int
    {
        $ymd = trim($ymd);
        if ($ymd === '') {
            return 0;
        }
        if (preg_match('/^\d{8}$/', $ymd)) {
            return (int) $ymd;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) {
            return (int) ($m[1].$m[2].$m[3]);
        }

        return 0;
    }

    private function numero(mixed $valor): float
    {
        if (is_numeric($valor)) {
            return (float) $valor;
        }
        $texto = str_replace(',', '.', trim((string) $valor));

        return is_numeric($texto) ? (float) $texto : 0.0;
    }
}
