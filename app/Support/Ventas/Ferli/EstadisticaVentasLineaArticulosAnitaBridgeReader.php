<?php

declare(strict_types=1);

namespace App\Support\Ventas\Ferli;

use App\ApiAnita;
use App\Support\Stock\ArticuloSumaKilosSupport;
use App\Support\Ventas\AnitaImport\ClienteCuentacorrienteAnitaImportClaveSupport;
use App\Support\Ventas\GastronomiaVentaComprobanteSignoSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Histórico Ferli anterior al corte ERP: cabeceras de venta + renglones (pares).
 *
 * Bridge central: fábrica y marketplaces (compaux).
 * Bridge local: locales físicos (Lugano / Caballito), cuyas líneas no están en el central.
 */
final class EstadisticaVentasLineaArticulosAnitaBridgeReader
{
    private const CURL_TIMEOUT = 300;

    /** Descripción al final: el bridge parte el CSV por | y un texto con | corre el resto. */
    private const VENTA_CAMPOS = 'ven_tipo,ven_letra,ven_sucursal,ven_nro,ven_fecha,ven_gravado,ven_exento,ven_nombre_cliente,ven_direccion_cli';

    private const COMPAUX_CAMPOS = 'compa_tipo,compa_letra,compa_sucursal,compa_nro_fact,compa_orden,compa_articulo,'
        .'compa_cantidad,compa_precio,compa_dto,compa_tipo_iva,compa_incl_imp,compa_fecha,compa_desc';

    /** @var array<string, float>|null */
    private ?array $tasasImpuesto = null;

    /** @var array<string, int>|null */
    private ?array $signosTipo = null;

    /** @var array<string, object>|null */
    private ?array $articulosPorSku = null;

    public function __construct(
        private readonly ApiAnita $api = new ApiAnita,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{fabrica:list<object>,locales:list<object>,tiendas:list<object>}
     */
    public function filasAgregadasPorOrigen(array $filtros, string $desde, string $hasta): array
    {
        $vacío = [
            VentaOrigenPuntoventaSupport::ORIGEN_FABRICA => [],
            VentaOrigenPuntoventaSupport::ORIGEN_LOCALES => [],
            VentaOrigenPuntoventaSupport::ORIGEN_TIENDAS => [],
        ];
        if ($desde === '' || $hasta === '' || $desde > $hasta) {
            return $vacío;
        }

        $cabeceras = $this->listarCabeceras($desde, $hasta);
        if ($cabeceras === []) {
            return $vacío;
        }

        $lineasCentral = $this->indexarLineas(
            $this->listar('compaux', self::COMPAUX_CAMPOS, $this->whereFecha('compa_fecha', $desde, $hasta), false)
        );

        $faltanLocal = false;
        foreach ($cabeceras as $cab) {
            $clave = $this->claveCabecera($cab);
            if (! isset($lineasCentral[$clave]) && $this->origenDeCabecera($cab) === VentaOrigenPuntoventaSupport::ORIGEN_LOCALES) {
                $faltanLocal = true;
                break;
            }
        }

        $lineasLocal = [];
        if ($faltanLocal) {
            $lineasLocal = $this->indexarLineas(
                $this->listar('compaux', self::COMPAUX_CAMPOS, $this->whereFecha('compa_fecha', $desde, $hasta), true)
            );
        }

        $acumulado = [
            VentaOrigenPuntoventaSupport::ORIGEN_FABRICA => [],
            VentaOrigenPuntoventaSupport::ORIGEN_LOCALES => [],
            VentaOrigenPuntoventaSupport::ORIGEN_TIENDAS => [],
        ];

        foreach ($cabeceras as $cab) {
            $origen = $this->origenDeCabecera($cab);
            $clave = $this->claveCabecera($cab);
            $lineas = $lineasCentral[$clave] ?? $lineasLocal[$clave] ?? [];
            if ($lineas === []) {
                continue;
            }
            $signo = $this->signoTipo((string) ($cab['ven_tipo'] ?? ''));
            foreach ($lineas as $linea) {
                $skuRaw = trim((string) ($linea['compa_articulo'] ?? ''));
                if ($skuRaw === '' || strcasecmp($skuRaw, 'texto') === 0) {
                    continue;
                }
                $sku = ArticuloSumaKilosSupport::skuNormalizado($skuRaw);
                $articulo = $this->articuloPorSku($sku);
                if (! $this->pasaFiltrosArticulo($filtros, $articulo)) {
                    continue;
                }

                $cantidadRaw = (float) ($linea['compa_cantidad'] ?? 0);
                // En el POS local el canje graba el par que vuelve en negativo en la FAC
                // y además emite NCD. Si se restan las dos, el crédito queda doble.
                if ($signo !== GastronomiaVentaComprobanteSignoSupport::SIGNO_RESTA && $cantidadRaw < 0) {
                    continue;
                }
                $cantidad = $this->cantidadFirmada($cantidadRaw, $signo);
                $neto = $this->netoGravadoLinea($linea, $cantidad, $origen);
                if (abs($cantidad) < 0.0001 && abs($neto) < 0.0001) {
                    continue;
                }

                $articuloId = (int) ($articulo->id ?? 0);
                $lineaId = (int) ($articulo->linea_id ?? 0);
                $claveArt = $lineaId.'|'.$articuloId.'|'.$sku;
                if (! isset($acumulado[$origen][$claveArt])) {
                    $acumulado[$origen][$claveArt] = (object) [
                        'linea_id' => $lineaId,
                        'codigolinea' => trim((string) ($articulo->codigolinea ?? '')),
                        'nombrelinea' => trim((string) ($articulo->nombrelinea ?? '(sin línea)')),
                        'articulo_id' => $articuloId,
                        'sku' => $articuloId > 0 ? trim((string) $articulo->sku) : $sku,
                        'descripcion' => $articuloId > 0
                            ? trim((string) $articulo->descripcion)
                            : trim((string) ($linea['compa_desc'] ?? $sku)),
                        'cantidad' => 0.0,
                        'neto_gravado' => 0.0,
                    ];
                }
                $acumulado[$origen][$claveArt]->cantidad += $cantidad;
                $acumulado[$origen][$claveArt]->neto_gravado += $neto;
            }
        }

        $out = $vacío;
        foreach ($acumulado as $origen => $filas) {
            $lista = [];
            foreach ($filas as $row) {
                $row->cantidad = round((float) $row->cantidad, 4);
                $row->neto_gravado = round((float) $row->neto_gravado, 2);
                if (abs($row->cantidad) > 0.0001 || abs($row->neto_gravado) > 0.0001) {
                    $lista[] = $row;
                }
            }
            usort($lista, static function (object $a, object $b): int {
                $codA = $a->codigolinea !== '' ? $a->codigolinea : 'zzzz';
                $codB = $b->codigolinea !== '' ? $b->codigolinea : 'zzzz';
                $cmp = $codA <=> $codB;
                if ($cmp !== 0) {
                    return $cmp;
                }

                return $a->sku <=> $b->sku;
            });
            $out[$origen] = $lista;
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listarCabeceras(string $desde, string $hasta): array
    {
        $filas = $this->listar('venta', self::VENTA_CAMPOS, $this->whereFecha('ven_fecha', $desde, $hasta), false);
        $out = [];
        foreach ($filas as $fila) {
            $tipo = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($fila['ven_tipo'] ?? ''));
            if ($tipo === '' || ! preg_match('/^(FA|NC|ND)/', $tipo)) {
                continue;
            }
            if (! $this->esTipoIvaVentas($tipo)) {
                continue;
            }
            $direccion = strtoupper(trim((string) ($fila['ven_direccion_cli'] ?? '')));
            if (str_starts_with($direccion, 'ANULADA') || str_starts_with($direccion, 'MOVIMIENTO ANULADO')) {
                continue;
            }
            $fila['ven_tipo'] = $tipo;
            $out[] = $fila;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return array<string, list<array<string, mixed>>>
     */
    private function indexarLineas(array $filas): array
    {
        $idx = [];
        foreach ($filas as $fila) {
            $clave = ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento(
                (string) ($fila['compa_tipo'] ?? ''),
                (string) ($fila['compa_letra'] ?? ''),
                (int) ($fila['compa_sucursal'] ?? 0),
                (int) ($fila['compa_nro_fact'] ?? 0),
            );
            $idx[$clave][] = $fila;
        }

        return $idx;
    }

    /**
     * @param  array<string, mixed>  $cab
     */
    private function claveCabecera(array $cab): string
    {
        return ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento(
            (string) ($cab['ven_tipo'] ?? ''),
            (string) ($cab['ven_letra'] ?? ''),
            (int) ($cab['ven_sucursal'] ?? 0),
            (int) ($cab['ven_nro'] ?? 0),
        );
    }

    /**
     * @param  array<string, mixed>  $cab
     */
    private function origenDeCabecera(array $cab): string
    {
        return VentaOrigenPuntoventaSupport::origenDeSucursalAnita((int) ($cab['ven_sucursal'] ?? 0));
    }

    private function cantidadFirmada(float $cantidad, int $signoComprobante): float
    {
        if ($signoComprobante === GastronomiaVentaComprobanteSignoSupport::SIGNO_RESTA) {
            return -abs($cantidad);
        }

        return $cantidad;
    }

    /**
     * @param  array<string, mixed>  $linea
     */
    private function netoGravadoLinea(array $linea, float $cantidadFirmada, string $origen): float
    {
        $tasa = $this->tasaImpuesto((int) ($linea['compa_tipo_iva'] ?? 0));
        if ($tasa <= 0) {
            return 0.0;
        }

        $precio = (float) ($linea['compa_precio'] ?? 0);
        $dto = (float) ($linea['compa_dto'] ?? 0);
        if ($dto > 0 && $dto < 100) {
            $precio *= (1 - $dto / 100);
        }

        $incluye = strtoupper(trim((string) ($linea['compa_incl_imp'] ?? '')));
        $precioConIva = $origen === VentaOrigenPuntoventaSupport::ORIGEN_LOCALES
            && in_array($incluye, ['S', '1', 'SI', 'Y', 'YES'], true);
        if ($precioConIva) {
            $precio /= (1 + $tasa / 100);
        }

        return $cantidadFirmada * $precio;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function pasaFiltrosArticulo(array $filtros, ?object $articulo): bool
    {
        $mventaId = (int) ($filtros['mventa_id'] ?? 0);
        if ($mventaId > 0 && (int) ($articulo->mventa_id ?? 0) !== $mventaId) {
            return false;
        }

        $lineaDesde = (int) ($filtros['linea_desde_id'] ?? 0);
        $lineaHasta = (int) ($filtros['linea_hasta_id'] ?? 0);
        if ($lineaDesde <= 0 && $lineaHasta <= 0) {
            return true;
        }
        if ($articulo === null) {
            return false;
        }

        $cod = trim((string) ($articulo->codigolinea ?? ''));
        $codDesde = $this->codigoLinea($lineaDesde);
        $codHasta = $this->codigoLinea($lineaHasta);
        if ($codDesde !== '' && $codHasta !== '' && $codDesde > $codHasta) {
            [$codDesde, $codHasta] = [$codHasta, $codDesde];
        }
        if ($codDesde !== '' && ($cod === '' || $cod < $codDesde)) {
            return false;
        }
        if ($codHasta !== '' && ($cod === '' || $cod > $codHasta)) {
            return false;
        }
        if ($codDesde === '' && $codHasta === '' && ($lineaDesde > 0 || $lineaHasta > 0)) {
            $id = (int) ($articulo->linea_id ?? 0);
            if ($lineaDesde > 0 && $lineaHasta > 0) {
                return $id >= min($lineaDesde, $lineaHasta) && $id <= max($lineaDesde, $lineaHasta);
            }
            if ($lineaDesde > 0) {
                return $id === $lineaDesde;
            }

            return $id === $lineaHasta;
        }

        return true;
    }

    /** @var array<int, string> */
    private array $codigosLinea = [];

    private function codigoLinea(int $lineaId): string
    {
        if ($lineaId <= 0) {
            return '';
        }
        if (! array_key_exists($lineaId, $this->codigosLinea)) {
            $this->codigosLinea[$lineaId] = trim((string) (DB::table('linea')->where('id', $lineaId)->value('codigo') ?? ''));
        }

        return $this->codigosLinea[$lineaId];
    }

    private function articuloPorSku(string $sku): ?object
    {
        $this->cargarArticulos();
        $sku = ArticuloSumaKilosSupport::skuNormalizado($sku);

        return $this->articulosPorSku[$sku] ?? null;
    }

    private function cargarArticulos(): void
    {
        if ($this->articulosPorSku !== null) {
            return;
        }

        $this->articulosPorSku = [];
        $filas = DB::table('articulo as a')
            ->leftJoin('linea as l', 'l.id', '=', 'a.linea_id')
            ->select([
                'a.id',
                'a.sku',
                'a.descripcion',
                'a.linea_id',
                'a.mventa_id',
                'a.estado',
                DB::raw("COALESCE(l.codigo, '') as codigolinea"),
                DB::raw("COALESCE(l.nombre, '(sin línea)') as nombrelinea"),
            ])
            ->orderBy('a.id')
            ->get();

        foreach ($filas as $fila) {
            $sku = ArticuloSumaKilosSupport::skuNormalizado((string) $fila->sku);
            if ($sku === '') {
                continue;
            }
            $existente = $this->articulosPorSku[$sku] ?? null;
            if ($existente === null) {
                $this->articulosPorSku[$sku] = $fila;
                continue;
            }
            $nuevoActivo = strtoupper(trim((string) ($fila->estado ?? ''))) === 'ACTIVO';
            $viejoActivo = strtoupper(trim((string) ($existente->estado ?? ''))) === 'ACTIVO';
            if ($nuevoActivo && ! $viejoActivo) {
                $this->articulosPorSku[$sku] = $fila;
            }
        }
    }

    private function tasaImpuesto(int $impuestoId): float
    {
        if ($this->tasasImpuesto === null) {
            $this->tasasImpuesto = [];
            foreach (DB::table('impuesto')->select(['id', 'valor'])->get() as $fila) {
                $this->tasasImpuesto[(string) ((int) $fila->id)] = (float) $fila->valor;
            }
        }

        return (float) ($this->tasasImpuesto[(string) $impuestoId] ?? 0);
    }

    private function signoTipo(string $tipo): int
    {
        $this->cargarSignosTipo();
        $tipo = strtoupper(trim($tipo));

        return (int) ($this->signosTipo[$tipo] ?? (
            str_starts_with($tipo, 'NC')
                ? GastronomiaVentaComprobanteSignoSupport::SIGNO_RESTA
                : GastronomiaVentaComprobanteSignoSupport::SIGNO_SUMA
        ));
    }

    private function esTipoIvaVentas(string $tipo): bool
    {
        $this->cargarSignosTipo();

        return isset($this->signosTipo[$tipo]);
    }

    private function cargarSignosTipo(): void
    {
        if ($this->signosTipo !== null) {
            return;
        }

        $this->signosTipo = [];
        $q = DB::table('tipotransaccion')->select(['abreviatura', 'signo']);
        if (Schema::hasColumn('tipotransaccion', 'iva_ventas')) {
            $q->where('iva_ventas', true);
        }
        foreach ($q->get() as $fila) {
            $abr = strtoupper(trim((string) ($fila->abreviatura ?? '')));
            if ($abr === '' || $abr === 'PRE') {
                continue;
            }
            $signo = GastronomiaVentaComprobanteSignoSupport::esNotaCreditoSigno($fila->signo)
                ? GastronomiaVentaComprobanteSignoSupport::SIGNO_RESTA
                : GastronomiaVentaComprobanteSignoSupport::SIGNO_SUMA;
            $this->signosTipo[$abr] = $signo;
        }
    }

    private function whereFecha(string $campo, string $desde, string $hasta): string
    {
        $d = ClienteCuentacorrienteAnitaImportClaveSupport::fechaAnitaDesdeIso($desde);
        $h = ClienteCuentacorrienteAnitaImportClaveSupport::fechaAnitaDesdeIso($hasta);

        return ' WHERE '.$campo.' BETWEEN '.$d.' AND '.$h.' ';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listar(string $tabla, string $campos, string $whereArmado, bool $local): array
    {
        $payload = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => $tabla,
            'campos' => $campos,
            'whereArmado' => $whereArmado,
            'curl_timeout' => self::CURL_TIMEOUT,
        ];
        if ($local) {
            $payload['servidor'] = (string) config('facturacion_local.anita_servidor_default', 'LOCAL_IP');
            $payload['ifx_server'] = (string) config('facturacion_local.anita_ifx_server_default', 'IFX_SERVER_LOCAL');
        }

        try {
            $raw = $this->api->apiCall($payload);
        } catch (\Throwable $e) {
            Log::warning('estadistica_ventas_linea.anita', [
                'tabla' => $tabla,
                'local' => $local,
                'error' => $e->getMessage(),
            ]);
            throw new RuntimeException('No se pudo leer Anita ('.$tabla.'): '.$e->getMessage());
        }

        $msg = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($msg !== null) {
            throw new RuntimeException('Anita '.$tabla.($local ? ' local' : '').': '.$msg);
        }

        $out = [];
        foreach (ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '') as $fila) {
            if (is_array($fila)) {
                $out[] = $fila;
            } elseif (is_object($fila)) {
                $out[] = (array) $fila;
            }
        }

        return $out;
    }
}
