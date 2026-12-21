<?php

namespace App\Services\Ventas\CotElectronico;

use App\Models\Configuracion\Empresa;
use App\Models\Stock\Articulo;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\CotRemitoEnvio;
use App\Models\Ventas\Remito;
use App\Models\Ventas\Venta;
use App\Support\Stock\ArticuloSumaKilosSupport;
use App\Support\Ventas\ArbaCotProvinciaSupport;
use App\Support\Ventas\ArticuloCantidadAKilosSupport;
use App\Support\Ventas\CotFacturaEmitidaSupport;
use App\Support\Ventas\CotGuiaFacturaIdentidadSupport;
use App\Support\Ventas\CotImporteRemitoSupport;
use App\Support\Ventas\IvaVentas\IvaVentasDesgloseSupport;
use App\Support\Ventas\RemitoEstadosSupport;
use App\Support\Ventas\RemitoZSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Listado COT desde remitos y facturas de anitaERP.
 * Incluye remitos del día y remitos cuya factura es de esa fecha
 * (el remito puede haberse emitido un día antes).
 * Excluye remito Z (origen asignakilos) y anulados.
 */
class CotRemitoConsultaService
{
    /**
     * @param  list<array{transporte_id:int,codigo:string,nombre:string,patente:?string,cuit_chofer:?string}>  $repartos
     * @return list<array<string, mixed>>
     */
    public function listarRemitosDelDia(Carbon $fecha, array $repartos): array
    {
        $transporteIds = collect($repartos)
            ->pluck('transporte_id')
            ->filter(fn ($id) => (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($transporteIds === []) {
            return [];
        }

        $repartosPorId = collect($repartos)->keyBy('transporte_id');
        $numerosRemitoZ = $this->numerosRemitoZExcluidos($fecha, $transporteIds);

        $filas = $this->listarDesdeRemitoErp($fecha, $transporteIds, $repartosPorId);
        $filas = $this->fusionarRemitosSinDuplicar([$filas]);
        $filas = $this->excluirRemitosZPorNumero($filas, $numerosRemitoZ);
        $filas = $this->fusionarPorFactura($filas);
        $filas = $this->completarImportesDesdeVentaErp($filas);
        $filas = $this->marcarEnviosPrevios($filas);
        usort($filas, function ($a, $b) {
            $enviadoA = ! empty($a['ya_enviado']) ? 1 : 0;
            $enviadoB = ! empty($b['ya_enviado']) ? 1 : 0;
            if ($enviadoA !== $enviadoB) {
                return $enviadoA <=> $enviadoB;
            }

            return ($a['numero_remito'] <=> $b['numero_remito']);
        });

        return $filas;
    }

    /**
     * Números de remito Z del día (ERP origen asignakilos).
     *
     * @param  list<int>  $transporteIds
     * @return array<int, true>
     */
    private function numerosRemitoZExcluidos(Carbon $fecha, array $transporteIds): array
    {
        $excluidos = [];

        if ($transporteIds === []) {
            return $excluidos;
        }

        $numerosErp = Remito::query()
            ->whereDate('fecha', $fecha->toDateString())
            ->whereIn('transporte_id', $transporteIds)
            ->where('origen', RemitoZSupport::ORIGEN)
            ->where('numero', '>', 0)
            ->pluck('numero');
        foreach ($numerosErp as $numero) {
            $n = (int) $numero;
            if ($n > 0) {
                $excluidos[$n] = true;
            }
        }

        return $excluidos;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @param  array<int, true>  $numerosRemitoZ
     * @return list<array<string, mixed>>
     */
    private function excluirRemitosZPorNumero(array $filas, array $numerosRemitoZ): array
    {
        if ($numerosRemitoZ === []) {
            return $filas;
        }

        return array_values(array_filter(
            $filas,
            static function (array $fila) use ($numerosRemitoZ): bool {
                $numero = (int) ($fila['numero_remito'] ?? 0);

                return $numero <= 0 || ! isset($numerosRemitoZ[$numero]);
            }
        ));
    }

    /**
     * @param  list<int>  $transporteIds
     * @param  Collection<int|string, array<string, mixed>>  $repartosPorId
     * @return list<array<string, mixed>>
     */
    private function listarDesdeRemitoErp(Carbon $fecha, array $transporteIds, Collection $repartosPorId): array
    {
        $fechaSql = $fecha->toDateString();

        $remitos = Remito::query()
            ->whereIn('transporte_id', $transporteIds)
            ->where('numero', '>', 0)
            ->where(function ($q) {
                $q->whereNull('origen')
                    ->orWhere('origen', '!=', RemitoZSupport::ORIGEN);
            })
            ->where(function ($q) {
                $q->whereNull('estadoremito')
                    ->orWhere('estadoremito', '!=', RemitoEstadosSupport::ESTADOREMITO_ANULADO);
            })
            ->where(function ($q) use ($fechaSql) {
                $q->whereDate('fecha', $fechaSql)
                    ->orWhereHas('ventas', function ($venta) use ($fechaSql) {
                        $venta->whereDate('fecha', $fechaSql);
                    })
                    ->orWhereIn('id', function ($sub) use ($fechaSql) {
                        $sub->select('remito_id')
                            ->from('venta')
                            ->whereDate('fecha', $fechaSql)
                            ->whereNotNull('remito_id')
                            ->where('remito_id', '>', 0);
                    })
                    ->orWhereIn('numero', function ($sub) use ($fechaSql) {
                        $sub->select('numeroremito')
                            ->from('venta')
                            ->whereDate('fecha', $fechaSql)
                            ->where('numeroremito', '>', 0);
                    });
            })
            ->with([
                'clientes.localidades',
                'clientes.provincias',
                'clientes.condicionivas',
                'clientes.tipodocumentos',
                'transportes',
                'puntoventas',
                'ventas.venta_impuestos',
                'ventas.tipotransacciones',
                'ventas.puntoventas',
                'remito_articulos.articulos.unidadesdemedidas',
            ])
            ->orderBy('numero')
            ->get();

        $filas = [];
        foreach ($remitos as $remito) {
            if (RemitoZSupport::esRemito($remito)) {
                continue;
            }
            $filas[] = $this->mapearFilaDesdeRemito($remito, $repartosPorId);
        }

        return $filas;
    }

    /**
     * @param  Collection<int|string, array<string, mixed>>  $repartosPorId
     * @return array<string, mixed>
     */
    private function mapearFilaDesdeRemito(Remito $remito, Collection $repartosPorId): array
    {
        $numeroRemito = (int) $remito->numero;
        $sucursal = $this->sucursalDesdeRemito($remito);
        $fechaRemito = Carbon::parse($remito->fecha)->startOfDay();
        $transporteId = (int) ($remito->transporte_id ?? 0);
        $reparto = $repartosPorId->get($transporteId, []);

        $cliente = $remito->clientes;
        $kilos = $this->calcularKilosRemito($remito);
        $resuelto = CotImporteRemitoSupport::resolver([
            'factura_erp' => $this->calcularImporteFacturaRemito($remito),
            'remito_erp' => $this->calcularImporteLineasRemito($remito),
        ]);

        $venta = $remito->ventas;
        $fechaFactura = $venta !== null && ! empty($venta->fecha)
            ? Carbon::parse($venta->fecha)->startOfDay()
            : $fechaRemito;
        $identidadFactura = $venta !== null
            ? CotGuiaFacturaIdentidadSupport::desdeVenta($venta)
            : null;
        $anita = $identidadFactura === null ? null : [
            'fuente' => 'erp_venta',
            'tipo' => $identidadFactura['tipo'],
            'letra' => $identidadFactura['letra'],
            'sucursal_factura' => $identidadFactura['sucursal'],
            'nro_fact' => $identidadFactura['numero'],
            'cliente_codigo' => (string) ($cliente->codigo ?? ''),
        ];
        $facturaCodigo = $identidadFactura === null
            ? ''
            : CotFacturaEmitidaSupport::etiqueta($identidadFactura);

        return CotImporteRemitoSupport::aplicarAFila([
            'clave' => $this->claveRemito('REM', 'R', $sucursal, $numeroRemito),
            'origen' => 'erp',
            'remito_id' => (int) $remito->id,
            'venta_id' => (int) ($remito->venta_id ?? 0) ?: null,
            'factura_identidad' => $identidadFactura,
            'anita' => $anita,
            'cliente_id' => (int) ($cliente->id ?? 0) ?: null,
            'tipo' => 'REM',
            'letra' => 'R',
            'sucursal' => $sucursal,
            'numero_remito' => $numeroRemito,
            'fecha_remito' => $fechaRemito->format('Y-m-d'),
            'fecha_factura' => $fechaFactura->format('d/m/Y'),
            'desde_factura' => (int) ($remito->venta_id ?? 0) > 0,
            'factura_codigo' => $facturaCodigo,
            'cliente_codigo' => (string) ($cliente->codigo ?? ''),
            'cliente_nombre' => trim((string) ($cliente->nombre ?? '')),
            'transporte_id' => $transporteId,
            'transporte_codigo' => (string) ($reparto['codigo'] ?? $remito->transportes->codigo ?? ''),
            'transporte_nombre' => (string) ($reparto['nombre'] ?? $remito->transportes->nombre ?? ''),
            'patente' => (string) ($reparto['patente'] ?? $remito->transportes->patentevehiculo ?? ''),
            'cuit_chofer' => (string) ($reparto['cuit_chofer'] ?? ''),
            'kilos' => round($kilos, 2),
            'importe' => $resuelto['importe'] ?? 0.0,
            'ya_enviado' => false,
            'cot_previo' => null,
            'nro_unico_previo' => null,
            'error_previo' => null,
            'seleccionado' => true,
            'destinatario' => $this->destinatarioDesdeCliente($cliente),
        ], $resuelto['importe'], $resuelto['origen']);
    }

    private function sucursalDesdeRemito(Remito $remito): int
    {
        if ($remito->puntoventas) {
            return (int) $remito->puntoventas->codigo;
        }

        return (int) config('facturacion.PUNTOVENTA_REMITO', 1) ?: 1;
    }

    /**
     * Destinatario ARBA desde cliente ERP (uso guía Ferli / APIs externas al service).
     *
     * @return array<string, mixed>
     */
    public function destinatarioPublicoDesdeCliente(?Cliente $cliente, string $fallbackNombre = ''): array
    {
        return $this->destinatarioDesdeCliente($cliente, $fallbackNombre);
    }

    private function destinatarioDesdeCliente(?Cliente $cliente, string $fallbackNombre = ''): array
    {
        if (! $cliente) {
            return [
                'es_cf' => false,
                'cuit' => '',
                'documento' => '',
                'razon_social' => $fallbackNombre,
                'calle' => 'S/N',
                'numero' => '',
                'localidad' => '',
                'provincia' => 'B',
                'codigo_postal' => '',
            ];
        }

        $condicion = strtoupper(trim((string) ($cliente->condicionivas->nombre ?? '')));
        $esCf = str_contains($condicion, 'CONSUMIDOR');
        $domicilio = trim((string) ($cliente->domicilio ?? ''));
        $parte = $this->partirCalleNumero($domicilio);

        return [
            'es_cf' => $esCf,
            'cuit' => preg_replace('/\D+/', '', (string) ($cliente->numerodocumento ?? '')) ?: '',
            'documento' => preg_replace('/\D+/', '', (string) ($cliente->numerodocumento ?? '')) ?: '',
            'razon_social' => trim((string) ($cliente->nombre ?? $fallbackNombre)),
            'calle' => $parte['calle'],
            'numero' => $parte['numero'],
            'localidad' => (string) (optional($cliente->localidades)->nombre ?? ''),
            'provincia' => ArbaCotProvinciaSupport::codigo((string) (optional($cliente->provincias)->abreviatura ?? 'B')),
            'codigo_postal' => preg_replace('/\D+/', '', (string) ($cliente->codigopostal ?? '')) ?: '',
        ];
    }

    /** @return array{calle:string,numero:string} */
    private function partirCalleNumero(string $domicilio): array
    {
        $domicilio = trim($domicilio);
        if ($domicilio === '') {
            return ['calle' => 'S/N', 'numero' => ''];
        }

        if (preg_match('/^(.+?)\s+(\d+[A-Za-z]?)$/', $domicilio, $m)) {
            return ['calle' => trim($m[1]), 'numero' => trim($m[2])];
        }

        return ['calle' => $domicilio, 'numero' => ''];
    }

    private function claveRemito(string $tipo, string $letra, int $sucursal, int $numero): string
    {
        return implode('|', [$tipo, $letra, $sucursal, $numero]);
    }

    /**
     * Identidad de negocio del remito: tipo + letra + número.
     * La sucursal no entra: el físico puede ser 99 y la factura otro punto.
     *
     * @param  array<string, mixed>  $fila
     */
    private function claveLogicaRemito(array $fila): string
    {
        return CotRemitoEnvio::armarClaveLogica(
            (string) ($fila['tipo'] ?? 'REM'),
            (string) ($fila['letra'] ?? 'R'),
            (int) ($fila['numero_remito'] ?? 0),
        );
    }

    /**
     * Contrasta la grilla contra cot_remito_envio (por remito, venta o factura).
     * Si ya hay COT exitoso, la fila queda emitida y no se puede volver a presentar.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function marcarEnviosPrevios(array $filas): array
    {
        $numeros = [];
        $ventaIds = [];
        $clavesFactura = [];
        foreach ($filas as $fila) {
            $numero = (int) ($fila['numero_remito'] ?? 0);
            if ($numero > 0) {
                $numeros[] = $numero;
            }
            $ventaId = (int) ($fila['venta_id'] ?? 0);
            if ($ventaId > 0) {
                $ventaIds[] = $ventaId;
            }
            $claveFactura = CotFacturaEmitidaSupport::claveDesdeFila($fila);
            if ($claveFactura !== '') {
                $clavesFactura[] = $claveFactura;
            }
        }

        $enviosPorRemito = CotRemitoEnvio::ultimosExitososPorClave($numeros);
        $enviosPorVenta = CotRemitoEnvio::ultimosExitososPorVentaId($ventaIds);
        $enviosPorFactura = CotRemitoEnvio::ultimosExitososPorClaveFactura($clavesFactura);

        foreach ($filas as $i => $fila) {
            $clave = $this->claveLogicaRemito($fila);
            $envio = $clave !== '' ? $enviosPorRemito->get($clave) : null;
            $motivo = $envio !== null ? 'remito' : null;

            if ($envio === null) {
                $ventaId = (int) ($fila['venta_id'] ?? 0);
                if ($ventaId > 0) {
                    $envio = $enviosPorVenta->get($ventaId);
                    $motivo = $envio !== null ? 'factura' : null;
                }
            }

            if ($envio === null) {
                $claveFactura = CotFacturaEmitidaSupport::claveDesdeFila($fila);
                if ($claveFactura !== '') {
                    $envio = $enviosPorFactura->get($claveFactura);
                    $motivo = $envio !== null ? 'factura' : null;
                }
            }

            $filas[$i]['ya_enviado'] = $envio !== null;
            $filas[$i]['ya_enviado_motivo'] = $motivo;
            $filas[$i]['cot_previo'] = $envio?->cot;
            $filas[$i]['nro_unico_previo'] = $envio?->nro_unico;
            $filas[$i]['sesion_previa_id'] = $envio?->cot_sesion_envio_id;
            $filas[$i]['error_previo'] = $envio?->error;
            $filas[$i]['seleccionado'] = $envio === null;
        }

        return $filas;
    }

    /**
     * @param  list<list<array<string, mixed>>>  $lotes
     * @return list<array<string, mixed>>
     */
    private function fusionarRemitosSinDuplicar(array $lotes): array
    {
        $filas = [];
        $claves = [];
        $clavesLogicas = [];

        foreach ($lotes as $lote) {
            foreach ($lote as $fila) {
                $clave = (string) ($fila['clave'] ?? '');
                $logica = $this->claveLogicaRemito($fila);
                if ($clave === '' || $logica === '' || isset($claves[$clave]) || isset($clavesLogicas[$logica])) {
                    continue;
                }
                $claves[$clave] = true;
                $clavesLogicas[$logica] = true;
                $filas[] = $fila;
            }
        }

        return $filas;
    }

    /**
     * Una sola fila por factura: si el ERP regeneró el remito, queda una sola presentación.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function fusionarPorFactura(array $filas): array
    {
        $mejorPorFactura = [];
        $sinFactura = [];

        foreach ($filas as $fila) {
            $claveFactura = CotFacturaEmitidaSupport::claveDesdeFila($fila);
            if ($claveFactura === '') {
                $sinFactura[] = $fila;

                continue;
            }

            if (! isset($mejorPorFactura[$claveFactura])) {
                $mejorPorFactura[$claveFactura] = $fila;

                continue;
            }

            $actual = $mejorPorFactura[$claveFactura];
            if (CotFacturaEmitidaSupport::prioridadOrigen($fila)
                < CotFacturaEmitidaSupport::prioridadOrigen($actual)
            ) {
                $mejorPorFactura[$claveFactura] = $fila;
            }
        }

        return array_values(array_merge(array_values($mejorPorFactura), $sinFactura));
    }

    /**
     * Si el remito no trajo el neto de su factura, busca la venta ERP por remito.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function completarImportesDesdeVentaErp(array $filas): array
    {
        $numeros = [];
        $remitoIds = [];
        foreach ($filas as $fila) {
            if (! empty($fila['importe_ok'])) {
                continue;
            }
            $numero = (int) ($fila['numero_remito'] ?? 0);
            if ($numero > 0) {
                $numeros[] = $numero;
            }
            $remitoId = (int) ($fila['remito_id'] ?? 0);
            if ($remitoId > 0) {
                $remitoIds[] = $remitoId;
            }
        }
        $numeros = array_values(array_unique($numeros));
        $remitoIds = array_values(array_unique($remitoIds));
        if ($numeros === [] && $remitoIds === []) {
            return $filas;
        }

        $ventas = Venta::query()
            ->with(['venta_impuestos', 'tipotransacciones'])
            ->where(function ($q) use ($numeros, $remitoIds) {
                if ($numeros !== []) {
                    $q->orWhereIn('numeroremito', $numeros);
                }
                if ($remitoIds !== []) {
                    $q->orWhereIn('remito_id', $remitoIds);
                }
            })
            ->get();

        $porNumero = [];
        $porRemitoId = [];
        foreach ($ventas as $venta) {
            $importe = CotImporteRemitoSupport::desdeDesgloseErp(
                IvaVentasDesgloseSupport::columnasDesdeVenta($venta)
            );
            if (! CotImporteRemitoSupport::esValidoParaCot($importe)) {
                continue;
            }
            $numero = (int) ($venta->numeroremito ?? 0);
            if ($numero > 0) {
                $porNumero[$numero] = $importe;
            }
            $remitoId = (int) ($venta->remito_id ?? 0);
            if ($remitoId > 0) {
                $porRemitoId[$remitoId] = $importe;
            }
        }

        foreach ($filas as $i => $fila) {
            if (! empty($fila['importe_ok'])) {
                continue;
            }
            $importe = $porRemitoId[(int) ($fila['remito_id'] ?? 0)]
                ?? $porNumero[(int) ($fila['numero_remito'] ?? 0)]
                ?? null;
            if ($importe === null) {
                $filas[$i] = CotImporteRemitoSupport::aplicarAFila($fila, null);

                continue;
            }
            $filas[$i] = CotImporteRemitoSupport::aplicarAFila($fila, $importe, 'factura_erp');
        }

        return $filas;
    }

    private function calcularKilosRemito(Remito $remito): float
    {
        $total = 0.0;

        foreach ($remito->remito_articulos as $item) {
            $articulo = $item->articulos;
            if (! $articulo) {
                continue;
            }
            if ($this->esLineaExcluida((string) ($articulo->sku ?? ''))) {
                continue;
            }

            $cantidad = (float) ($item->kilo ?? 0);
            if ($cantidad <= 0.00001) {
                $cantidad = (float) ($item->pieza ?? 0);
            }
            $total += ArticuloCantidadAKilosSupport::aKilos($cantidad, $articulo);
        }

        return $total;
    }

    private function calcularImporteFacturaRemito(Remito $remito): float
    {
        if (! $remito->ventas) {
            return 0.0;
        }

        return CotImporteRemitoSupport::desdeDesgloseErp(
            IvaVentasDesgloseSupport::columnasDesdeVenta($remito->ventas)
        );
    }

    private function calcularImporteLineasRemito(Remito $remito): float
    {
        $total = 0.0;
        foreach ($remito->remito_articulos as $item) {
            $articulo = $item->articulos;
            if ($articulo && $this->esLineaExcluida((string) ($articulo->sku ?? ''))) {
                continue;
            }
            $total += (float) ($item->kilo ?? 0) * (float) ($item->precio ?? 0);
        }

        return $total;
    }

    private function esLineaExcluida(string $sku): bool
    {
        return ArticuloSumaKilosSupport::excluyeSkuDeKilos($sku);
    }

    public function resolverEmpresaEmisora(): ?Empresa
    {
        return Empresa::query()->orderBy('id')->first();
    }

    /**
     * Productos para archivo ARBA desde remito_articulo del ERP.
     *
     * @param  array<string, mixed>  $filaRemito
     * @return list<array<string, mixed>>
     */
    public function productosParaArchivo(array $filaRemito): array
    {
        $desdeRemito = $this->productosDesdeRemitoErp((int) ($filaRemito['remito_id'] ?? 0));
        if ($desdeRemito !== []) {
            return $desdeRemito;
        }

        $ventaId = (int) ($filaRemito['venta_id'] ?? 0);
        if ($ventaId > 0) {
            $remitoId = (int) (Venta::query()->whereKey($ventaId)->value('remito_id') ?? 0);
            if ($remitoId > 0) {
                return $this->productosDesdeRemitoErp($remitoId);
            }
        }

        $numeroRemito = (int) ($filaRemito['numero_remito'] ?? 0);
        if ($numeroRemito > 0) {
            $remitoId = (int) (Remito::query()
                ->where('numero', $numeroRemito)
                ->orderByDesc('id')
                ->value('id') ?? 0);

            return $this->productosDesdeRemitoErp($remitoId);
        }

        return [];
    }

    /** @return list<array<string, mixed>> */
    private function productosDesdeRemitoErp(int $remitoId): array
    {
        if ($remitoId <= 0) {
            return [];
        }

        $remito = Remito::query()
            ->with(['remito_articulos.articulos.unidadesdemedidas'])
            ->find($remitoId);
        if (! $remito) {
            return [];
        }

        $productos = [];
        foreach ($remito->remito_articulos as $item) {
            $articulo = $item->articulos;
            if (! $articulo) {
                continue;
            }
            $sku = (string) ($articulo->sku ?? '');
            if ($this->esLineaExcluida($sku)) {
                continue;
            }

            $cantidad = (float) ($item->kilo ?? 0);
            if ($cantidad <= 0.00001) {
                $cantidad = (float) ($item->pieza ?? 0);
            }
            $cantidad = ArticuloCantidadAKilosSupport::aKilos($cantidad, $articulo);
            if ($cantidad <= 0.00001) {
                continue;
            }

            $this->acumularProducto($productos, $articulo, $sku, $cantidad);
        }

        return array_values($productos);
    }

    /**
     * @param  array<string, array<string, mixed>>  $productos
     */
    private function acumularProducto(array &$productos, Articulo $articulo, string $sku, float $cantidad): void
    {
        $codigoNomenclador = trim((string) ($articulo->nomenclador ?? ''));
        if ($codigoNomenclador === '' || $codigoNomenclador === '1') {
            // p-cot usa stkm_cod_nomenclador (6). En Bierzo los fiambres van 160100.
            $codigoNomenclador = '160100';
        }
        $codigoUmd = trim((string) ($articulo->unidadmedidanomenclador ?? ''));
        if ($codigoUmd === '') {
            $codigoUmd = '3';
        }

        $clave = $sku.'|'.$codigoNomenclador;
        if (! isset($productos[$clave])) {
            $productos[$clave] = [
                'sku' => $sku,
                'descripcion' => (string) ($articulo->descripcion ?? $sku),
                'codigo_nomenclador' => $codigoNomenclador,
                'codigo_umd' => $codigoUmd,
                'umd_descripcion' => (string) (optional($articulo->unidadesdemedidas)->nombre ?: 'KILO'),
                'cantidad' => 0.0,
            ];
        }
        $productos[$clave]['cantidad'] += $cantidad;
    }
}
