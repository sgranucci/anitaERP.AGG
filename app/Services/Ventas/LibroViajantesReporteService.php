<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\Caja\Cobranza;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\Cliente_Cuentacorriente_Aplicacion;
use App\Models\Ventas\Vendedor;
use App\Models\Ventas\Venta;
use App\Models\Ventas\Venta_Emision;
use App\Support\Configuracion\CotizacionVigenteSupport;
use App\Support\Ventas\AnitaImport\ClienteCuentacorrienteAnitaImportClaveSupport;
use App\Support\Ventas\IvaVentas\IvaVentasDesgloseSupport;
use App\Support\Ventas\LibroViajantesAnitaBridgeReader;
use App\Support\Ventas\LibroViajantesListadoFiltros;
use App\Support\Ventas\VentaNumerocomprobanteUnicidadSupport;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Libro de viajantes (Ley 14546 Art.10 / Anita l-viajante.c).
 * ERP primero; Anita completa claves faltantes. COA nunca.
 */
class LibroViajantesReporteService
{
    public function __construct(
        private readonly LibroViajantesAnitaBridgeReader $anitaReader,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{
     *   filas: list<array<string, mixed>>,
     *   totales: array<string, float|int>,
     *   errores: list<string>,
     *   avisos: list<string>
     * }
     */
    public function generar(array $filtros): array
    {
        $errores = [];
        $avisos = [];
        $detalles = [];
        $clavesErp = [];

        $fuente = LibroViajantesListadoFiltros::normalizarFuente($filtros['fuente'] ?? null);
        $vendedores = $this->mapaVendedores($filtros);

        if ($fuente !== LibroViajantesListadoFiltros::FUENTE_ANITA) {
            foreach ($this->leerVentasErp($filtros, $vendedores) as $fila) {
                $detalles[] = $fila;
                if (($fila['clave'] ?? '') !== '') {
                    $clavesErp[$fila['clave']] = true;
                }
            }
            foreach ($this->leerCobranzasErp($filtros, $vendedores) as $fila) {
                $detalles[] = $fila;
                if (($fila['clave'] ?? '') !== '') {
                    $clavesErp[$fila['clave']] = true;
                }
            }
        }

        if ($fuente !== LibroViajantesListadoFiltros::FUENTE_ERP) {
            foreach ($this->leerVentasAnita($filtros, $vendedores, $clavesErp, $errores) as $fila) {
                $detalles[] = $fila;
            }
            foreach ($this->leerCobranzasAnita($filtros, $vendedores, $clavesErp, $errores) as $fila) {
                $detalles[] = $fila;
            }
        }

        $this->enriquecerClientes($detalles, $errores);

        $filas = $this->aplanarConCortes($detalles, $vendedores);
        $totales = $this->totalesDesdeDetalles($detalles);

        if ($errores !== []) {
            $avisos[] = 'Algunas lecturas Anita fallaron; el listado puede estar incompleto.';
        }

        return [
            'filas' => $filas,
            'totales' => $totales,
            'errores' => $errores,
            'avisos' => $avisos,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     */
    public function paginarFilas(array $filas, int $perPage, int $page = 1): LengthAwarePaginator
    {
        $perPage = max(10, min(200, $perPage));
        $page = max(1, $page);
        $total = count($filas);
        $offset = ($page - 1) * $perPage;

        return new LengthAwarePaginator(
            array_slice($filas, $offset, $perPage),
            $total,
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function armarSubtitulo(array $filtros, string $empresaTexto): string
    {
        $parts = array_filter([
            $empresaTexto !== '' ? 'Empresa: '.$empresaTexto : null,
            LibroViajantesListadoFiltros::formatearPeriodoTexto($filtros),
            LibroViajantesListadoFiltros::formatearVendedorTexto($filtros),
            LibroViajantesListadoFiltros::formatearFuenteTexto($filtros),
            'Sin COA',
        ]);

        return implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return Collection<int, Vendedor> keyed by id
     */
    private function mapaVendedores(array $filtros): Collection
    {
        $desde = (string) ($filtros['vendedor_desde_codigo'] ?? '');
        $hasta = (string) ($filtros['vendedor_hasta_codigo'] ?? '');
        $desdeN = $desde !== '' ? (int) $desde : null;
        $hastaN = $hasta !== '' ? (int) $hasta : null;

        // Maestro chico: filtrar en PHP evita CAST UNSIGNED (no portable).
        return Vendedor::query()
            ->orderBy('codigo')
            ->get()
            ->filter(static function (Vendedor $v) use ($desdeN, $hastaN): bool {
                $cod = (int) $v->codigo;
                if ($desdeN !== null && $cod < $desdeN) {
                    return false;
                }
                if ($hastaN !== null && $cod > $hastaN) {
                    return false;
                }

                return true;
            })
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, Vendedor>  $vendedores
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function leerVentasErp(array $filtros, Collection $vendedores): array
    {
        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        $monedaId = (int) ($filtros['moneda_id'] ?? 1);
        $monedaOrigen = ! empty($filtros['moneda_origen']);
        $ids = $vendedores->keys()->all();
        if ($ids === []) {
            return [];
        }

        $ventas = Venta::query()
            ->with([
                'tipotransacciones:id,abreviatura,nombre,signo',
                'clientes:id,codigo,nombre,numerodocumento',
                'puntoventas:id,codigo,empresa_id',
                'venta_impuestos',
            ])
            ->whereIn('vendedor_id', $ids)
            ->whereHas('puntoventas', fn ($q) => $q->where('empresa_id', $empresaId))
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->where(function ($q) {
                $q->whereNull('nombre')
                    ->orWhereRaw("UPPER(TRIM(nombre)) NOT LIKE 'ANULADA%'");
            })
            ->orderBy('vendedor_id')
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($ventas as $venta) {
            if (VentaNumerocomprobanteUnicidadSupport::esEspejoAnitaCedido((string) $venta->codigo)) {
                continue;
            }
            if (IvaVentasDesgloseSupport::esAnulada($venta)) {
                continue;
            }
            $abrev = strtoupper(trim((string) ($venta->tipotransacciones?->abreviatura ?? '')));
            if ($abrev === '' || $abrev === 'PRE' || LibroViajantesListadoFiltros::esTipoExcluidoSiempre($abrev)) {
                continue;
            }
            if ($monedaOrigen && (int) $venta->moneda_id !== $monedaId) {
                continue;
            }

            $vendedor = $vendedores->get((int) $venta->vendedor_id);
            if ($vendedor === null) {
                continue;
            }

            $fechaYmd = $this->fechaYmd($venta->fecha);
            $coef = $this->coeficienteMoneda(
                $monedaId,
                (int) ($venta->moneda_id ?? 1),
                (float) ($venta->cotizacion ?? 0),
                $fechaYmd,
                $monedaOrigen,
            );
            if ($coef === null) {
                continue;
            }

            $montos = IvaVentasDesgloseSupport::columnasDesdeVenta($venta, $coef);
            $gravado = (float) ($montos['neto_gravado'] ?? 0) + (float) ($montos['exento'] ?? 0) + (float) ($montos['no_gravado'] ?? 0);
            $total = (float) ($montos['total'] ?? 0);
            $signoListado = $this->signoTipoAnita($abrev);
            $signoDesglose = IvaVentasDesgloseSupport::signoVenta($venta);
            if ($signoDesglose != 0.0 && abs($signoListado - $signoDesglose) > 0.1) {
                $factor = $signoListado / $signoDesglose;
                $gravado *= $factor;
                $total *= $factor;
            }

            $seccion = LibroViajantesListadoFiltros::esTipoDescuento($abrev)
                ? LibroViajantesListadoFiltros::SECCION_DESCUENTOS
                : LibroViajantesListadoFiltros::SECCION_VENTAS;

            $porcVta = (float) ($vendedor->comisionventa ?? 0);
            $porcCob = (float) ($vendedor->comisioncobranza ?? 0);
            $porc = $seccion === LibroViajantesListadoFiltros::SECCION_VENTAS ? $porcVta : $porcCob;
            $comision = round(abs($gravado) * $porc / 100.0 * ($gravado < 0 ? -1.0 : 1.0), 2);

            $clave = ClienteCuentacorrienteAnitaImportClaveSupport::claveDesdeCodigoVenta((string) $venta->codigo)
                ?? ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento(
                    $abrev,
                    IvaVentasDesgloseSupport::letra($venta),
                    (int) preg_replace('/\D/', '', (string) ($venta->puntoventas?->codigo ?? '0')),
                    (int) $venta->numerocomprobante,
                );

            $cuit = trim((string) ($venta->nroinscripcion ?? ''));
            if ($cuit === '') {
                $cuit = trim((string) ($venta->clientes?->numerodocumento ?? ''));
            }

            $out[] = $this->filaDetalle([
                'seccion' => $seccion,
                'tip' => $abrev,
                'numero' => $this->formatearNumeroDesdeCodigo((string) $venta->codigo, (int) $venta->numerocomprobante),
                'fecha' => $fechaYmd !== '' ? date('d/m/Y', strtotime($fechaYmd)) : '',
                'fecha_ymd' => $fechaYmd,
                'cliente_id' => (int) ($venta->cliente_id ?? 0),
                'cliente_codigo' => (string) ($venta->clientes?->codigo ?? ''),
                'cliente_nombre' => (string) ($venta->clientes?->nombre ?? $venta->nombre ?? ''),
                'cuit' => $cuit,
                'gravado' => round($gravado, 2),
                'total' => round($total, 2),
                'porcentaje' => $porc,
                'comision' => $comision,
                'vendedor_id' => (int) $vendedor->id,
                'vendedor_codigo' => trim((string) ($vendedor->codigo ?? '')),
                'vendedor_nombre' => trim((string) ($vendedor->nombre ?? '')),
                'venta_id' => (int) $venta->id,
                'clave' => $clave,
                'fuente' => 'erp',
                'orden_ymd' => $fechaYmd,
                'nombreempresa' => (string) ($venta->puntoventas?->empresas?->nombre ?? ''),
            ]);
        }

        return $out;
    }

    /**
     * @param  Collection<int, Vendedor>  $vendedores
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function leerCobranzasErp(array $filtros, Collection $vendedores): array
    {
        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        $monedaId = (int) ($filtros['moneda_id'] ?? 1);
        $monedaOrigen = ! empty($filtros['moneda_origen']);
        $idsVendedor = $vendedores->keys()->all();
        if ($idsVendedor === []) {
            return [];
        }

        $apps = Cliente_Cuentacorriente_Aplicacion::query()
            ->with([
                'cobranzas.tipotransaccioncajas:id,abreviatura,nombre',
                'cobranzas.clientes:id,codigo,nombre,numerodocumento',
                'ventasaplicados.tipotransacciones:id,abreviatura,nombre,signo',
                'ventasaplicados.clientes:id,codigo,nombre,numerodocumento',
                'ventasaplicados.puntoventas:id,codigo,empresa_id',
                'ventasaplicados.venta_impuestos',
                'ventasaplicados.venta_emisiones.impuestos:id,valor,codigo',
            ])
            ->where('empresa_id', $empresaId)
            ->whereNotNull('cobranza_id')
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->whereHas('ventasaplicados', fn ($q) => $q->whereIn('vendedor_id', $idsVendedor))
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($apps as $app) {
            /** @var Cobranza|null $cobranza */
            $cobranza = $app->cobranzas;
            if ($cobranza === null) {
                continue;
            }
            $tipCob = strtoupper(trim((string) ($cobranza->tipotransaccioncajas?->abreviatura ?? 'COB')));
            if (! LibroViajantesListadoFiltros::esTipoCobranzaAdmitido($tipCob)) {
                continue;
            }
            if ($monedaOrigen && (int) $cobranza->moneda_id !== $monedaId) {
                continue;
            }

            /** @var Venta|null $venta */
            $venta = $app->ventasaplicados;
            if ($venta === null) {
                continue;
            }
            $vendedor = $vendedores->get((int) $venta->vendedor_id);
            if ($vendedor === null) {
                continue;
            }

            $fechaYmd = $this->fechaYmd($app->fecha ?? $cobranza->fecha);
            $coef = $this->coeficienteMoneda(
                $monedaId,
                (int) ($cobranza->moneda_id ?? 1),
                (float) ($cobranza->cotizacion ?? 0),
                $fechaYmd,
                $monedaOrigen,
            );
            if ($coef === null) {
                continue;
            }

            $montoApAbs = abs(round((float) ($app->total ?? 0) * $coef, 2));
            $montosVenta = IvaVentasDesgloseSupport::columnasDesdeVenta($venta, 1.0);
            $gravadoVentaAbs = abs((float) ($montosVenta['neto_gravado'] ?? 0)
                + (float) ($montosVenta['exento'] ?? 0)
                + (float) ($montosVenta['no_gravado'] ?? 0));
            $totalVentaAbs = abs((float) ($montosVenta['total'] ?? 0));
            $abrevFac = strtoupper(trim((string) ($venta->tipotransacciones?->abreviatura ?? '')));
            $signo = $this->signoTipoAnita($abrevFac);
            $gravado = $totalVentaAbs > 0.0001
                ? round($signo * $montoApAbs * $gravadoVentaAbs / $totalVentaAbs, 2)
                : 0.0;
            $montoAp = round($signo * $montoApAbs, 2);

            $porc = (float) ($vendedor->comisioncobranza ?? 0);
            $comision = round($gravado * $porc / 100.0, 2);

            $nroRec = (int) ($cobranza->numerotransaccion ?? $cobranza->id);
            $claveCob = ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento($tipCob, ' ', 0, $nroRec);
            $claveFac = ClienteCuentacorrienteAnitaImportClaveSupport::claveDesdeCodigoVenta((string) $venta->codigo)
                ?? ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento(
                    $abrevFac,
                    IvaVentasDesgloseSupport::letra($venta),
                    (int) preg_replace('/\D/', '', (string) ($venta->puntoventas?->codigo ?? '0')),
                    (int) $venta->numerocomprobante,
                );
            $clave = $claveCob.'|'.$claveFac;

            $cliente = $venta->clientes ?? $cobranza->clientes;
            $cuit = trim((string) ($venta->nroinscripcion ?? ''));
            if ($cuit === '') {
                $cuit = trim((string) ($cliente?->numerodocumento ?? ''));
            }

            $fechaComp = $this->fechaYmd($venta->fecha);
            $letraFac = IvaVentasDesgloseSupport::letra($venta);
            $sucFac = (int) preg_replace('/\D/', '', (string) ($venta->puntoventas?->codigo ?? '0'));
            $nroFac = (int) $venta->numerocomprobante;

            $out[] = $this->filaDetalle([
                'seccion' => LibroViajantesListadoFiltros::SECCION_COBRANZAS,
                'tip' => $abrevFac !== '' ? $abrevFac : $tipCob,
                'numero' => $this->formatearNumeroDesdeCodigo((string) $venta->codigo, $nroFac),
                'fecha' => $fechaComp !== '' ? date('d/m/Y', strtotime($fechaComp)) : '',
                'fecha_ymd' => $fechaComp,
                'orden_ymd' => $fechaYmd,
                'cliente_id' => (int) ($cliente?->id ?? 0),
                'cliente_codigo' => (string) ($cliente?->codigo ?? ''),
                'cliente_nombre' => (string) ($cliente?->nombre ?? ''),
                'cuit' => $cuit,
                'gravado' => $gravado,
                'total' => $montoAp,
                'porcentaje' => $porc,
                'comision' => $comision,
                'vendedor_id' => (int) $vendedor->id,
                'vendedor_codigo' => trim((string) ($vendedor->codigo ?? '')),
                'vendedor_nombre' => trim((string) ($vendedor->nombre ?? '')),
                'venta_id' => (int) $venta->id,
                'cobranza_id' => (int) $cobranza->id,
                'clave' => $clave,
                'fuente' => 'erp',
            ]);

            $totalVentaDoc = abs((float) ($venta->total ?? 0));
            $coefPago = $totalVentaDoc > 0.0001
                ? abs((float) ($app->total ?? 0)) / $totalVentaDoc
                : 0.0;
            $bonif = $this->bonificacionDesdeEmisionesErp($venta, $signo);
            $filaNcb = $this->filaBonificacionCobranza(
                $bonif,
                $coefPago,
                $coef,
                $porc,
                [
                    'fecha_ymd' => $fechaComp,
                    'orden_ymd' => $fechaYmd,
                    'cliente_id' => (int) ($cliente?->id ?? 0),
                    'cliente_codigo' => (string) ($cliente?->codigo ?? ''),
                    'cliente_nombre' => (string) ($cliente?->nombre ?? ''),
                    'cuit' => $cuit,
                    'numero' => $this->formatearNumeroAnita($letraFac, $sucFac, $nroFac),
                    'vendedor_id' => (int) $vendedor->id,
                    'vendedor_codigo' => trim((string) ($vendedor->codigo ?? '')),
                    'vendedor_nombre' => trim((string) ($vendedor->nombre ?? '')),
                    'venta_id' => (int) $venta->id,
                    'cobranza_id' => (int) $cobranza->id,
                    'clave' => $clave.'|NCB',
                    'fuente' => 'erp',
                ],
            );
            if ($filaNcb !== null) {
                $out[] = $filaNcb;
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, Vendedor>  $vendedores
     * @param  array<string, true>  $clavesErp
     * @param  list<string>  $errores
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function leerVentasAnita(array $filtros, Collection $vendedores, array $clavesErp, array &$errores): array
    {
        $monedaId = (int) ($filtros['moneda_id'] ?? 1);
        $monedaOrigen = ! empty($filtros['moneda_origen']);
        $porCodigo = $vendedores->keyBy(fn (Vendedor $v) => (string) ((int) $v->codigo));

        $filas = $this->anitaReader->listarVentas(
            (int) $filtros['empresa_id'],
            (string) $filtros['fecha_desde'],
            (string) $filtros['fecha_hasta'],
            $errores,
        );

        $out = [];
        foreach ($filas as $fila) {
            $tipo = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($fila['ven_tipo'] ?? ''));
            $letra = ClienteCuentacorrienteAnitaImportClaveSupport::letra((string) ($fila['ven_letra'] ?? ''));
            $suc = (int) ($fila['ven_sucursal'] ?? 0);
            $nro = (int) ($fila['ven_nro'] ?? 0);
            $clave = ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento($tipo, $letra, $suc, $nro);
            if (isset($clavesErp[$clave])) {
                continue;
            }

            $codVend = (string) ((int) ($fila['ven_vendedor'] ?? 0));
            $vendedor = $porCodigo->get($codVend);
            if ($vendedor === null) {
                continue;
            }

            $codMonAnita = (int) preg_replace('/\D/', '', (string) ($fila['ven_cod_mon'] ?? '1'));
            if ($codMonAnita <= 0) {
                $codMonAnita = 1;
            }
            $fechaYmd = ClienteCuentacorrienteAnitaImportClaveSupport::fechaIsoDesdeAnita((int) ($fila['ven_fecha'] ?? 0));
            $coef = $this->coeficienteMoneda(
                $monedaId,
                $codMonAnita,
                (float) ($fila['ven_cotizacion'] ?? 0),
                $fechaYmd,
                $monedaOrigen,
            );
            if ($coef === null) {
                continue;
            }

            $signo = $this->signoTipoAnita($tipo);
            $gravadoRaw = (float) ($fila['ven_gravado'] ?? 0)
                + (float) ($fila['ven_gravado_ot'] ?? 0)
                + (float) ($fila['ven_exento'] ?? 0);
            $terminal = strtoupper(trim((string) ($fila['ven_terminal'] ?? '')));
            if (str_starts_with($terminal, 'ERP')) {
                $gravadoRaw -= (float) ($fila['ven_logistica'] ?? 0);
            }
            $gravado = round($signo * $coef * $gravadoRaw, 2);
            $total = round($signo * $coef * (float) ($fila['ven_monto'] ?? 0), 2);

            $seccion = LibroViajantesListadoFiltros::esTipoDescuento($tipo)
                ? LibroViajantesListadoFiltros::SECCION_DESCUENTOS
                : LibroViajantesListadoFiltros::SECCION_VENTAS;

            $porcVta = (float) ($vendedor->comisionventa ?? 0);
            $porcCob = (float) ($vendedor->comisioncobranza ?? 0);
            $porc = $seccion === LibroViajantesListadoFiltros::SECCION_VENTAS ? $porcVta : $porcCob;
            $comision = round(abs($gravado) * $porc / 100.0 * ($gravado < 0 ? -1.0 : 1.0), 2);

            $out[] = $this->filaDetalle([
                'seccion' => $seccion,
                'tip' => $tipo,
                'numero' => $this->formatearNumeroAnita($letra, $suc, $nro),
                'fecha' => $fechaYmd !== '' ? date('d/m/Y', strtotime($fechaYmd)) : '',
                'fecha_ymd' => $fechaYmd,
                'cliente_codigo' => ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoAnita((string) ($fila['ven_cliente'] ?? '')),
                'cliente_nombre' => trim((string) ($fila['ven_nombre_cliente'] ?? '')),
                'cuit' => trim((string) ($fila['ven_cuit_cli'] ?? '')),
                'gravado' => $gravado,
                'total' => $total,
                'porcentaje' => $porc,
                'comision' => $comision,
                'vendedor_id' => (int) $vendedor->id,
                'vendedor_codigo' => trim((string) ($vendedor->codigo ?? '')),
                'vendedor_nombre' => trim((string) ($vendedor->nombre ?? '')),
                'clave' => $clave,
                'fuente' => 'anita',
                'orden_ymd' => $fechaYmd,
            ]);
        }

        return $out;
    }

    /**
     * @param  Collection<int, Vendedor>  $vendedores
     * @param  array<string, true>  $clavesErp
     * @param  list<string>  $errores
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function leerCobranzasAnita(array $filtros, Collection $vendedores, array $clavesErp, array &$errores): array
    {
        $monedaId = (int) ($filtros['moneda_id'] ?? 1);
        $monedaOrigen = ! empty($filtros['moneda_origen']);
        $porCodigo = $vendedores->keyBy(fn (Vendedor $v) => (string) ((int) $v->codigo));

        $apps = $this->anitaReader->listarAplicacionesCobranza(
            (int) $filtros['empresa_id'],
            (string) $filtros['fecha_desde'],
            (string) $filtros['fecha_hasta'],
            $errores,
        );
        if ($apps === []) {
            return [];
        }

        $lookups = [];
        foreach ($apps as $fila) {
            $tipoCob = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($fila['axp_tipo'] ?? ''));
            if ($tipoCob === 'COC') {
                $lookups[] = [
                    'tipo' => 'FAC',
                    'letra' => ClienteCuentacorrienteAnitaImportClaveSupport::letra(
                        (string) ($fila['axp_letra_comp'] ?? $fila['axp_letra_cob'] ?? ''),
                    ),
                    'sucursal' => (int) ($fila['axp_sucursal'] ?? $fila['axp_sucursal_cob'] ?? 0),
                    'nro' => (int) ($fila['axp_rec'] ?? 0),
                ];
            } else {
                $tipoApli = ClienteCuentacorrienteAnitaImportClaveSupport::tipo(
                    (string) ($fila['axp_tipo_ap'] ?? ''),
                );
                $lookups[] = [
                    'tipo' => $tipoApli,
                    // En Bierzo axp_sucursal guarda la sucursal del comprobante aplicado.
                    'letra' => ClienteCuentacorrienteAnitaImportClaveSupport::letra((string) ($fila['axp_letra_comp'] ?? '')),
                    'sucursal' => (int) ($fila['axp_sucursal'] ?? 0),
                    'nro' => (int) ($fila['axp_nro'] ?? 0),
                ];
            }
        }
        $ventasIdx = $this->anitaReader->indexarVentasPorClave($lookups, $errores);
        $stkmovIdx = $this->anitaReader->indexarStkmovPorClave($lookups, $errores);

        $out = [];
        foreach ($apps as $fila) {
            $tipoCob = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($fila['axp_tipo'] ?? ''));
            $nroRec = (int) ($fila['axp_rec'] ?? 0);

            if ($tipoCob === 'COC') {
                $tipoFac = 'FAC';
                $letraFac = ClienteCuentacorrienteAnitaImportClaveSupport::letra(
                    (string) ($fila['axp_letra_comp'] ?? $fila['axp_letra_cob'] ?? ''),
                );
                $sucFac = (int) ($fila['axp_sucursal'] ?? $fila['axp_sucursal_cob'] ?? 0);
                $nroFac = $nroRec;
            } else {
                $tipoFac = ClienteCuentacorrienteAnitaImportClaveSupport::tipo(
                    (string) ($fila['axp_tipo_ap'] ?? ''),
                );
                $letraFac = ClienteCuentacorrienteAnitaImportClaveSupport::letra((string) ($fila['axp_letra_comp'] ?? ''));
                $sucFac = (int) ($fila['axp_sucursal'] ?? 0);
                $nroFac = (int) ($fila['axp_nro'] ?? 0);
            }

            $claveFac = ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento($tipoFac, $letraFac, $sucFac, $nroFac);
            $claveCob = ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento($tipoCob, ' ', 0, $nroRec);
            $clave = $claveCob.'|'.$claveFac;
            if (isset($clavesErp[$clave])) {
                continue;
            }

            $ventaFila = $ventasIdx[$claveFac] ?? null;
            if ($ventaFila === null) {
                continue;
            }

            $codVend = (string) ((int) ($fila['axp_vendedor'] ?? 0));
            if ($codVend === '0') {
                $codVend = (string) ((int) ($ventaFila['ven_vendedor'] ?? 0));
            }
            $vendedor = $porCodigo->get($codVend);
            if ($vendedor === null) {
                continue;
            }

            $codMonAnita = (int) preg_replace('/\D/', '', (string) ($fila['axp_cod_mon_co'] ?? $ventaFila['ven_cod_mon'] ?? '1'));
            if ($codMonAnita <= 0) {
                $codMonAnita = 1;
            }
            $fechaCobYmd = ClienteCuentacorrienteAnitaImportClaveSupport::fechaIsoDesdeAnita((int) ($fila['axp_fecha'] ?? 0));
            $fechaCompYmd = ClienteCuentacorrienteAnitaImportClaveSupport::fechaIsoDesdeAnita((int) ($ventaFila['ven_fecha'] ?? 0));
            $coef = $this->coeficienteMoneda(
                $monedaId,
                $codMonAnita,
                (float) ($ventaFila['ven_cotizacion'] ?? 0),
                $fechaCobYmd,
                $monedaOrigen,
            );
            if ($coef === null) {
                continue;
            }

            $signo = $this->signoTipoAnita($tipoFac);
            $montoApRaw = abs((float) ($fila['axp_monto_ap'] ?? 0));
            $montoAp = round($signo * $montoApRaw * $coef, 2);
            $gravadoVenta = (float) ($ventaFila['ven_gravado'] ?? 0)
                + (float) ($ventaFila['ven_gravado_ot'] ?? 0)
                + (float) ($ventaFila['ven_exento'] ?? 0);
            $terminal = strtoupper(trim((string) ($ventaFila['ven_terminal'] ?? '')));
            if (str_starts_with($terminal, 'ERP')) {
                $gravadoVenta -= (float) ($ventaFila['ven_logistica'] ?? 0);
            }
            $montoVenta = (float) ($ventaFila['ven_monto'] ?? 0);
            // C: axp_monto_ap * gravado / monto * coef, con signo del comprobante aplicado.
            $gravado = abs($montoVenta) > 0.0001
                ? round($signo * $montoApRaw * abs($gravadoVenta) / abs($montoVenta) * $coef, 2)
                : 0.0;

            $porc = (float) ($vendedor->comisioncobranza ?? 0);
            $comision = round($gravado * $porc / 100.0, 2);
            $clienteCodigo = ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoAnita(
                (string) ($fila['axp_pro'] ?? $ventaFila['ven_cliente'] ?? ''),
            );

            $out[] = $this->filaDetalle([
                'seccion' => LibroViajantesListadoFiltros::SECCION_COBRANZAS,
                'tip' => $tipoFac,
                'numero' => $this->formatearNumeroAnita($letraFac, $sucFac, $nroFac),
                'fecha' => $fechaCompYmd !== '' ? date('d/m/Y', strtotime($fechaCompYmd)) : '',
                'fecha_ymd' => $fechaCompYmd,
                'orden_ymd' => $fechaCobYmd,
                'cliente_codigo' => $clienteCodigo,
                'cliente_nombre' => trim((string) ($ventaFila['ven_nombre_cliente'] ?? '')),
                'cuit' => trim((string) ($ventaFila['ven_cuit_cli'] ?? '')),
                'gravado' => $gravado,
                'total' => $montoAp,
                'porcentaje' => $porc,
                'comision' => $comision,
                'vendedor_id' => (int) $vendedor->id,
                'vendedor_codigo' => trim((string) ($vendedor->codigo ?? '')),
                'vendedor_nombre' => trim((string) ($vendedor->nombre ?? '')),
                'clave' => $clave,
                'fuente' => 'anita',
            ]);

            $coefPago = abs($montoVenta) > 0.0001 ? $montoApRaw / abs($montoVenta) : 0.0;
            $bonif = $this->bonificacionDesdeStkmov($stkmovIdx[$claveFac] ?? [], $signo);
            $filaNcb = $this->filaBonificacionCobranza(
                $bonif,
                $coefPago,
                $coef,
                $porc,
                [
                    'fecha_ymd' => $fechaCompYmd,
                    'orden_ymd' => $fechaCobYmd,
                    'cliente_codigo' => $clienteCodigo,
                    'cliente_nombre' => trim((string) ($ventaFila['ven_nombre_cliente'] ?? '')),
                    'cuit' => trim((string) ($ventaFila['ven_cuit_cli'] ?? '')),
                    'numero' => $this->formatearNumeroAnita($letraFac, $sucFac, $nroFac),
                    'vendedor_id' => (int) $vendedor->id,
                    'vendedor_codigo' => trim((string) ($vendedor->codigo ?? '')),
                    'vendedor_nombre' => trim((string) ($vendedor->nombre ?? '')),
                    'clave' => $clave.'|NCB',
                    'fuente' => 'anita',
                ],
            );
            if ($filaNcb !== null) {
                $out[] = $filaNcb;
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $detalles
     * @param  Collection<int, Vendedor>  $vendedores
     * @return list<array<string, mixed>>
     */
    private function aplanarConCortes(array $detalles, Collection $vendedores): array
    {
        $porVend = [];
        foreach ($detalles as $d) {
            $cod = (string) ($d['vendedor_codigo'] ?? '');
            $porVend[$cod][] = $d;
        }

        uksort($porVend, static function (string $a, string $b): int {
            $cmp = ((int) $a) <=> ((int) $b);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp($a, $b);
        });

        $filas = [];
        $totalGral = self::totalesVacios();

        foreach ($porVend as $codVend => $items) {
            $nombre = (string) ($items[0]['vendedor_nombre'] ?? '');
            $filas[] = $this->filaCorte([
                'tipo_fila' => 'header_vendedor',
                'cliente_nombre' => 'Viajante '.$codVend.' — '.$nombre,
                'vendedor_codigo' => $codVend,
                'vendedor_nombre' => $nombre,
            ]);

            $totVend = self::totalesVacios();
            foreach ([
                LibroViajantesListadoFiltros::SECCION_VENTAS => 'V E N T A S',
                LibroViajantesListadoFiltros::SECCION_COBRANZAS => 'C O B R A N Z A S',
                LibroViajantesListadoFiltros::SECCION_DESCUENTOS => 'D E S C U E N T O S',
            ] as $seccion => $titulo) {
                $deSeccion = array_values(array_filter(
                    $items,
                    static fn (array $r) => ($r['seccion'] ?? '') === $seccion,
                ));
                usort($deSeccion, static function (array $a, array $b): int {
                    $oa = (string) (($a['orden_ymd'] ?? '') !== '' ? $a['orden_ymd'] : ($a['fecha_ymd'] ?? ''));
                    $ob = (string) (($b['orden_ymd'] ?? '') !== '' ? $b['orden_ymd'] : ($b['fecha_ymd'] ?? ''));
                    $cmp = strcmp($oa, $ob);
                    if ($cmp !== 0) {
                        return $cmp;
                    }

                    return strcmp((string) ($a['numero'] ?? ''), (string) ($b['numero'] ?? ''));
                });
                if ($deSeccion === []) {
                    continue;
                }

                $filas[] = $this->filaCorte([
                    'tipo_fila' => 'header_seccion',
                    'cliente_nombre' => $titulo,
                    'seccion' => $seccion,
                    'vendedor_codigo' => $codVend,
                ]);

                $totSec = self::totalesVacios();
                foreach ($deSeccion as $row) {
                    $filas[] = $row;
                    self::acumular($totSec, $row);
                    self::acumular($totVend, $row);
                    self::acumular($totalGral, $row);
                }
                self::cerrarComision($totSec);

                $filas[] = $this->filaCorte(array_merge($totSec, [
                    'tipo_fila' => 'subtotal_seccion',
                    'cliente_nombre' => 'Total '.$seccion.' '.$codVend.' '.$nombre,
                    'seccion' => $seccion,
                    'vendedor_codigo' => $codVend,
                ]));
            }

            self::cerrarComision($totVend);
            $filas[] = $this->filaCorte(array_merge($totVend, [
                'tipo_fila' => 'subtotal_vendedor',
                'cliente_nombre' => 'Totales de: ('.$codVend.') '.$nombre,
                'vendedor_codigo' => $codVend,
                'vendedor_nombre' => $nombre,
            ]));
        }

        if ($detalles !== []) {
            self::cerrarComision($totalGral);
            $filas[] = $this->filaCorte(array_merge($totalGral, [
                'tipo_fila' => 'total_final',
                'cliente_nombre' => 'Total general',
            ]));
        }

        return $filas;
    }

    /**
     * @param  list<array<string, mixed>>  $detalles
     * @return array<string, float|int>
     */
    private function totalesDesdeDetalles(array $detalles): array
    {
        $t = self::totalesVacios();
        foreach ($detalles as $d) {
            self::acumular($t, $d);
        }
        self::cerrarComision($t);
        $t['cantidad_detalle'] = count($detalles);
        $t['cantidad_vendedores'] = count(array_unique(array_map(
            static fn (array $d) => (string) ($d['vendedor_codigo'] ?? ''),
            $detalles,
        )));

        return $t;
    }

    /**
     * @return array<string, float|int>
     */
    private static function totalesVacios(): array
    {
        return [
            'gravado' => 0.0,
            'total' => 0.0,
            'comision' => 0.0,
            'cantidad_detalle' => 0,
            'cantidad_vendedores' => 0,
        ];
    }

    /**
     * @param  array<string, float|int>  $acc
     * @param  array<string, mixed>  $fila
     */
    private static function acumular(array &$acc, array $fila): void
    {
        foreach (['gravado', 'total'] as $k) {
            $acc[$k] = round((float) ($acc[$k] ?? 0) + (float) ($fila[$k] ?? 0), 2);
        }
        // l-viajante acumula gravado_ya_redondeado * % / 100 y recién redondea el total.
        $acc['comision'] = (float) ($acc['comision'] ?? 0)
            + ((float) ($fila['gravado'] ?? 0) * (float) ($fila['porcentaje'] ?? 0) / 100.0);
        $acc['cantidad_detalle'] = (int) ($acc['cantidad_detalle'] ?? 0) + 1;
    }

    /**
     * @param  array<string, float|int>  $acc
     */
    private static function cerrarComision(array &$acc): void
    {
        $acc['comision'] = round((float) ($acc['comision'] ?? 0), 2);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function filaDetalle(array $extra): array
    {
        return array_merge([
            'tipo_fila' => 'detalle',
            'seccion' => '',
            'tip' => '',
            'numero' => '',
            'fecha' => '',
            'fecha_ymd' => '',
            'cliente_id' => 0,
            'cliente_codigo' => '',
            'cliente_nombre' => '',
            'cuit' => '',
            'gravado' => 0.0,
            'total' => 0.0,
            'porcentaje' => 0.0,
            'comision' => 0.0,
            'vendedor_id' => 0,
            'vendedor_codigo' => '',
            'vendedor_nombre' => '',
            'venta_id' => 0,
            'cobranza_id' => 0,
            'clave' => '',
            'fuente' => '',
            'orden_ymd' => '',
            'nombreempresa' => '',
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function filaCorte(array $extra): array
    {
        return $this->filaDetalle(array_merge([
            'tipo_fila' => 'subtotal_seccion',
            'tip' => '',
            'numero' => '',
            'fecha' => '',
            'fuente' => '',
        ], $extra));
    }

    private function coeficienteMoneda(
        int $monedaDestino,
        int $monedaOrigen,
        float $cotizacionDoc,
        string $fechaYmd,
        bool $soloOrigen,
    ): ?float {
        if ($soloOrigen) {
            return $monedaOrigen === $monedaDestino ? 1.0 : null;
        }
        if ($monedaOrigen === $monedaDestino || ($monedaOrigen <= 1 && $monedaDestino <= 1)) {
            return 1.0;
        }

        $cot = $cotizacionDoc > 0.0001
            ? $cotizacionDoc
            : CotizacionVigenteSupport::ventaValor($fechaYmd !== '' ? $fechaYmd : date('Y-m-d'), $monedaOrigen);

        if ($monedaDestino <= 1) {
            return $cot > 0.0001 ? $cot : null;
        }
        if ($monedaOrigen <= 1) {
            $cotDest = CotizacionVigenteSupport::ventaValor($fechaYmd !== '' ? $fechaYmd : date('Y-m-d'), $monedaDestino);

            return $cotDest > 0.0001 ? (1.0 / $cotDest) : null;
        }

        $cotDest = CotizacionVigenteSupport::ventaValor($fechaYmd !== '' ? $fechaYmd : date('Y-m-d'), $monedaDestino);
        if ($cot <= 0.0001 || $cotDest <= 0.0001) {
            return null;
        }

        return $cot / $cotDest;
    }

    private function signoTipoAnita(string $tipo): float
    {
        $tipo = strtoupper(trim($tipo));
        if ($tipo === '' || $tipo === 'COA') {
            return 1.0;
        }
        // checksigno: notas de crédito restan. NDA/NDR van a descuentos y también restan.
        if (str_starts_with($tipo, 'NC') || in_array($tipo, ['NDA', 'NDR'], true)) {
            return -1.0;
        }

        return 1.0;
    }

    /**
     * l-viajante lee climae; si falta, completa con el maestro ERP.
     *
     * @param  list<array<string, mixed>>  $detalles
     * @param  list<string>  $errores
     */
    private function enriquecerClientes(array &$detalles, array &$errores): void
    {
        $codigosAnita = [];
        $codigosErp = [];
        foreach ($detalles as $fila) {
            $cod = trim((string) ($fila['cliente_codigo'] ?? ''));
            if ($cod === '') {
                continue;
            }
            $pad = ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoAnita($cod);
            $codigosAnita[$pad] = $pad;
            $erp = ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoErp($cod);
            $codigosErp[$erp] = $erp;
            $codigosErp[$cod] = $cod;
            $codigosErp[$pad] = $pad;
        }
        if ($codigosAnita === []) {
            return;
        }

        $erpPorCodigo = [];
        $clientes = Cliente::query()
            ->whereIn('codigo', array_values($codigosErp))
            ->get(['id', 'codigo', 'nombre', 'numerodocumento']);
        foreach ($clientes as $cli) {
            $cod = trim((string) $cli->codigo);
            $erpPorCodigo[$cod] = $cli;
            $erpPorCodigo[ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoAnita($cod)] = $cli;
            $erpPorCodigo[ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoErp($cod)] = $cli;
        }

        $climae = $this->anitaReader->indexarClimae(array_values($codigosAnita), $errores);

        foreach ($detalles as $i => $fila) {
            $cod = trim((string) ($fila['cliente_codigo'] ?? ''));
            if ($cod === '') {
                continue;
            }
            $pad = ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoAnita($cod);
            $erpCod = ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoErp($cod);
            $cliErp = $erpPorCodigo[$cod] ?? $erpPorCodigo[$pad] ?? $erpPorCodigo[$erpCod] ?? null;
            $cliAnita = $climae[$pad] ?? null;

            if ($cliAnita !== null) {
                $nombre = trim((string) ($cliAnita['clim_nombre'] ?? ''));
                $cuit = trim((string) ($cliAnita['clim_cuit'] ?? ''));
                if ($nombre !== '') {
                    $detalles[$i]['cliente_nombre'] = $nombre;
                }
                if ($cuit !== '') {
                    $detalles[$i]['cuit'] = $cuit;
                }
            }
            if ($cliErp !== null) {
                if ((int) ($detalles[$i]['cliente_id'] ?? 0) <= 0) {
                    $detalles[$i]['cliente_id'] = (int) $cliErp->id;
                }
                if (trim((string) ($detalles[$i]['cliente_nombre'] ?? '')) === '') {
                    $detalles[$i]['cliente_nombre'] = trim((string) ($cliErp->nombre ?? ''));
                }
                if (trim((string) ($detalles[$i]['cuit'] ?? '')) === '') {
                    $detalles[$i]['cuit'] = trim((string) ($cliErp->numerodocumento ?? ''));
                }
            }
            if (($fila['fuente'] ?? '') === 'anita') {
                $detalles[$i]['cliente_codigo'] = $pad;
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return array{neto: float, total: float}
     */
    private function bonificacionDesdeStkmov(array $lineas, float $signoComp): array
    {
        $precio = 0.0;
        $neto = 0.0;
        $total = 0.0;
        foreach ($lineas as $linea) {
            $p = (float) ($linea['stkv_precio'] ?? 0);
            $cant = (float) ($linea['stkv_cantidad'] ?? 0);
            if ($p != 0.0) {
                $precio = $p
                    * (1.0 - (float) ($linea['stkv_descuento'] ?? 0) / 100.0)
                    * (1.0 - (float) ($linea['stkv_dto_gral'] ?? 0) / 100.0);
            }
            if ($p == 0.0) {
                $tasa = $this->tasaImpuestoAnita((string) ($linea['stkv_cod_impuesto'] ?? ''));
                $neto += $signoComp * $precio * $cant;
                $total += $signoComp * $precio * $cant * (1.0 + $tasa / 100.0);
            }
        }

        return ['neto' => $neto, 'total' => $total];
    }

    /**
     * @return array{neto: float, total: float}
     */
    private function bonificacionDesdeEmisionesErp(Venta $venta, float $signoComp): array
    {
        $precio = 0.0;
        $neto = 0.0;
        $total = 0.0;
        $dtoGral = (float) ($venta->descuento ?? 0);
        $lineas = ($venta->venta_emisiones ?? collect())->sortBy('id')->values();
        foreach ($lineas as $em) {
            if (! $em instanceof Venta_Emision) {
                continue;
            }
            $p = (float) ($em->precio ?? 0);
            $cant = (float) ($em->cantidad ?? 0);
            if ($p != 0.0) {
                $precio = $p
                    * (1.0 - (float) ($em->descuento ?? 0) / 100.0)
                    * (1.0 - $dtoGral / 100.0);
            }
            if ($p == 0.0) {
                $tasa = (float) ($em->impuestos?->valor ?? 21);
                $neto += $signoComp * $precio * $cant;
                $total += $signoComp * $precio * $cant * (1.0 + $tasa / 100.0);
            }
        }

        return ['neto' => $neto, 'total' => $total];
    }

    /**
     * @param  array{neto: float, total: float}  $bonif
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>|null
     */
    private function filaBonificacionCobranza(
        array $bonif,
        float $coefPago,
        float $coefMoneda,
        float $porcCob,
        array $base,
    ): ?array {
        $neto = (float) ($bonif['neto'] ?? 0) * $coefPago;
        $totalBonif = (float) ($bonif['total'] ?? 0) * $coefPago;
        if (abs($totalBonif) < 0.0001) {
            return null;
        }

        $esNcb = $totalBonif > 0.0;
        $coefSigno = $esNcb ? -1.0 : 1.0;
        $gravado = round($neto * $coefMoneda * $coefSigno, 2);
        $total = round($totalBonif * $coefMoneda * $coefSigno, 2);
        $fechaYmd = (string) ($base['fecha_ymd'] ?? '');

        return $this->filaDetalle(array_merge($base, [
            'seccion' => LibroViajantesListadoFiltros::SECCION_COBRANZAS,
            'tip' => $esNcb ? 'NCB' : 'NDB',
            'fecha' => $fechaYmd !== '' ? date('d/m/Y', strtotime($fechaYmd)) : '',
            'gravado' => $gravado,
            'total' => $total,
            'porcentaje' => $porcCob,
            'comision' => round($gravado * $porcCob / 100.0, 2),
        ]));
    }

    private function tasaImpuestoAnita(string $codigo): float
    {
        $codigo = trim($codigo);
        if ($codigo === '1') {
            return 0.0;
        }
        if ($codigo === '2') {
            return 10.5;
        }

        return 21.0;
    }

    private function formatearNumeroDesdeCodigo(string $codigo, int $fallback): string
    {
        $codigo = trim($codigo);
        if ($codigo !== '') {
            if (preg_match('/^[A-Z]{2,5}\s+(.+)$/', strtoupper($codigo), $m)) {
                return trim($m[1]);
            }

            return $codigo;
        }

        return (string) $fallback;
    }

    private function formatearNumeroAnita(string $letra, int $sucursal, int $numero): string
    {
        $letra = trim(ClienteCuentacorrienteAnitaImportClaveSupport::letra($letra));
        if ($letra === '') {
            return sprintf('%05d-%08d', $sucursal, $numero);
        }

        return sprintf('%s-%05d-%08d', $letra, $sucursal, $numero);
    }

    private function fechaYmd(mixed $fecha): string
    {
        if ($fecha instanceof \DateTimeInterface) {
            return $fecha->format('Y-m-d');
        }
        $raw = trim((string) $fecha);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
            return substr($raw, 0, 10);
        }
        $ts = strtotime($raw);

        return $ts ? date('Y-m-d', $ts) : '';
    }
}
