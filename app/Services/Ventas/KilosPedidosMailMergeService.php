<?php

namespace App\Services\Ventas;

use App\Models\Ventas\Transporte;
use App\Queries\Ventas\PedidoQueryInterface;
use App\Support\Ventas\KiloPedidoListadoFiltros;
use App\Support\Ventas\KilosPedidosAnitaBridgeReader;
use App\Support\Ventas\PedidoReferenciaAnitaSupport;

/**
 * Arma kilos pedidos en modo batch de l-pedkilo -b (REPARTO_AGRUP + TOTAL):
 * total por artículo en el rango de repartos, sin abrir por reparto.
 *
 * El listado publicado une ERP y Anita por pedido y artículo: si el mismo
 * pedido está en los dos, manda el ERP; si está en uno solo, se suma.
 * Los diffs siguen comparando el total de cada lado, sin ese criterio.
 * Salida aplanada con el mismo formato visual que l-pedkilo (agrupación + repartos).
 */
class KilosPedidosMailMergeService
{
    private const TOLERANCIA = 0.05;

    public function __construct(
        private readonly PedidoQueryInterface $pedidoQuery,
        private readonly KilosPedidosAnitaBridgeReader $anitaReader,
    ) {
    }

    /**
     * @param  array{fecha_desde: string, fecha_hasta: string, reparto_desde?: string, reparto_hasta?: string, estado?: string}  $filtros
     * @return array{
     *     filtros: array<string, mixed>,
     *     filas_erp: list<array<string, mixed>>,
     *     filas_anita: list<array<string, mixed>>,
     *     filas_merge: list<array<string, mixed>>,
     *     repartos: list<array{codigo: string, nombre: string, total_kilo: float}>,
     *     diffs: list<array<string, mixed>>,
     *     totales_erp: array{pieza: float, kilo: float, caja: float, pesada: float},
     *     totales_anita: array{pieza: float, kilo: float, caja: float, pesada: float},
     *     totales_merge: array{pieza: float, kilo: float, caja: float, pesada: float},
     *     cuadran: bool,
     *     anita_ok: bool,
     *     anita_error: ?string
     * }
     */
    public function generar(array $filtros): array
    {
        $filtros = array_merge([
            // Modo batch l-pedkilo -b: total por artículo (no ABRE por reparto).
            'tipolistado' => 'ARTICULO',
            'estado' => 'TODO',
            'reparto_desde' => '',
            'reparto_hasta' => '',
        ], $filtros);

        $lineasErp = $this->lineasErp($filtros);
        $anitaOk = true;
        $anitaError = null;
        $lineasAnita = [];
        try {
            $lineasAnita = $this->lineasAnita($filtros);
        } catch (\Throwable $e) {
            $anitaOk = false;
            $anitaError = $e->getMessage();
        }

        $mapErp = $this->agruparPorSku($lineasErp);
        $mapAnita = $this->agruparPorSku($lineasAnita);
        $lineasMerge = $this->mergePorPedido(
            $this->agruparPorPedidoSku($lineasErp),
            $this->agruparPorPedidoSku($lineasAnita),
        );
        $mapMerge = $this->agruparPorSku($lineasMerge);

        $claves = array_values(array_unique(array_merge(array_keys($mapErp), array_keys($mapAnita))));
        usort($claves, static function (string $a, string $b): int {
            return strnatcasecmp($a, $b);
        });

        $filasErp = [];
        $filasAnita = [];
        $filasMerge = [];
        $diffs = [];
        $totErp = $this->totalesVacios();
        $totAnita = $this->totalesVacios();
        $totMerge = $this->totalesVacios();

        foreach ($claves as $clave) {
            $erp = $mapErp[$clave] ?? null;
            $anita = $mapAnita[$clave] ?? null;

            if ($erp !== null) {
                $filasErp[] = $erp;
                $this->acumular($totErp, $erp);
            }
            if ($anita !== null) {
                $filasAnita[] = $anita;
                $this->acumular($totAnita, $anita);
            }

            $diff = $this->diffFila($clave, $erp, $anita);
            if ($diff !== null) {
                $diffs[] = $diff;
            }
        }

        foreach ($mapMerge as $merge) {
            $filasMerge[] = $merge;
            $this->acumular($totMerge, $merge);
        }

        $filasMergeAplanadas = $this->aplanarEstiloAnita($filasMerge);
        $filasErpAplanadas = $this->aplanarEstiloAnita($filasErp);
        $filasAnitaAplanadas = $this->aplanarEstiloAnita($filasAnita);

        $cuadran = $diffs === []
            && $this->totalesCasiIguales($totErp, $totAnita);

        return [
            'filtros' => $filtros,
            'filas_erp' => $filasErpAplanadas,
            'filas_anita' => $filasAnitaAplanadas,
            'filas_merge' => $filasMergeAplanadas,
            'repartos' => $this->listarRepartos($lineasMerge),
            'diffs' => $diffs,
            'totales_erp' => $totErp,
            'totales_anita' => $totAnita,
            'totales_merge' => $totMerge,
            'cuadran' => $cuadran && $anitaOk,
            'anita_ok' => $anitaOk,
            'anita_error' => $anitaError,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function lineasErp(array $filtros): array
    {
        $out = [];
        foreach ($this->pedidoQuery->findLineasKilosPedidosMailFiltros($filtros) as $row) {
            $sku = $this->normalizarSku((string) ($row->sku ?? ''));
            if ($sku === '') {
                continue;
            }
            $nro = PedidoReferenciaAnitaSupport::numero((string) ($row->codigo ?? ''));
            $pedidoId = (int) ($row->pedido_id ?? 0);
            $nroClave = $nro > 0 ? (string) $nro : 'erp:'.$pedidoId;
            $out[] = $this->linea(
                $nroClave.'|'.$this->clave($sku),
                'ERP',
                $sku,
                (string) ($row->descripcion ?? ''),
                (int) ($row->articulo_id ?? 0),
                (int) ($row->categoria_id ?? 0),
                (string) ($row->codigocategoria ?? ''),
                (string) ($row->nombrecategoria ?? ''),
                (float) ($row->total_pieza ?? 0),
                (float) ($row->total_kilo ?? 0),
                (float) ($row->total_caja ?? 0),
                0.0,
                $this->claveReparto((string) ($row->codigotransporte ?? '')),
                trim((string) ($row->nombretransporte ?? '')),
            );
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function lineasAnita(array $filtros): array
    {
        $out = [];
        foreach ($this->anitaReader->listarLineas($filtros) as $row) {
            $sku = $this->normalizarSku((string) ($row->penv_articulo ?? ''));
            if ($sku === '') {
                continue;
            }
            $nro = (int) $this->floatAnita($row->penm_nro ?? 0);
            if ($nro <= 0) {
                continue;
            }
            $pieza = $this->floatAnita($row->penv_pieza ?? 0);
            $kilo = $this->floatAnita($row->penv_cantidad ?? 0);
            $ux = $this->floatAnita($row->stkm_unidad_xenv ?? 0);
            $agrup = trim((string) ($row->stkm_agrupacion ?? ''));
            $out[] = $this->linea(
                $nro.'|'.$this->clave($sku),
                'ANITA',
                $sku,
                trim((string) ($row->stkm_desc ?? '')),
                0,
                0,
                $this->codigoAgrupacionAnita($agrup),
                '',
                $pieza,
                $kilo,
                $ux > 0.00001 ? ($pieza / $ux) : 0.0,
                $this->floatAnita($row->penv_kilos_reales ?? 0),
                $this->repartoAnita($row),
                '',
            );
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $erp
     * @param  array<string, array<string, mixed>>  $anita
     * @return list<array<string, mixed>>
     */
    private function mergePorPedido(array $erp, array $anita): array
    {
        $claves = array_values(array_unique(array_merge(array_keys($erp), array_keys($anita))));
        $out = [];
        foreach ($claves as $clave) {
            $filaErp = $erp[$clave] ?? null;
            $filaAnita = $anita[$clave] ?? null;
            if ($filaErp !== null && $filaAnita !== null) {
                $fila = $filaErp;
                $fila['fuente'] = 'AMBOS';
                $this->completarMetadata($fila, $filaAnita, false);

                $out[] = $fila;

                continue;
            }
            if ($filaErp !== null) {
                $filaErp['fuente'] = 'SOLO_ERP';
                $out[] = $filaErp;

                continue;
            }
            if ($filaAnita !== null) {
                $filaAnita['fuente'] = 'SOLO_ANITA';
                $out[] = $filaAnita;
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return array<string, array<string, mixed>>
     */
    private function agruparPorSku(array $lineas): array
    {
        $map = [];
        foreach ($lineas as $linea) {
            $clave = $this->clave((string) ($linea['sku'] ?? ''));
            if ($clave === '') {
                continue;
            }
            if (! isset($map[$clave])) {
                $map[$clave] = $linea;
                unset($map[$clave]['clave'], $map[$clave]['repartos'], $map[$clave]['reparto_codigo'], $map[$clave]['reparto_nombre']);

                continue;
            }
            $map[$clave]['total_pieza'] += (float) ($linea['total_pieza'] ?? 0);
            $map[$clave]['total_kilo'] += (float) ($linea['total_kilo'] ?? 0);
            $map[$clave]['total_caja'] += (float) ($linea['total_caja'] ?? 0);
            $map[$clave]['total_pesada'] += (float) ($linea['total_pesada'] ?? 0);
            $this->completarMetadata($map[$clave], $linea, true);
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return array<string, array<string, mixed>>
     */
    private function agruparPorPedidoSku(array $lineas): array
    {
        $map = [];
        foreach ($lineas as $linea) {
            $clave = (string) ($linea['clave'] ?? '');
            if ($clave === '') {
                continue;
            }
            if (! isset($map[$clave])) {
                $map[$clave] = $linea;
                $map[$clave]['repartos'] = [];
            } else {
                $map[$clave]['total_pieza'] += (float) ($linea['total_pieza'] ?? 0);
                $map[$clave]['total_kilo'] += (float) ($linea['total_kilo'] ?? 0);
                $map[$clave]['total_caja'] += (float) ($linea['total_caja'] ?? 0);
                $map[$clave]['total_pesada'] += (float) ($linea['total_pesada'] ?? 0);
                $this->completarMetadata($map[$clave], $linea, false);
            }
            $codigo = (string) ($linea['reparto_codigo'] ?? '');
            if (! isset($map[$clave]['repartos'][$codigo])) {
                $map[$clave]['repartos'][$codigo] = [
                    'codigo' => $codigo,
                    'nombre' => (string) ($linea['reparto_nombre'] ?? ''),
                    'kilo' => 0.0,
                ];
            }
            $map[$clave]['repartos'][$codigo]['kilo'] += (float) ($linea['total_kilo'] ?? 0);
            if ($map[$clave]['repartos'][$codigo]['nombre'] === '' && trim((string) ($linea['reparto_nombre'] ?? '')) !== '') {
                $map[$clave]['repartos'][$codigo]['nombre'] = trim((string) $linea['reparto_nombre']);
            }
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $lineasMerge
     * @return list<array{codigo: string, nombre: string, total_kilo: float}>
     */
    private function listarRepartos(array $lineasMerge): array
    {
        $acc = [];
        foreach ($lineasMerge as $linea) {
            foreach ($linea['repartos'] ?? [] as $codigo => $rep) {
                $codigo = (string) $codigo;
                if (! isset($acc[$codigo])) {
                    $acc[$codigo] = [
                        'codigo' => $codigo,
                        'nombre' => trim((string) ($rep['nombre'] ?? '')),
                        'total_kilo' => 0.0,
                    ];
                }
                $acc[$codigo]['total_kilo'] += (float) ($rep['kilo'] ?? 0);
                if ($acc[$codigo]['nombre'] === '' && trim((string) ($rep['nombre'] ?? '')) !== '') {
                    $acc[$codigo]['nombre'] = trim((string) $rep['nombre']);
                }
            }
        }

        $sinNombre = [];
        foreach ($acc as $codigo => $rep) {
            if ($codigo !== '' && $rep['nombre'] === '') {
                $sinNombre[] = $codigo;
            }
        }
        if ($sinNombre !== []) {
            $nombres = $this->nombresReparto($sinNombre);
            foreach ($sinNombre as $codigo) {
                if (trim((string) ($nombres[$codigo] ?? '')) !== '') {
                    $acc[$codigo]['nombre'] = $nombres[$codigo];
                }
            }
        }

        $out = [];
        foreach ($acc as $rep) {
            if (abs($rep['total_kilo']) < 0.00001) {
                continue;
            }
            $out[] = $rep;
        }
        usort($out, static function (array $a, array $b): int {
            return strnatcasecmp($a['codigo'], $b['codigo']);
        });

        return $out;
    }

    /**
     * @param  list<string>  $codigos
     * @return array<string, string>
     */
    private function nombresReparto(array $codigos): array
    {
        $queridos = array_fill_keys($codigos, true);
        $out = [];
        foreach (Transporte::query()->get(['codigo', 'nombre']) as $transporte) {
            $clave = $this->claveReparto((string) $transporte->codigo);
            if ($clave === '' || ! isset($queridos[$clave]) || isset($out[$clave])) {
                continue;
            }
            $out[$clave] = trim((string) $transporte->nombre);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $dest
     * @param  array<string, mixed>  $src
     */
    private function completarMetadata(array &$dest, array $src, bool $mezclaFuentes): void
    {
        $srcManda = $this->metadataDeErp($src) && ! $this->metadataDeErp($dest);
        foreach (['descripcion', 'codigocategoria', 'nombrecategoria'] as $campo) {
            $valor = trim((string) ($src[$campo] ?? ''));
            if ($valor === '') {
                continue;
            }
            if (trim((string) ($dest[$campo] ?? '')) === '' || $srcManda) {
                $dest[$campo] = $valor;
            }
        }
        if ((int) ($dest['articulo_id'] ?? 0) === 0 && (int) ($src['articulo_id'] ?? 0) > 0) {
            $dest['articulo_id'] = (int) $src['articulo_id'];
            $dest['categoria_id'] = (int) ($src['categoria_id'] ?? 0);
        }
        if ($mezclaFuentes && (string) ($dest['fuente'] ?? '') !== (string) ($src['fuente'] ?? '')) {
            $dest['fuente'] = 'AMBOS';
        }
    }

    /**
     * @param  array<string, mixed>  $linea
     */
    private function metadataDeErp(array $linea): bool
    {
        return in_array((string) ($linea['fuente'] ?? ''), ['ERP', 'AMBOS', 'SOLO_ERP'], true);
    }

    private function claveReparto(string $codigo): string
    {
        $codigo = trim($codigo);
        $numero = KiloPedidoListadoFiltros::codigoRepartoANumero($codigo);

        return $numero === null ? $codigo : (string) $numero;
    }

    private function repartoAnita(object $row): string
    {
        $movimiento = (int) round($this->floatAnita($row->penv_reparto ?? 0));
        if ($movimiento > 0) {
            return (string) $movimiento;
        }
        $cabecera = (int) round($this->floatAnita($row->penm_expreso ?? 0));

        return $cabecera > 0 ? (string) $cabecera : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function linea(
        string $clave,
        string $fuente,
        string $sku,
        string $descripcion,
        int $articuloId,
        int $categoriaId,
        string $codigoCategoria,
        string $nombreCategoria,
        float $pieza,
        float $kilo,
        float $caja,
        float $pesada,
        string $repartoCodigo,
        string $repartoNombre,
    ): array {
        return [
            'clave' => $clave,
            'fuente' => $fuente,
            'sku' => $sku,
            'descripcion' => $descripcion,
            'articulo_id' => $articuloId,
            'categoria_id' => $categoriaId,
            'codigocategoria' => $codigoCategoria,
            'nombrecategoria' => $nombreCategoria,
            'total_pieza' => $pieza,
            'total_kilo' => $kilo,
            'total_caja' => $caja,
            'total_pesada' => $pesada,
            'reparto_codigo' => $repartoCodigo,
            'reparto_nombre' => $repartoNombre,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $erp
     * @param  array<string, mixed>|null  $anita
     * @return array<string, mixed>|null
     */
    private function diffFila(string $clave, ?array $erp, ?array $anita): ?array
    {
        if ($erp === null && $anita === null) {
            return null;
        }
        if ($erp === null) {
            return [
                'clave' => $clave,
                'motivo' => 'solo_anita',
                'sku' => $anita['sku'] ?? '',
                'descripcion' => $anita['descripcion'] ?? '',
                'erp_kilo' => 0.0,
                'anita_kilo' => (float) ($anita['total_kilo'] ?? 0),
                'delta_kilo' => -1 * (float) ($anita['total_kilo'] ?? 0),
                'erp_pieza' => 0.0,
                'anita_pieza' => (float) ($anita['total_pieza'] ?? 0),
            ];
        }
        if ($anita === null) {
            return [
                'clave' => $clave,
                'motivo' => 'solo_erp',
                'sku' => $erp['sku'] ?? '',
                'descripcion' => $erp['descripcion'] ?? '',
                'erp_kilo' => (float) ($erp['total_kilo'] ?? 0),
                'anita_kilo' => 0.0,
                'delta_kilo' => (float) ($erp['total_kilo'] ?? 0),
                'erp_pieza' => (float) ($erp['total_pieza'] ?? 0),
                'anita_pieza' => 0.0,
            ];
        }

        $dKilo = (float) $erp['total_kilo'] - (float) $anita['total_kilo'];
        $dPieza = (float) $erp['total_pieza'] - (float) $anita['total_pieza'];
        if (abs($dKilo) <= self::TOLERANCIA && abs($dPieza) <= self::TOLERANCIA) {
            return null;
        }

        return [
            'clave' => $clave,
            'motivo' => 'importe_distinto',
            'sku' => $erp['sku'] ?? '',
            'descripcion' => $erp['descripcion'] ?? '',
            'erp_kilo' => (float) $erp['total_kilo'],
            'anita_kilo' => (float) $anita['total_kilo'],
            'delta_kilo' => $dKilo,
            'erp_pieza' => (float) $erp['total_pieza'],
            'anita_pieza' => (float) $anita['total_pieza'],
        ];
    }

    /**
     * Formato l-pedkilo REPARTO_AGRUP+TOTAL: encabezado de agrupación, detalle Art/Desc/Piezas/Kilos/Cajas,
     * sin subtotal por grupo; al final Total general.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function aplanarEstiloAnita(array $filas): array
    {
        if ($filas === []) {
            return [];
        }

        usort($filas, static function (array $a, array $b): int {
            $cmp = strnatcasecmp(
                (string) ($a['codigocategoria'] ?? ''),
                (string) ($b['codigocategoria'] ?? '')
            );
            if ($cmp !== 0) {
                return $cmp;
            }

            return strnatcasecmp((string) ($a['sku'] ?? ''), (string) ($b['sku'] ?? ''));
        });

        $aplanadas = [];
        $agrupActual = null;
        $totales = $this->totalesVacios();

        foreach ($filas as $f) {
            $codigo = (string) ($f['codigocategoria'] ?? '');
            $nombre = (string) ($f['nombrecategoria'] ?? '');
            if ($codigo !== $agrupActual) {
                $agrupActual = $codigo;
                $aplanadas[] = [
                    'tipo_fila' => 'encabezado_agrupacion',
                    'codigocategoria' => $this->codigoAgrupacionDisplay($codigo),
                    'nombrecategoria' => $nombre,
                ];
            }

            $pieza = (float) ($f['total_pieza'] ?? 0);
            $kilo = (float) ($f['total_kilo'] ?? 0);
            $caja = (float) ($f['total_caja'] ?? 0);
            $totales['pieza'] += $pieza;
            $totales['kilo'] += $kilo;
            $totales['caja'] += $caja;

            $aplanadas[] = [
                'tipo_fila' => 'detalle',
                'sku' => $this->skuDisplay((string) ($f['sku'] ?? '')),
                'descripcion' => (string) ($f['descripcion'] ?? ''),
                'codigocategoria' => $this->codigoAgrupacionDisplay($codigo),
                'nombrecategoria' => $nombre,
                'articulo_id' => (int) ($f['articulo_id'] ?? 0),
                'total_pieza' => $pieza,
                'total_kilo' => $kilo,
                'total_caja' => $caja,
                'fuente' => (string) ($f['fuente'] ?? ''),
            ];
        }

        $aplanadas[] = [
            'tipo_fila' => 'total_final',
            'total_pieza' => $totales['pieza'],
            'total_kilo' => $totales['kilo'],
            'total_caja' => $totales['caja'],
        ];

        return $aplanadas;
    }

    /** Anita muestra stkm_agrupacion en 4 chars (00G0); ERP suele traer G0. */
    private function codigoAgrupacionDisplay(string $codigo): string
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return '';
        }
        if (strlen($codigo) >= 4) {
            return substr($codigo, 0, 4);
        }

        return str_pad($codigo, 4, '0', STR_PAD_LEFT);
    }

    /** Anita bridge trae stkm_agrupacion (00G0); ERP compara por G0. */
    private function codigoAgrupacionAnita(string $agrup): string
    {
        $agrup = trim($agrup);
        if ($agrup === '') {
            return '';
        }
        // Misma normalización que Articulo::… ltrim zeros sobre stkm_agrupacion.
        $sinCeros = ltrim($agrup, '0');

        return $sinCeros !== '' ? $sinCeros : $agrup;
    }

    /** l-pedkilo imprime stkm_articulo+9 (últimos 4). */
    private function skuDisplay(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return '';
        }
        if (strlen($sku) > 4) {
            return substr($sku, -4);
        }

        return str_pad($sku, 4, '0', STR_PAD_LEFT);
    }

    private function clave(string $sku): string
    {
        return $this->normalizarSku($sku);
    }

    /** Misma normalización que PedidoImportarDesdeAnitaService::resolverArticulo. */
    private function normalizarSku(string $skuRaw): string
    {
        $sku = ltrim(trim($skuRaw), '0');

        return $sku !== '' ? $sku : trim($skuRaw);
    }

    /**
     * @return array{pieza: float, kilo: float, caja: float, pesada: float}
     */
    private function totalesVacios(): array
    {
        return ['pieza' => 0.0, 'kilo' => 0.0, 'caja' => 0.0, 'pesada' => 0.0];
    }

    /**
     * @param  array{pieza: float, kilo: float, caja: float, pesada: float}  $tot
     * @param  array<string, mixed>  $fila
     */
    private function acumular(array &$tot, array $fila): void
    {
        $tot['pieza'] += (float) ($fila['total_pieza'] ?? 0);
        $tot['kilo'] += (float) ($fila['total_kilo'] ?? 0);
        $tot['caja'] += (float) ($fila['total_caja'] ?? 0);
        $tot['pesada'] += (float) ($fila['total_pesada'] ?? 0);
    }

    /**
     * @param  array{pieza: float, kilo: float, caja: float, pesada: float}  $a
     * @param  array{pieza: float, kilo: float, caja: float, pesada: float}  $b
     */
    private function totalesCasiIguales(array $a, array $b): bool
    {
        return abs($a['kilo'] - $b['kilo']) <= self::TOLERANCIA
            && abs($a['pieza'] - $b['pieza']) <= self::TOLERANCIA;
    }

    private function floatAnita(mixed $valor): float
    {
        if (is_numeric($valor)) {
            return (float) $valor;
        }
        $s = str_replace(',', '.', trim((string) $valor));

        return is_numeric($s) ? (float) $s : 0.0;
    }
}
