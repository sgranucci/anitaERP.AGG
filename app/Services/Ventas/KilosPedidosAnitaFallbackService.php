<?php

namespace App\Services\Ventas;

use App\Models\Stock\Articulo;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Transporte;
use App\Queries\Ventas\PedidoQueryInterface;
use App\Repositories\Ventas\VendedorRepository;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\KiloPedidoListadoFiltros;
use App\Support\Ventas\KilosPedidosAnitaBridgeReader;
use App\Support\Ventas\PedidoReferenciaAnitaSupport;
use Illuminate\Support\Facades\Log;

/**
 * Completa los reportes de kilos con lo que está solo en Anita.
 * Misma regla que el mail: si el pedido y el artículo están en el ERP, manda el ERP;
 * si están solo en Anita, se suman. Un fallo del bridge no corta el reporte.
 */
class KilosPedidosAnitaFallbackService
{
    public function __construct(
        private readonly PedidoQueryInterface $pedidoQuery,
        private readonly KilosPedidosAnitaBridgeReader $anitaReader,
        private readonly VendedorRepository $vendedorRepository,
    ) {
    }

    /**
     * Líneas de Anita cuyo pedido+artículo no está en el ERP con los mismos filtros.
     *
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    public function lineasSoloAnita(array $filtros): array
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return [];
        }

        try {
            // La presencia en el ERP no depende del estado de la pantalla: un pedido
            // ya facturado en el ERP no se vuelve a sumar aunque Anita lo siga en 0.
            $clavesErp = $this->clavesErp(array_merge($filtros, [
                'estado' => KiloPedidoListadoFiltros::ESTADO_DEFAULT,
            ]));
            $crudas = $this->anitaReader->listarLineas($filtros);
        } catch (\Throwable $e) {
            Log::warning('Kilos pedidos: no se pudo completar con Anita. '.$e->getMessage());

            return [];
        }

        $estado = strtoupper(trim((string) ($filtros['estado'] ?? KiloPedidoListadoFiltros::ESTADO_DEFAULT)));
        $desde = trim((string) ($filtros['reparto_desde'] ?? ''));
        $hasta = trim((string) ($filtros['reparto_hasta'] ?? ''));
        $vendedores = array_map('intval', $this->vendedorRepository->leeVendedoresAsociados());

        $candidatas = [];
        foreach ($crudas as $row) {
            if (! $this->pasaEstado($estado, (string) ($row->penm_estado ?? ''))) {
                continue;
            }
            $sku = $this->normalizarSku((string) ($row->penv_articulo ?? ''));
            $nro = (int) round($this->numero($row->penm_nro ?? 0));
            if ($sku === '' || $nro <= 0) {
                continue;
            }
            if (isset($clavesErp[$nro.'|'.$sku])) {
                continue;
            }
            $reparto = $this->reparto($row);
            if (! $this->pasaReparto($reparto, $desde, $hasta)) {
                continue;
            }
            if (! KiloPedidoListadoFiltros::pasaFiltroArticuloSku(
                (string) ($row->penv_articulo ?? $sku),
                (string) ($filtros['articulo_desde'] ?? ''),
                (string) ($filtros['articulo_hasta'] ?? ''),
            )) {
                continue;
            }
            $candidatas[] = $this->lineaCruda($row, $nro, $sku, $reparto);
        }

        if ($candidatas === []) {
            return [];
        }

        return $this->enriquecer($candidatas, $vendedores);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, true>
     */
    private function clavesErp(array $filtros): array
    {
        $claves = [];
        foreach ($this->pedidoQuery->findLineasKilosPedidosMailFiltros($filtros) as $row) {
            $nro = PedidoReferenciaAnitaSupport::numero((string) ($row->codigo ?? ''));
            $sku = $this->normalizarSku((string) ($row->sku ?? ''));
            if ($nro <= 0 || $sku === '') {
                continue;
            }
            $claves[$nro.'|'.$sku] = true;
        }

        return $claves;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  list<int>  $vendedores
     * @return list<array<string, mixed>>
     */
    private function enriquecer(array $lineas, array $vendedores): array
    {
        $skus = [];
        $clientesCodigo = [];
        foreach ($lineas as $linea) {
            foreach ($this->variantes((string) $linea['sku_raw']) as $variante) {
                $skus[$variante] = true;
            }
            foreach ($this->variantes((string) $linea['cliente_codigo_raw']) as $variante) {
                $clientesCodigo[$variante] = true;
            }
        }

        $articulos = $this->articulosPorSku(array_keys($skus));
        $clientes = $this->clientesPorCodigo(array_keys($clientesCodigo));
        $transportes = $this->transportesPorCodigo();
        $filtraVendedor = $vendedores !== [];
        $vendedoresOk = array_fill_keys($vendedores, true);

        $out = [];
        foreach ($lineas as $linea) {
            $cliente = $this->buscar($clientes, (string) $linea['cliente_codigo_raw']);
            if ($filtraVendedor && ($cliente === null || ! isset($vendedoresOk[(int) $cliente->vendedor_id]))) {
                continue;
            }

            $articulo = $this->buscar($articulos, (string) $linea['sku_raw']);
            $categoria = $articulo?->categorias;
            $transporte = $transportes[$this->claveReparto((string) $linea['reparto_codigo'])] ?? null;
            $sucursal = (int) round($this->numero($linea['sucursal']));
            $letra = strtoupper(substr(trim((string) $linea['letra']), 0, 1)) ?: 'X';
            $pieza = (float) $linea['pieza'];
            $caja = (float) $linea['caja'];
            if ($caja <= 0.00001 && $articulo !== null) {
                $ux = (float) ($articulo->unidadesxenvase ?? 0);
                if ($ux > 0.00001) {
                    $caja = $pieza / $ux;
                }
            }

            $out[] = [
                'nro' => (int) $linea['nro'],
                'sku' => $articulo !== null ? (string) $articulo->sku : (string) $linea['sku'],
                'descripcion' => $articulo !== null ? (string) $articulo->descripcion : (string) $linea['descripcion'],
                'articulo_id' => $articulo !== null ? (int) $articulo->id : 0,
                'categoria_id' => $categoria !== null ? (int) $categoria->id : 0,
                'codigocategoria' => $categoria !== null
                    ? (string) $categoria->codigo
                    : $this->codigoAgrupacion((string) $linea['agrupacion']),
                'nombrecategoria' => $categoria !== null ? (string) $categoria->nombre : '',
                'total_pieza' => $pieza,
                'total_kilo' => (float) $linea['kilo'],
                'total_caja' => $caja,
                'total_pesada' => (float) $linea['pesada'],
                'codigotransporte' => $transporte !== null ? (string) $transporte->codigo : (string) $linea['reparto_codigo'],
                'nombretransporte' => $transporte !== null ? (string) $transporte->nombre : '',
                'transporte_id' => $transporte !== null ? (int) $transporte->id : 0,
                'cliente_id' => $cliente !== null ? (int) $cliente->id : 0,
                'codigocliente' => $cliente !== null ? (string) $cliente->codigo : $this->normalizarSku((string) $linea['cliente_codigo_raw']),
                'nombrecliente' => $cliente !== null ? (string) $cliente->nombre : '',
                'nombrelocalidad' => $cliente?->localidades !== null ? (string) $cliente->localidades->nombre : '',
                'nombreprovincia' => $cliente?->provincias !== null ? (string) $cliente->provincias->nombre : '',
                'fechaentrega' => (string) $linea['fechaentrega'],
                'codigopedido' => sprintf('PED-%s-%05d-%08d', $letra, $sucursal > 0 ? $sucursal : 1, (int) $linea['nro']),
                'pedido_id' => 0,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function lineaCruda(object $row, int $nro, string $sku, string $reparto): array
    {
        $pieza = $this->numero($row->penv_pieza ?? 0);
        $ux = $this->numero($row->stkm_unidad_xenv ?? 0);

        return [
            'nro' => $nro,
            'sku' => $sku,
            'sku_raw' => trim((string) ($row->penv_articulo ?? '')),
            'descripcion' => trim((string) ($row->stkm_desc ?? '')),
            'agrupacion' => trim((string) ($row->stkm_agrupacion ?? '')),
            'pieza' => $pieza,
            'kilo' => $this->numero($row->penv_cantidad ?? 0),
            'caja' => $ux > 0.00001 ? ($pieza / $ux) : 0.0,
            'pesada' => $this->numero($row->penv_kilos_reales ?? 0),
            'reparto_codigo' => $reparto,
            'cliente_codigo_raw' => trim((string) ($row->penm_cliente ?? '')),
            'fechaentrega' => $this->fecha((string) ($row->penm_fecha_ent ?? '')),
            'letra' => (string) ($row->penm_letra ?? 'X'),
            'sucursal' => $row->penm_sucursal ?? 1,
        ];
    }

    private function pasaEstado(string $filtro, string $estado): bool
    {
        $estado = strtoupper(trim($estado));
        if (in_array($estado, ['4', '7', 'A', 'S'], true)) {
            return false;
        }
        if ($filtro !== 'PENDIENTE') {
            return true;
        }

        return in_array($estado, ['', '0', '1', '2', '5', '6', 'P', 'E'], true);
    }

    private function pasaReparto(string $codigo, string $desde, string $hasta): bool
    {
        if ($desde === '' && $hasta === '') {
            return true;
        }
        if (KiloPedidoListadoFiltros::esListaRepartos($desde)) {
            foreach (KiloPedidoListadoFiltros::parseListaRepartos($desde) as $item) {
                if ($this->claveReparto($codigo) === $this->claveReparto($item)) {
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

    private function reparto(object $row): string
    {
        $movimiento = (int) round($this->numero($row->penv_reparto ?? 0));
        if ($movimiento > 0) {
            return (string) $movimiento;
        }
        $cabecera = (int) round($this->numero($row->penm_expreso ?? 0));

        return $cabecera > 0 ? (string) $cabecera : '';
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, Articulo>
     */
    private function articulosPorSku(array $skus): array
    {
        if ($skus === []) {
            return [];
        }

        $map = [];
        $filas = Articulo::query()
            ->with('categorias:id,codigo,nombre')
            ->whereIn('sku', $skus)
            ->get(['id', 'sku', 'descripcion', 'categoria_id', 'unidadesxenvase']);
        foreach ($filas as $articulo) {
            foreach ($this->variantes((string) $articulo->sku) as $variante) {
                $map[$variante] = $articulo;
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $codigos
     * @return array<string, Cliente>
     */
    private function clientesPorCodigo(array $codigos): array
    {
        if ($codigos === []) {
            return [];
        }

        $map = [];
        $filas = Cliente::query()
            ->with(['localidades:id,nombre', 'provincias:id,nombre'])
            ->whereIn('codigo', $codigos)
            ->get(['id', 'codigo', 'nombre', 'vendedor_id', 'localidad_id', 'provincia_id']);
        foreach ($filas as $cliente) {
            foreach ($this->variantes((string) $cliente->codigo) as $variante) {
                $map[$variante] = $cliente;
            }
        }

        return $map;
    }

    /**
     * @return array<string, Transporte>
     */
    private function transportesPorCodigo(): array
    {
        $map = [];
        foreach (Transporte::query()->get(['id', 'codigo', 'nombre']) as $transporte) {
            $clave = $this->claveReparto((string) $transporte->codigo);
            if ($clave !== '' && ! isset($map[$clave])) {
                $map[$clave] = $transporte;
            }
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $map
     */
    private function buscar(array $map, string $codigo): mixed
    {
        foreach ($this->variantes($codigo) as $variante) {
            if (isset($map[$variante])) {
                return $map[$variante];
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function variantes(string $codigo): array
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return [];
        }
        $sinCeros = ltrim($codigo, '0');

        return array_values(array_unique(array_filter(
            [$codigo, $sinCeros !== '' ? $sinCeros : $codigo],
            static fn (string $valor): bool => $valor !== '',
        )));
    }

    private function normalizarSku(string $sku): string
    {
        $sku = ltrim(trim($sku), '0');

        return $sku !== '' ? $sku : trim($sku);
    }

    private function codigoAgrupacion(string $agrup): string
    {
        $agrup = trim($agrup);
        if ($agrup === '') {
            return '';
        }
        $sinCeros = ltrim($agrup, '0');

        return $sinCeros !== '' ? $sinCeros : $agrup;
    }

    private function claveReparto(string $codigo): string
    {
        $numero = KiloPedidoListadoFiltros::codigoRepartoANumero(trim($codigo));

        return $numero === null ? trim($codigo) : (string) $numero;
    }

    private function fecha(string $valor): string
    {
        $digitos = preg_replace('/\D/', '', $valor) ?? '';
        if (strlen($digitos) < 8) {
            return '';
        }
        $digitos = substr($digitos, 0, 8);

        return substr($digitos, 0, 4).'-'.substr($digitos, 4, 2).'-'.substr($digitos, 6, 2);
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
