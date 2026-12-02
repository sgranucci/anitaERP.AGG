<?php

namespace App\Services\Ventas\CotElectronico;

use App\ApiAnita;
use App\Models\Configuracion\Empresa;
use App\Models\Stock\Articulo;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\CotRemitoEnvio;
use App\Models\Ventas\Remito;
use App\Models\Ventas\Venta;
use App\Support\Ventas\ArbaCotProvinciaSupport;
use App\Support\Ventas\CotFacturaEmitidaSupport;
use App\Support\Ventas\CotGuiaFacturaIdentidadSupport;
use App\Support\Ventas\CotImporteRemitoSupport;
use App\Support\Ventas\IvaVentas\IvaVentasDesgloseSupport;
use App\Support\Ventas\RemitoEstadosSupport;
use App\Support\Ventas\RemitoZSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Listado COT alineado a p-cot.c, con cruce por número (no por sucursal 1):
 * 1) Anita pendmae tipo REM del día (penm_expreso = reparto), excluye penm_ref_tipo = 'Z  '.
 * 2) Remitos anitaERP del día / reparto que no estén ya en pendmae (excluye origen asignakilos / remito Z).
 * 3) Anita comprob (comp_remito > 0 + comp_transporte = reparto) solo si no hay REM físico
 *    ni remito ERP con el mismo tipo+letra+número (p-cot buscaba solo sucursal 1; acá
 *    REM R 99 N cubre la factura con comp_remito = N). Tampoco si el número es remito Z.
 */
class CotRemitoConsultaService
{
    /** @var array<int, float> importe Anita venta indexado por número de remito */
    private array $importesAnitaPorNumeroRemito = [];

    /**
     * @param  list<array{transporte_id:int,codigo:string,nombre:string,patente:?string,cuit_chofer:?string}>  $repartos
     * @return list<array<string, mixed>>
     */
    public function listarRemitosDelDia(Carbon $fecha, array $repartos): array
    {
        $this->importesAnitaPorNumeroRemito = [];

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
        $codigosReparto = collect($repartos)
            ->map(fn ($r) => (int) preg_replace('/\D+/', '', (string) ($r['codigo'] ?? '')))
            ->filter(fn ($c) => $c > 0)
            ->unique()
            ->values()
            ->all();
        $repartosPorCodigo = collect($repartos)->keyBy(
            fn ($r) => (int) preg_replace('/\D+/', '', (string) ($r['codigo'] ?? ''))
        );

        $numerosRemitoZ = $this->numerosRemitoZExcluidos($fecha, $transporteIds, $codigosReparto);

        $anita = $this->listarDesdeAnita($fecha, $codigosReparto, $repartosPorCodigo, $numerosRemitoZ);
        $pendmae = [];
        $comprob = [];
        foreach ($anita as $fila) {
            if (($fila['origen'] ?? '') === 'anita_pendmae') {
                $pendmae[] = $fila;
            } else {
                $comprob[] = $fila;
            }
        }

        $erp = $this->listarDesdeRemitoErp($fecha, $transporteIds, $repartosPorId);

        // Físico primero: pendmae > ERP > factura Anita (sucursal 1 no debe tapar REM R 99 N).
        // Luego una sola fila por factura (ERP gana si el remito se regeneró).
        $filas = $this->fusionarRemitosSinDuplicar([$pendmae, $erp, $comprob]);
        $filas = $this->excluirRemitosZPorNumero($filas, $numerosRemitoZ);
        $filas = $this->fusionarPorFactura($filas);
        $filas = $this->aplicarImportesVentaAnita($filas);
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
     * @param  list<int>  $codigosReparto
     * @param  Collection<int|string, array<string, mixed>>  $repartosPorCodigo
     * @param  array<int, true>  $numerosRemitoZ
     * @return list<array<string, mixed>>
     */
    private function listarDesdeAnita(
        Carbon $fecha,
        array $codigosReparto,
        Collection $repartosPorCodigo,
        array $numerosRemitoZ = [],
    ): array {
        if ($codigosReparto === []) {
            return [];
        }

        $fechaAnita = (int) $fecha->format('Ymd');
        $remitosPendmae = $this->cargarPendmaeRemDelDia($fechaAnita, $codigosReparto);
        $numerosPendmae = [];
        foreach ($remitosPendmae as $penm) {
            $numeroPendmae = (int) ($penm->penm_nro ?? 0);
            if ($numeroPendmae > 0) {
                $numerosPendmae[$numeroPendmae] = true;
            }
        }

        $filas = [];
        $comprobs = $this->cargarComprobConRemito($fechaAnita, $codigosReparto);
        $importesVentaPorFactura = $this->cargarImportesVentaAnita($comprobs);
        $this->importesAnitaPorNumeroRemito = $this->indexarImportesVentaPorRemito(
            $comprobs,
            $importesVentaPorFactura
        );

        // Facturas con remito en comprob: solo si no hay REM físico con ese número
        // (cualquier sucursal; p-cot buscaba solo sucursal 1). Nunca remito Z.
        foreach ($comprobs as $comp) {
            $numeroRemito = (int) ($comp->comp_remito ?? 0);
            if ($numeroRemito <= 0) {
                continue;
            }

            if (isset($numerosPendmae[$numeroRemito]) || isset($numerosRemitoZ[$numeroRemito])) {
                continue;
            }

            $claveFactura = $this->claveFacturaAnita(
                trim((string) ($comp->comp_tipo ?? '')),
                trim((string) ($comp->comp_letra ?? '')),
                (int) ($comp->comp_sucursal ?? 0),
                (int) ($comp->comp_nro_fact ?? 0),
            );
            $fila = $this->mapearFilaDesdeAnitaComprob(
                $comp,
                $repartosPorCodigo,
                $fecha,
                (float) ($importesVentaPorFactura[$claveFactura] ?? 0),
            );
            if ($fila !== null) {
                $filas[] = $fila;
            }
        }

        // p-cot: luego remitos físicos pendmae REM
        foreach ($remitosPendmae as $penm) {
            $fila = $this->mapearFilaDesdeAnitaPendmae($penm, $repartosPorCodigo, $fecha);
            if ($fila !== null) {
                $filas[] = $fila;
            }
        }

        return $filas;
    }

    /**
     * @param  list<int>  $codigosReparto
     * @return list<object>
     */
    private function cargarComprobConRemito(int $fechaAnita, array $codigosReparto): array
    {
        $codigosSql = implode(',', array_map('intval', $codigosReparto));
        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'comprob',
            'campos' => '
                comp_cliente, comp_tipo, comp_letra, comp_sucursal, comp_nro_fact,
                comp_remito, comp_fecha, comp_transporte, comp_o_compra, comp_total,
                comp_iva, comp_exento, comp_gravado, comp_leyenda
            ',
            'whereArmado' => ' WHERE comp_fecha = '.$fechaAnita
                .' AND comp_remito > 0'
                .' AND comp_transporte IN ('.$codigosSql.') ',
        ];

        $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if ($parseado['error_lectura'] !== null) {
            Log::warning('cot_electronico.anita_comprob', ['mensaje' => $parseado['error_lectura']]);

            return [];
        }

        return $parseado['filas'];
    }

    /**
     * @param  list<int>  $codigosReparto
     * @return list<object>
     */
    private function cargarPendmaeRemDelDia(int $fechaAnita, array $codigosReparto): array
    {
        $codigosSql = implode(',', array_map('intval', $codigosReparto));
        $api = new ApiAnita();
        // Ferli no tiene penm_neto / penm_tot_seguro (sí Bierzo). El importe COT
        // se completa desde factura Anita/ERP; no pedir columnas que rompen el UNLOAD.
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'pendmae',
            'campos' => '
                penm_tipo, penm_letra, penm_sucursal, penm_nro, penm_cliente,
                penm_fecha, penm_expreso, penm_ref_tipo
            ',
            'whereArmado' => " WHERE penm_tipo = 'REM' AND penm_fecha = ".$fechaAnita
                .' AND penm_expreso IN ('.$codigosSql.') '
                .RemitoZSupport::sqlExcluyeRefTipoAnita(),
        ];

        $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if ($parseado['error_lectura'] !== null) {
            Log::warning('cot_electronico.anita_pendmae', ['mensaje' => $parseado['error_lectura']]);

            return [];
        }

        return array_values(array_filter(
            $parseado['filas'],
            static fn ($row) => ! RemitoZSupport::esRefTipoAnita($row->penm_ref_tipo ?? null)
        ));
    }

    /**
     * Números de remito Z del día (ERP origen asignakilos + Anita penm_ref_tipo Z).
     * Se usan para que comprob no reintroduzca el remito excluido de pendmae.
     *
     * @param  list<int>  $transporteIds
     * @param  list<int>  $codigosReparto
     * @return array<int, true>
     */
    private function numerosRemitoZExcluidos(Carbon $fecha, array $transporteIds, array $codigosReparto): array
    {
        $excluidos = [];

        if ($transporteIds !== []) {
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
        }

        if ($codigosReparto !== []) {
            foreach ($this->cargarPendmaeRemZDelDia((int) $fecha->format('Ymd'), $codigosReparto) as $penm) {
                $n = (int) ($penm->penm_nro ?? 0);
                if ($n > 0) {
                    $excluidos[$n] = true;
                }
            }
        }

        return $excluidos;
    }

    /**
     * @param  list<int>  $codigosReparto
     * @return list<object>
     */
    private function cargarPendmaeRemZDelDia(int $fechaAnita, array $codigosReparto): array
    {
        $codigosSql = implode(',', array_map('intval', $codigosReparto));
        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'pendmae',
            'campos' => 'penm_nro, penm_ref_tipo',
            'whereArmado' => " WHERE penm_tipo = 'REM' AND penm_fecha = ".$fechaAnita
                .' AND penm_expreso IN ('.$codigosSql.') '
                ." AND penm_ref_tipo = '".RemitoZSupport::REF_TIPO_ANITA_PAD."' ",
        ];

        $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if ($parseado['error_lectura'] !== null) {
            Log::warning('cot_electronico.anita_pendmae_z', ['mensaje' => $parseado['error_lectura']]);

            return [];
        }

        return array_values(array_filter(
            $parseado['filas'],
            static fn ($row) => RemitoZSupport::esRefTipoAnita($row->penm_ref_tipo ?? null)
        ));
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
            ->whereDate('fecha', $fechaSql)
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
            $filas[] = $this->mapearFilaDesdeRemito($remito, $repartosPorId, $fecha);
        }

        return $filas;
    }

    /**
     * @param  Collection<int|string, array<string, mixed>>  $repartosPorCodigo
     * @return array<string, mixed>|null
     */
    private function mapearFilaDesdeAnitaComprob(
        object $row,
        Collection $repartosPorCodigo,
        Carbon $fecha,
        float $importeVentaAnita = 0.0,
    ): ?array
    {
        $numeroRemito = (int) ($row->comp_remito ?? 0);
        if ($numeroRemito <= 0) {
            return null;
        }

        $codigoTransporte = (int) ($row->comp_transporte ?? 0);
        $reparto = $repartosPorCodigo->get($codigoTransporte, []);
        if ($reparto === []) {
            return null;
        }

        // p-cot: sucursal remito de factura siempre 1
        $sucursal = 1;
        $fechaRemito = $this->fechaDesdeAnita((int) ($row->comp_fecha ?? 0), $fecha);

        $codigoClienteAnita = trim((string) ($row->comp_cliente ?? ''));
        $cliente = $this->resolverClientePorCodigoAnita($codigoClienteAnita);
        $kilos = $this->kilosDesdeCompa(
            trim((string) ($row->comp_tipo ?? '')),
            trim((string) ($row->comp_letra ?? '')),
            (int) ($row->comp_sucursal ?? 0),
            (int) ($row->comp_nro_fact ?? 0),
        );

        $resuelto = CotImporteRemitoSupport::resolver([
            'factura_anita' => $importeVentaAnita,
        ]);

        $identidadFactura = CotGuiaFacturaIdentidadSupport::normalizar(
            trim((string) ($row->comp_tipo ?? '')),
            trim((string) ($row->comp_letra ?? '')),
            (int) ($row->comp_sucursal ?? 0),
            (int) ($row->comp_nro_fact ?? 0),
        );
        if (CotFacturaEmitidaSupport::clave($identidadFactura) === '') {
            $identidadFactura = null;
        }

        return CotImporteRemitoSupport::aplicarAFila([
            'clave' => $this->claveRemito('REM', 'R', $sucursal, $numeroRemito),
            'origen' => 'anita_comprob',
            'remito_id' => null,
            'venta_id' => null,
            'factura_identidad' => $identidadFactura,
            'anita' => [
                'fuente' => 'comprob',
                'tipo' => trim((string) ($row->comp_tipo ?? '')),
                'letra' => trim((string) ($row->comp_letra ?? '')),
                'sucursal_factura' => (int) ($row->comp_sucursal ?? 0),
                'nro_fact' => (int) ($row->comp_nro_fact ?? 0),
                'cliente_codigo' => $codigoClienteAnita,
            ],
            'cliente_id' => (int) ($cliente->id ?? 0) ?: null,
            'tipo' => 'REM',
            'letra' => 'R',
            'sucursal' => $sucursal,
            'numero_remito' => $numeroRemito,
            'fecha_remito' => $fechaRemito->format('Y-m-d'),
            'fecha_factura' => $fechaRemito->format('d/m/Y'),
            'desde_factura' => true,
            'factura_codigo' => $identidadFactura !== null
                ? CotFacturaEmitidaSupport::etiqueta($identidadFactura)
                : (trim((string) ($row->comp_tipo ?? ''))
                    .trim((string) ($row->comp_letra ?? ''))
                    .'-'
                    .str_pad((string) (int) ($row->comp_sucursal ?? 0), 5, '0', STR_PAD_LEFT)
                    .'-'
                    .str_pad((string) (int) ($row->comp_nro_fact ?? 0), 8, '0', STR_PAD_LEFT)),
            'cliente_codigo' => (string) ($cliente->codigo ?? ltrim($codigoClienteAnita, '0')),
            'cliente_nombre' => trim((string) ($cliente->nombre ?? $codigoClienteAnita)),
            'transporte_id' => (int) ($reparto['transporte_id'] ?? 0) ?: null,
            'transporte_codigo' => (string) ($reparto['codigo'] ?? $codigoTransporte),
            'transporte_nombre' => (string) ($reparto['nombre'] ?? ''),
            'patente' => (string) ($reparto['patente'] ?? ''),
            'cuit_chofer' => (string) ($reparto['cuit_chofer'] ?? ''),
            'kilos' => round($kilos, 2),
            'importe' => $resuelto['importe'] ?? 0.0,
            'ya_enviado' => false,
            'cot_previo' => null,
            'nro_unico_previo' => null,
            'error_previo' => null,
            'seleccionado' => true,
            'destinatario' => $this->destinatarioDesdeCliente($cliente, $codigoClienteAnita),
        ], $resuelto['importe'], $resuelto['origen']);
    }

    /**
     * @param  Collection<int|string, array<string, mixed>>  $repartosPorCodigo
     * @return array<string, mixed>|null
     */
    private function mapearFilaDesdeAnitaPendmae(object $row, Collection $repartosPorCodigo, Carbon $fecha): ?array
    {
        if (RemitoZSupport::esRefTipoAnita($row->penm_ref_tipo ?? null)) {
            return null;
        }

        $numeroRemito = (int) ($row->penm_nro ?? 0);
        if ($numeroRemito <= 0) {
            return null;
        }

        $codigoTransporte = (int) ($row->penm_expreso ?? 0);
        $reparto = $repartosPorCodigo->get($codigoTransporte, []);
        if ($reparto === []) {
            return null;
        }

        $letra = trim((string) ($row->penm_letra ?? 'R')) ?: 'R';
        $sucursal = (int) ($row->penm_sucursal ?? 1);
        if ($sucursal <= 0) {
            $sucursal = 1;
        }
        $fechaRemito = $this->fechaDesdeAnita((int) ($row->penm_fecha ?? 0), $fecha);

        $codigoClienteAnita = trim((string) ($row->penm_cliente ?? ''));
        $cliente = $this->resolverClientePorCodigoAnita($codigoClienteAnita);
        $kilos = $this->kilosDesdePendmov(
            trim((string) ($row->penm_tipo ?? 'REM')),
            $letra,
            $sucursal,
            $numeroRemito,
        );

        $resuelto = CotImporteRemitoSupport::resolver([
            'factura_anita' => $this->importesAnitaPorNumeroRemito[(int) $numeroRemito] ?? 0.0,
            'remito_anita' => CotImporteRemitoSupport::desdeAnitaPendmae($row),
        ]);
        if ($resuelto['importe'] === null) {
            $resuelto = CotImporteRemitoSupport::resolver([
                'remito_lineas' => $this->importeDesdePendmov(
                    trim((string) ($row->penm_tipo ?? 'REM')),
                    $letra,
                    $sucursal,
                    $numeroRemito,
                ),
            ]);
        }

        $fila = [
            'clave' => $this->claveRemito('REM', $letra, $sucursal, $numeroRemito),
            'origen' => 'anita_pendmae',
            'remito_id' => null,
            'venta_id' => null,
            'factura_identidad' => null,
            'anita' => [
                'fuente' => 'pendmae',
                'tipo' => trim((string) ($row->penm_tipo ?? 'REM')),
                'letra' => $letra,
                'sucursal_factura' => $sucursal,
                'nro_fact' => $numeroRemito,
                'cliente_codigo' => $codigoClienteAnita,
            ],
            'cliente_id' => (int) ($cliente->id ?? 0) ?: null,
            'tipo' => 'REM',
            'letra' => $letra,
            'sucursal' => $sucursal,
            'numero_remito' => $numeroRemito,
            'fecha_remito' => $fechaRemito->format('Y-m-d'),
            'fecha_factura' => $fechaRemito->format('d/m/Y'),
            'desde_factura' => false,
            'factura_codigo' => '',
            'cliente_codigo' => (string) ($cliente->codigo ?? ltrim($codigoClienteAnita, '0')),
            'cliente_nombre' => trim((string) ($cliente->nombre ?? $codigoClienteAnita)),
            'transporte_id' => (int) ($reparto['transporte_id'] ?? 0) ?: null,
            'transporte_codigo' => (string) ($reparto['codigo'] ?? $codigoTransporte),
            'transporte_nombre' => (string) ($reparto['nombre'] ?? ''),
            'patente' => (string) ($reparto['patente'] ?? ''),
            'cuit_chofer' => (string) ($reparto['cuit_chofer'] ?? ''),
            'kilos' => round($kilos, 2),
            'importe' => $resuelto['importe'] ?? 0.0,
            'ya_enviado' => false,
            'cot_previo' => null,
            'nro_unico_previo' => null,
            'error_previo' => null,
            'seleccionado' => true,
            'destinatario' => $this->destinatarioDesdeCliente($cliente, $codigoClienteAnita),
        ];

        return CotImporteRemitoSupport::aplicarAFila($fila, $resuelto['importe'], $resuelto['origen']);
    }

    /**
     * @param  Collection<int|string, array<string, mixed>>  $repartosPorId
     * @return array<string, mixed>
     */
    private function mapearFilaDesdeRemito(Remito $remito, Collection $repartosPorId, Carbon $fecha): array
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
            'factura_anita' => $this->importesAnitaPorNumeroRemito[$numeroRemito] ?? 0.0,
            'remito_erp' => $this->calcularImporteLineasRemito($remito),
        ]);

        $venta = $remito->ventas;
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
            'fecha_factura' => $fechaRemito->format('d/m/Y'),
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

    private function kilosDesdeCompa(string $tipo, string $letra, int $sucursal, int $nroFact): float
    {
        if ($tipo === '' || $nroFact <= 0) {
            return 0.0;
        }

        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'compaux',
            'campos' => 'compa_articulo, compa_cantidad, compa_pieza',
            'whereArmado' => " WHERE compa_tipo = '".$this->esc($tipo)
                ."' AND compa_letra = '".$this->esc($letra)
                ."' AND compa_sucursal = ".$sucursal
                .' AND compa_nro_fact = '.$nroFact.' ',
        ];
        $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if ($parseado['error_lectura'] !== null) {
            return 0.0;
        }

        return $this->sumarKilosArticulosAnita(
            $parseado['filas'],
            'compa_articulo',
            'compa_cantidad',
        );
    }

    private function kilosDesdePendmov(string $tipo, string $letra, int $sucursal, int $nro): float
    {
        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'pendmov',
            'campos' => 'penv_articulo, penv_cantidad, penv_pieza',
            'whereArmado' => " WHERE penv_tipo = '".$this->esc($tipo)
                ."' AND penv_letra = '".$this->esc($letra)
                ."' AND penv_sucursal = ".$sucursal
                .' AND penv_nro = '.$nro.' ',
        ];
        $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if ($parseado['error_lectura'] !== null) {
            return 0.0;
        }

        return $this->sumarKilosArticulosAnita(
            $parseado['filas'],
            'penv_articulo',
            'penv_cantidad',
        );
    }

    /**
     * @param  list<object>  $filas
     */
    private function sumarKilosArticulosAnita(array $filas, string $campoSku, string $campoCantidad): float
    {
        $total = 0.0;
        foreach ($filas as $linea) {
            $sku = trim((string) ($linea->{$campoSku} ?? ''));
            if ($this->esLineaExcluida($sku)) {
                continue;
            }

            $cantidad = (float) ($linea->{$campoCantidad} ?? 0);
            if ($cantidad <= 0) {
                continue;
            }

            $articulo = $this->resolverArticuloPorSku($sku);
            $um = strtoupper((string) optional($articulo?->unidadesdemedidas)->abreviatura);
            $peso = (float) ($articulo->peso ?? $articulo->coeficienteconversion ?? 0);

            if (str_starts_with($um, 'UN') && $peso > 0) {
                $total += $cantidad * $peso;
            } else {
                $total += $cantidad;
            }
        }

        return $total;
    }

    private function resolverArticuloPorSku(string $sku): ?Articulo
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }
        $skuAlt = ltrim($sku, '0');

        return Articulo::query()
            ->with('unidadesdemedidas')
            ->where(function ($q) use ($sku, $skuAlt) {
                $q->where('sku', $sku);
                if ($skuAlt !== '' && $skuAlt !== $sku) {
                    $q->orWhere('sku', $skuAlt);
                }
            })
            ->first();
    }

    private function sucursalDesdeRemito(Remito $remito): int
    {
        if ($remito->puntoventas) {
            return (int) $remito->puntoventas->codigo;
        }

        return (int) config('facturacion.PUNTOVENTA_REMITO', 1) ?: 1;
    }

    private function fechaDesdeAnita(int $fechaAnita, Carbon $fallback): Carbon
    {
        if ($fechaAnita >= 19000101) {
            try {
                return Carbon::createFromFormat('Ymd', (string) $fechaAnita)->startOfDay();
            } catch (\Throwable) {
            }
        }

        return $fallback->copy()->startOfDay();
    }

    private function resolverClientePorCodigoAnita(string $codigoClienteAnita): ?Cliente
    {
        $codigoClienteAnita = trim($codigoClienteAnita);
        if ($codigoClienteAnita === '') {
            return null;
        }

        $codigoSinCeros = ltrim($codigoClienteAnita, '0');

        return Cliente::query()
            ->with(['localidades', 'provincias', 'condicionivas', 'tipodocumentos'])
            ->where(function ($q) use ($codigoClienteAnita, $codigoSinCeros) {
                $q->where('codigo', $codigoClienteAnita);
                if ($codigoSinCeros !== '' && $codigoSinCeros !== $codigoClienteAnita) {
                    $q->orWhere('codigo', $codigoSinCeros);
                }
            })
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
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
     * La sucursal no entra: la factura Anita fuerza sucursal 1 y el físico puede ser 99.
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
     * Una sola fila por factura: si Anita dejó un remito viejo y el ERP regeneró otro, gana el ERP.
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
     * @param  list<object>  $comprobs
     * @return array<string, float>
     */
    private function cargarImportesVentaAnita(array $comprobs): array
    {
        $grupos = [];
        foreach ($comprobs as $comp) {
            $tipo = trim((string) ($comp->comp_tipo ?? ''));
            $letra = trim((string) ($comp->comp_letra ?? ''));
            $sucursal = (int) ($comp->comp_sucursal ?? 0);
            $nro = (int) ($comp->comp_nro_fact ?? 0);
            if ($tipo === '' || $nro <= 0) {
                continue;
            }
            $grupos[$tipo.'|'.$letra.'|'.$sucursal][] = $nro;
        }

        if ($grupos === []) {
            return [];
        }

        $api = new ApiAnita();
        $mapa = [];
        foreach ($grupos as $grupo => $numeros) {
            [$tipo, $letra, $sucursal] = explode('|', $grupo);
            $numeros = array_values(array_unique(array_map('intval', $numeros)));
            $data = [
                'acc' => 'list',
                'sistema' => 'ventas',
                'tabla' => 'venta',
                'campos' => 'ven_tipo, ven_letra, ven_sucursal, ven_nro, ven_gravado, ven_gravado_ot, ven_exento',
                'whereArmado' => " WHERE ven_tipo = '".$this->esc($tipo)
                    ."' AND ven_letra = '".$this->esc($letra)
                    ."' AND ven_sucursal = ".(int) $sucursal
                    .' AND ven_nro IN ('.implode(',', $numeros).') ',
            ];
            $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
            if ($parseado['error_lectura'] !== null) {
                Log::warning('cot_electronico.anita_venta_importe', [
                    'mensaje' => $parseado['error_lectura'],
                    'grupo' => $grupo,
                ]);

                continue;
            }

            foreach ($parseado['filas'] as $venta) {
                $clave = $this->claveFacturaAnita(
                    trim((string) ($venta->ven_tipo ?? $tipo)),
                    trim((string) ($venta->ven_letra ?? $letra)),
                    (int) ($venta->ven_sucursal ?? $sucursal),
                    (int) ($venta->ven_nro ?? 0),
                );
                $mapa[$clave] = CotImporteRemitoSupport::desdeAnitaVenta($venta);
            }
        }

        return $mapa;
    }

    /**
     * @param  list<object>  $comprobs
     * @param  array<string, float>  $importesVentaPorFactura
     * @return array<int, float>
     */
    private function indexarImportesVentaPorRemito(array $comprobs, array $importesVentaPorFactura): array
    {
        $porRemito = [];
        foreach ($comprobs as $comp) {
            $numeroRemito = (int) ($comp->comp_remito ?? 0);
            if ($numeroRemito <= 0) {
                continue;
            }
            $clave = $this->claveFacturaAnita(
                trim((string) ($comp->comp_tipo ?? '')),
                trim((string) ($comp->comp_letra ?? '')),
                (int) ($comp->comp_sucursal ?? 0),
                (int) ($comp->comp_nro_fact ?? 0),
            );
            $importe = CotImporteRemitoSupport::preferir(
                (float) ($importesVentaPorFactura[$clave] ?? 0),
                CotImporteRemitoSupport::desdeAnitaComprob($comp),
            );
            if (CotImporteRemitoSupport::esPlaceholder($importe)) {
                continue;
            }
            $porRemito[$numeroRemito] = $importe;
        }

        return $porRemito;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function aplicarImportesVentaAnita(array $filas): array
    {
        foreach ($filas as $i => $fila) {
            $numero = (int) ($fila['numero_remito'] ?? 0);
            $reemplazo = (float) ($this->importesAnitaPorNumeroRemito[$numero] ?? 0);
            if (! CotImporteRemitoSupport::esValidoParaCot($reemplazo)) {
                continue;
            }

            $actual = (float) ($fila['importe'] ?? 0);
            $filas[$i] = CotImporteRemitoSupport::aplicarAFila($fila, $reemplazo, 'factura_anita');
            if (! CotImporteRemitoSupport::esValidoParaCot($actual) || abs($actual - $reemplazo) > 0.02) {
                Log::info('cot_electronico.importe_desde_venta_anita', [
                    'numero_remito' => $numero,
                    'importe_anterior' => $actual,
                    'importe' => $filas[$i]['importe'],
                ]);
            }
        }

        return $filas;
    }

    /**
     * Si Anita no trajo gravado+exento, intenta la factura ERP del remito.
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

    private function claveFacturaAnita(string $tipo, string $letra, int $sucursal, int $numero): string
    {
        return implode('|', [$tipo, $letra, $sucursal, $numero]);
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

            $kilo = (float) ($item->kilo ?? 0);
            if ($kilo > 0) {
                $total += $kilo;
                continue;
            }

            $um = strtoupper((string) optional($articulo->unidadesdemedidas)->abreviatura);
            $cantidad = (float) ($item->pieza ?? 0);
            $peso = (float) ($articulo->peso ?? $articulo->coeficienteconversion ?? 0);
            if (str_starts_with($um, 'UN') && $peso > 0) {
                $total += $cantidad * $peso;
            } else {
                $total += $cantidad;
            }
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

    private function importeDesdePendmov(string $tipo, string $letra, int $sucursal, int $nro): float
    {
        if ($nro <= 0) {
            return 0.0;
        }

        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'pendmov',
            'campos' => 'penv_articulo, penv_cantidad, penv_precio, penv_kilos_reales, penv_dto_art',
            'whereArmado' => " WHERE penv_tipo = '".$this->esc($tipo)
                ."' AND penv_letra = '".$this->esc($letra)
                ."' AND penv_sucursal = ".$sucursal
                .' AND penv_nro = '.$nro.' ',
        ];
        $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if ($parseado['error_lectura'] !== null) {
            Log::warning('cot_electronico.anita_pendmov_importe', ['mensaje' => $parseado['error_lectura']]);

            return 0.0;
        }

        $total = 0.0;
        foreach ($parseado['filas'] as $linea) {
            $sku = trim((string) ($linea->penv_articulo ?? ''));
            if ($this->esLineaExcluida($sku)) {
                continue;
            }
            $cantidad = (float) ($linea->penv_kilos_reales ?? 0);
            if ($cantidad <= 0) {
                $cantidad = (float) ($linea->penv_cantidad ?? 0);
            }
            $precio = (float) ($linea->penv_precio ?? 0);
            $dto = (float) ($linea->penv_dto_art ?? 0);
            if ($cantidad <= 0 || $precio <= 0) {
                continue;
            }
            $netoLinea = $cantidad * $precio;
            if ($dto > 0 && $dto < 100) {
                $netoLinea *= (1 - $dto / 100);
            }
            $total += $netoLinea;
        }

        return $total;
    }

    private function esLineaExcluida(string $sku): bool
    {
        $sku = trim($sku);

        return $sku === ''
            || str_starts_with(strtolower($sku), 'texto')
            || $sku === '0000000000903';
    }

    /**
     * Pares (cantidad) de una factura Anita: suma compaux.compa_cantidad
     * (misma lógica que a-controlrem / p-cot, excluye texto y 903).
     */
    public function paresDesdeCompa(string $tipo, string $letra, int $sucursal, int $nroFact): float
    {
        $tipo = strtoupper(trim($tipo));
        $letra = strtoupper(trim($letra));
        if ($tipo === '' || $letra === '' || $nroFact <= 0) {
            return 0.0;
        }

        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'compaux',
            'campos' => 'compa_articulo, compa_cantidad',
            'whereArmado' => " WHERE compa_tipo = '".$this->esc($tipo)
                ."' AND compa_letra = '".$this->esc($letra)
                ."' AND compa_sucursal = ".$sucursal
                .' AND compa_nro_fact = '.$nroFact.' ',
        ];
        $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if ($parseado['error_lectura'] !== null) {
            return 0.0;
        }

        $total = 0.0;
        foreach ($parseado['filas'] as $linea) {
            $sku = trim((string) ($linea->compa_articulo ?? ''));
            if ($this->esLineaExcluida($sku)) {
                continue;
            }
            $cantidad = (float) ($linea->compa_cantidad ?? 0);
            if ($cantidad > 0) {
                $total += $cantidad;
            }
        }

        return round($total, 2);
    }

    private function esc(string $valor): string
    {
        return str_replace("'", "''", $valor);
    }

    public function resolverEmpresaEmisora(): ?Empresa
    {
        return Empresa::query()->orderBy('id')->first();
    }

    /**
     * Productos para archivo ARBA (compartic / pendmov / remito_articulo).
     *
     * @param  array<string, mixed>  $filaRemito
     * @return list<array<string, mixed>>
     */
    public function productosParaArchivo(array $filaRemito): array
    {
        $origen = (string) ($filaRemito['origen'] ?? '');

        if ($origen === 'erp') {
            return $this->productosDesdeRemitoErp((int) ($filaRemito['remito_id'] ?? 0));
        }

        if ($origen === 'cot_guia') {
            $desdeRemito = $this->productosDesdeRemitoErp((int) ($filaRemito['remito_id'] ?? 0));
            if ($desdeRemito !== []) {
                return $desdeRemito;
            }
        }

        $anita = $filaRemito['anita'] ?? null;
        if (! is_array($anita)) {
            return [];
        }

        if (($anita['fuente'] ?? '') === 'comprob' || ($anita['fuente'] ?? '') === 'guia') {
            return $this->productosDesdeCompa(
                (string) ($anita['tipo'] ?? ''),
                (string) ($anita['letra'] ?? ''),
                (int) ($anita['sucursal_factura'] ?? 0),
                (int) ($anita['nro_fact'] ?? 0),
            );
        }

        if (($anita['fuente'] ?? '') === 'pendmae') {
            return $this->productosDesdePendmov(
                (string) ($anita['tipo'] ?? 'REM'),
                (string) ($anita['letra'] ?? 'R'),
                (int) ($anita['sucursal_factura'] ?? 1),
                (int) ($anita['nro_fact'] ?? 0),
            );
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

            $um = strtoupper((string) optional($articulo->unidadesdemedidas)->abreviatura);
            $cantidad = (float) ($item->kilo ?? 0);
            if ($cantidad <= 0) {
                $cantidad = (float) ($item->pieza ?? 0);
                $peso = (float) ($articulo->peso ?? $articulo->coeficienteconversion ?? 0);
                if (str_starts_with($um, 'UN') && $peso > 0) {
                    $cantidad *= $peso;
                }
            }
            if ($cantidad <= 0) {
                continue;
            }

            $this->acumularProducto($productos, $articulo, $sku, $cantidad);
        }

        return array_values($productos);
    }

    /** @return list<array<string, mixed>> */
    private function productosDesdeCompa(string $tipo, string $letra, int $sucursal, int $nroFact): array
    {
        if ($tipo === '' || $nroFact <= 0) {
            return [];
        }

        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'compaux',
            'campos' => 'compa_articulo, compa_cantidad',
            'whereArmado' => " WHERE compa_tipo = '".$this->esc($tipo)
                ."' AND compa_letra = '".$this->esc($letra)
                ."' AND compa_sucursal = ".$sucursal
                .' AND compa_nro_fact = '.$nroFact.' ',
        ];
        $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if ($parseado['error_lectura'] !== null) {
            return [];
        }

        return $this->productosDesdeFilasAnita($parseado['filas'], 'compa_articulo', 'compa_cantidad');
    }

    /** @return list<array<string, mixed>> */
    private function productosDesdePendmov(string $tipo, string $letra, int $sucursal, int $nro): array
    {
        $api = new ApiAnita();
        $data = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'pendmov',
            'campos' => 'penv_articulo, penv_cantidad',
            'whereArmado' => " WHERE penv_tipo = '".$this->esc($tipo)
                ."' AND penv_letra = '".$this->esc($letra)
                ."' AND penv_sucursal = ".$sucursal
                .' AND penv_nro = '.$nro.' ',
        ];
        $parseado = ApiAnita::parsearRespuestaLista($api->apiCall($data));
        if ($parseado['error_lectura'] !== null) {
            return [];
        }

        return $this->productosDesdeFilasAnita($parseado['filas'], 'penv_articulo', 'penv_cantidad');
    }

    /**
     * @param  list<object>  $filas
     * @return list<array<string, mixed>>
     */
    private function productosDesdeFilasAnita(array $filas, string $campoSku, string $campoCantidad): array
    {
        $productos = [];
        foreach ($filas as $linea) {
            $sku = trim((string) ($linea->{$campoSku} ?? ''));
            if ($this->esLineaExcluida($sku)) {
                continue;
            }
            $cantidad = (float) ($linea->{$campoCantidad} ?? 0);
            if ($cantidad <= 0) {
                continue;
            }

            $articulo = $this->resolverArticuloPorSku($sku);
            if (! $articulo) {
                continue;
            }

            $um = strtoupper((string) optional($articulo->unidadesdemedidas)->abreviatura);
            $peso = (float) ($articulo->peso ?? $articulo->coeficienteconversion ?? 0);
            if (str_starts_with($um, 'UN') && $peso > 0) {
                $cantidad *= $peso;
            }

            $this->acumularProducto($productos, $articulo, (string) $articulo->sku, $cantidad);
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
