<?php

namespace App\Services\Ventas\FacturacionLocal;

use App\Models\Ventas\CambioDevolucionMarketplace;
use App\Models\Ventas\CambioDevolucionMarketplaceLinea;
use App\Models\Ventas\LocalVenta;
use App\Support\Ventas\FacturacionLocal\CambioDevolucionMarketplaceCatalogoSupport;
use App\Support\Ventas\FacturacionLocal\CambioDevolucionMarketplaceCombinacionSupport;
use App\Support\Ventas\FacturacionLocal\CambioDevolucionMarketplacePrecioSupport;
use App\Support\Ventas\FacturacionLocal\CambioDevolucionMarketplacePuenteSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalPrecioArticuloSupport;
use Illuminate\Support\Facades\Log;

/**
 * Emite FAC de reemplazo del legajo con medio puente NCD (solo FL Ferli).
 */
final class CambioDevolucionMarketplaceEmisionService
{
    public function __construct(
        private readonly FacturacionLocalEmisionService $emisionService,
    ) {
    }

    /**
     * @param  list<int|string>|null  $lineaIds  Obligatorio al emitir: líneas de reemplazo a incluir.
     * @return array{ok:bool,error?:string,venta_id?:int,factura?:string,pdf_urls?:list<string>,mensaje?:string}
     */
    public function emitirFacReemplazo(
        CambioDevolucionMarketplace $cambio,
        ?string $modoPrecio = null,
        ?array $lineaIds = null,
    ): array {
        $modo = CambioDevolucionMarketplacePrecioSupport::normalizar($modoPrecio);
        $cambio->loadMissing(['lineas.articulo', 'localVenta', 'ventaOriginal.venta_emisiones']);
        /** @var LocalVenta|null $local */
        $local = $cambio->localVenta;
        if (! $local) {
            return ['ok' => false, 'error' => 'Local de venta inexistente.'];
        }

        $preparado = $this->prepararLineas($cambio, $modo, $lineaIds, true);
        if (! $preparado['ok']) {
            return ['ok' => false, 'error' => $preparado['error']];
        }
        $lineas = $preparado['lineas'];
        $total = $preparado['total'];
        $ajustes = $preparado['ajustes'];
        $avisos = $preparado['avisos'];
        $lineasReemplazo = $preparado['lineas_reemplazo'];

        try {
            $medios = CambioDevolucionMarketplacePuenteSupport::medioPagoUnico($total);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        return $this->emitirConLineas($cambio, $local, $modo, $lineas, $medios, $ajustes, $avisos, $lineasReemplazo);
    }

    /**
     * Detalle del comprobante que saldría con cada modo de precio, sin emitir.
     *
     * @param  list<int|string>|null  $lineaIds  Si viene, solo esas líneas pendientes.
     * @return array<string, array{ok:bool,total?:float,cantidad_pares?:float,lineas?:list<array<string,mixed>>,avisos?:list<string>,error?:string}>
     */
    public function previsualizarPorModo(CambioDevolucionMarketplace $cambio, ?array $lineaIds = null): array
    {
        $cambio->loadMissing(['lineas.articulo', 'ventaOriginal.venta_emisiones']);
        $out = [];
        foreach (array_keys(CambioDevolucionMarketplacePrecioSupport::MODOS) as $modo) {
            $preparado = $this->prepararLineas($cambio, $modo, $lineaIds, false);
            if (! $preparado['ok']) {
                $out[$modo] = ['ok' => false, 'error' => (string) $preparado['error']];

                continue;
            }
            $lineas = [];
            $cantidadPares = 0.0;
            foreach ($preparado['lineas'] as $linea) {
                $cant = round((float) ($linea['cantidad'] ?? 0), 4);
                $precio = round((float) ($linea['precio'] ?? 0), 4);
                $cantidadPares += $cant;
                $lineas[] = [
                    'linea_id' => (int) ($linea['linea_id'] ?? 0),
                    'articulo_id' => (int) ($linea['articulo_id'] ?? 0),
                    'sku' => (string) ($linea['sku'] ?? ''),
                    'descripcion' => (string) ($linea['descripcion'] ?? ''),
                    'cantidad' => $cant,
                    'precio' => $precio,
                    'subtotal' => round($cant * $precio, 2),
                ];
            }
            $out[$modo] = [
                'ok' => true,
                'total' => round((float) $preparado['total'], 2),
                'cantidad_pares' => round($cantidadPares, 4),
                'lineas' => $lineas,
                'avisos' => array_values($preparado['avisos'] ?? []),
            ];
        }

        return $out;
    }

    /**
     * Líneas de reemplazo todavía sin factura (lo que el operador ve en grilla como pendiente).
     * Sirve para el preview aunque el modo de precio todavía no cierre.
     *
     * @return list<array{linea_id:int,articulo_id:int,sku:string,descripcion:string,cantidad:float,precio_unitario:float,subtotal:float}>
     */
    public function pendientesReemplazoParaPreview(CambioDevolucionMarketplace $cambio): array
    {
        $cambio->loadMissing(['lineas.articulo']);
        $out = [];
        foreach ($cambio->lineas as $linea) {
            if ((string) $linea->tipo !== CambioDevolucionMarketplaceCatalogoSupport::TIPO_REEMPLAZO) {
                continue;
            }
            if ((int) ($linea->venta_fac_id ?? 0) > 0) {
                continue;
            }
            $cant = round((float) $linea->cantidad, 4);
            $precio = round((float) $linea->precio_unitario, 4);
            $sku = trim((string) ($linea->articulo?->sku ?? ''));
            $desc = trim((string) ($linea->descripcion ?: $linea->articulo?->descripcion ?: ''));
            $out[] = [
                'linea_id' => (int) $linea->id,
                'articulo_id' => (int) $linea->articulo_id,
                'sku' => $sku,
                'descripcion' => $desc,
                'cantidad' => $cant,
                'precio_unitario' => $precio,
                'subtotal' => round($cant * $precio, 2),
            ];
        }

        return $out;
    }

    /**
     * Valida y resuelve el precio de las líneas pendientes. No graba.
     *
     * @param  list<int|string>|null  $lineaIds
     * @return array{ok:bool,error?:string,lineas:list<array<string,mixed>>,total:float,ajustes:list<array<string,mixed>>,avisos:list<string>,lineas_reemplazo:\Illuminate\Support\Collection}
     */
    private function prepararLineas(
        CambioDevolucionMarketplace $cambio,
        string $modo,
        ?array $lineaIds = null,
        bool $exigirSeleccion = false,
    ): array {
        $vacio = ['lineas' => [], 'total' => 0.0, 'ajustes' => [], 'avisos' => [], 'lineas_reemplazo' => collect()];
        $falla = static fn (string $error): array => ['ok' => false, 'error' => $error] + $vacio;

        $todasReemplazo = $cambio->lineas
            ->where('tipo', CambioDevolucionMarketplaceCatalogoSupport::TIPO_REEMPLAZO)
            ->values();
        if ($todasReemplazo->isEmpty()) {
            return $falla('No hay líneas de reemplazo para facturar.');
        }

        $yaFacturadas = $todasReemplazo
            ->filter(static fn ($linea): bool => (int) ($linea->venta_fac_id ?? 0) > 0)
            ->values();
        $pendientes = $todasReemplazo
            ->filter(static fn ($linea): bool => (int) ($linea->venta_fac_id ?? 0) <= 0)
            ->values();
        if ($pendientes->isEmpty()) {
            return $falla('No hay un reemplazo nuevo para facturar. Agregalo en la grilla y guardalo.');
        }

        $idsElegidos = self::normalizarIds($lineaIds);
        if ($exigirSeleccion && $idsElegidos === []) {
            return $falla('Indicá qué línea(s) de reemplazo facturar. No se emite sola con todo lo pendiente.');
        }
        if ($idsElegidos !== []) {
            $pendientesPorId = $pendientes->keyBy(static fn ($l) => (int) $l->id);
            $lineasReemplazo = collect();
            foreach ($idsElegidos as $id) {
                $linea = $pendientesPorId->get($id);
                if (! $linea instanceof CambioDevolucionMarketplaceLinea) {
                    return $falla('La línea '.$id.' no es un reemplazo pendiente de facturar.');
                }
                $lineasReemplazo->push($linea);
            }
        } else {
            // Preview sin filtro: todas las pendientes (el operador elige al emitir).
            $lineasReemplazo = $pendientes;
        }

        $nroVariante = 0;
        foreach ($lineasReemplazo as $lineaVariante) {
            $nroVariante++;
            $variantePrevia = CambioDevolucionMarketplaceCombinacionSupport::aplicarAModelo($lineaVariante, false);
            if (! $variantePrevia['ok']) {
                return $falla('Línea '.$nroVariante.': '.(string) ($variantePrevia['error'] ?? 'Seleccione una combinación activa.'));
            }
        }

        $dup = $this->duplicadoPendienteMismoArticulo($lineasReemplazo);
        if ($dup !== null) {
            return $falla($dup);
        }
        $exceso = CambioDevolucionMarketplaceCatalogoSupport::errorExcesoReemplazo(
            $this->lineasParaControlExceso($cambio, $lineasReemplazo, $idsElegidos !== [])
        );
        if ($exceso !== null) {
            return $falla($exceso);
        }

        $emisiones = $cambio->ventaOriginal?->venta_emisiones?->keyBy('id') ?? collect();
        $devolverPendientes = $cambio->lineas
            ->where('tipo', CambioDevolucionMarketplaceCatalogoSupport::TIPO_DEVOLVER)
            ->values();
        $devolverUsados = [];
        foreach ($yaFacturadas as $ya) {
            $this->parDeDevolucion($devolverPendientes, $ya, $devolverUsados);
        }
        $ajustes = [];

        $lineas = [];
        $total = 0.0;
        $avisos = [];
        $nro = 0;
        foreach ($lineasReemplazo as $linea) {
            $nro++;
            $variante = CambioDevolucionMarketplaceCombinacionSupport::aplicarAModelo($linea, $exigirSeleccion);
            if (! $variante['ok']) {
                return $falla('Línea '.$nro.': '.(string) ($variante['error'] ?? 'Elegí la combinación del artículo.'));
            }
            $cant = (float) $linea->cantidad;
            $anterior = (float) $linea->precio_unitario;
            $par = $this->parDeDevolucion($devolverPendientes, $linea, $devolverUsados);
            $resuelto = $this->precioDeReemplazo($modo, $cambio, $linea, $par, $emisiones);
            if ($resuelto['error'] !== null) {
                return $falla($resuelto['error']);
            }
            $precio = (float) $resuelto['precio'];
            if (abs($precio - $anterior) > 0.02) {
                $ajustes[] = [
                    'reemplazo' => $linea,
                    'precio' => $precio,
                    'anterior' => $anterior,
                ];
            }
            if ($resuelto['aviso'] !== '') {
                $avisos[] = $resuelto['aviso'];
            }
            $total += $cant * $precio;
            $descripcion = trim((string) ($linea->descripcion ?: $linea->articulo?->descripcion ?: ''));
            $lineas[] = [
                'linea_id' => (int) $linea->id,
                'articulo_id' => (int) $linea->articulo_id,
                'sku' => trim((string) ($linea->articulo?->sku ?? '')),
                'cantidad' => $cant,
                'precio' => $precio,
                'descuento' => 0,
                'descripcion' => $descripcion,
                'combinacion_id' => (int) ($variante['combinacion_id'] ?? 0),
                'talle_id' => (int) ($variante['talle_id'] ?? $linea->talle_id ?? 0),
                'color_id' => (int) ($variante['color_id'] ?? $linea->color_id ?? 0),
            ];
        }

        return [
            'ok' => true,
            'lineas' => $lineas,
            'total' => $total,
            'ajustes' => $ajustes,
            'avisos' => $avisos,
            'lineas_reemplazo' => $lineasReemplazo,
        ];
    }

    /**
     * @param  list<array<string,mixed>>  $lineas
     * @param  list<array<string,mixed>>  $medios
     * @param  list<array<string,mixed>>  $ajustes
     * @param  list<string>  $avisos
     * @param  \Illuminate\Support\Collection<int, CambioDevolucionMarketplaceLinea>  $lineasReemplazo
     * @return array{ok:bool,error?:string,venta_id?:int,factura?:string,pdf_urls?:list<string>,mensaje?:string}
     */
    private function emitirConLineas(
        CambioDevolucionMarketplace $cambio,
        LocalVenta $local,
        string $modo,
        array $lineas,
        array $medios,
        array $ajustes,
        array $avisos,
        $lineasReemplazo,
    ): array {
        $ventaOriginal = $cambio->ventaOriginal;
        $nombre = trim((string) ($cambio->receptor_nombre ?: $ventaOriginal?->nombre ?: ''));
        $doc = preg_replace('/\D/', '', (string) ($cambio->receptor_documento ?: $ventaOriginal?->nroinscripcion ?: '')) ?? '';
        $domicilio = (string) ($ventaOriginal?->domicilio ?? '');
        $provinciaId = (int) ($ventaOriginal?->provincia_id ?? 0) ?: null;
        $localidadId = (int) ($ventaOriginal?->localidad_id ?? 0) ?: null;
        $input = [
            'lineas' => $lineas,
            'medios_pago' => $medios,
            'cliente_id' => $cambio->cliente_id,
            'receptor' => [
                'nombre' => $nombre,
                'nro_documento' => $doc,
                'domicilio' => $domicilio,
                'provincia_id' => $provinciaId,
                'localidad_id' => $localidadId,
            ],
            'alinear_medio_al_total' => true,
        ];
        // El cliente del legajo suele ser CF de Anita (doc 0). Si el legajo/venta trae
        // nombre+DNI, emitir como receptor eventual identificado (igual que el POS).
        if ($nombre !== '' && $doc !== '' && (int) $doc > 0 && strlen($doc) !== 11) {
            $input['receptor_manual'] = [
                'modo' => 'b',
                'nombre' => $nombre,
                'documento' => $doc,
                'domicilio' => $domicilio,
            ];
        } elseif (
            $nombre !== ''
            && strlen($doc) === 11
            && $domicilio !== ''
            && (int) ($localidadId ?? 0) > 0
            && (int) ($provinciaId ?? 0) > 0
        ) {
            $input['receptor_manual'] = [
                'modo' => 'a',
                'nombre' => $nombre,
                'cuit' => $doc,
                'domicilio' => $domicilio,
                'localidad_id' => $localidadId,
                'provincia_id' => $provinciaId,
            ];
        }

        $resultado = $this->emisionService->emitir($local, $input);
        if (empty($resultado['ok'])) {
            Log::warning('cambio_devolucion_marketplace.fac_reemplazo.fallo', [
                'cambio_id' => $cambio->id,
                'error' => $resultado['error'] ?? null,
            ]);

            return [
                'ok' => false,
                'error' => (string) ($resultado['error'] ?? 'No se pudo emitir la factura de reemplazo.'),
            ];
        }

        $ventaId = (int) ($resultado['venta_id'] ?? 0);
        $factura = '';
        if ($ventaId > 0) {
            $venta = \App\Models\Ventas\Venta::query()->find($ventaId);
            $factura = trim((string) ($venta->codigo ?? ''));
        }

        $aviso = $this->persistirPreciosFacturados($ajustes);
        if ($ventaId > 0) {
            foreach ($lineasReemplazo as $lineaFacturada) {
                $lineaFacturada->venta_fac_id = $ventaId;
                $lineaFacturada->save();
            }
        }
        $detalle = trim(implode(' ', array_filter([
            CambioDevolucionMarketplacePrecioSupport::etiqueta($modo).'.',
            $aviso,
            $avisos !== [] ? implode(' ', $avisos) : '',
        ])));

        return [
            'ok' => true,
            'venta_id' => $ventaId,
            'factura' => $factura,
            'pdf_urls' => $ventaId > 0 ? [url('ventas/listaunafactura/'.$ventaId)] : [],
            'mensaje' => trim('Factura de reemplazo emitida con medio puente NCD. '.$detalle),
            'modo_precio' => $modo,
        ];
    }

    /**
     * Misma variante (artículo+talle+color+combinación) en dos líneas pendientes:
     * típico al NC por error de precio y agregar otra línea en vez de corregir la existente.
     *
     * @param  \Illuminate\Support\Collection<int, CambioDevolucionMarketplaceLinea>  $pendientes
     */
    private function duplicadoPendienteMismoArticulo($pendientes): ?string
    {
        $vistos = [];
        foreach ($pendientes as $linea) {
            $clave = implode(':', [
                (int) $linea->articulo_id,
                (int) ($linea->talle_id ?? 0),
                (int) ($linea->color_id ?? 0),
                (int) ($linea->combinacion_id ?? 0),
            ]);
            if (isset($vistos[$clave])) {
                $nombre = trim((string) ($linea->descripcion ?: $linea->articulo?->descripcion ?: 'el artículo'));

                return 'Hay más de una línea de reemplazo pendiente de '.$nombre
                    .' (mismo talle/combinación). Si la factura anterior tenía mal el precio, '
                    .'dejá una sola línea con el precio correcto, guardá y facturá de nuevo. '
                    .'No agregues otra línea del mismo par.';
            }
            $vistos[$clave] = true;
        }

        return null;
    }

    /**
     * El par que se lleva toma el precio de una línea «A devolver» del mismo artículo todavía libre.
     * Otro modelo no tiene par: su precio no tiene que ver con el del par devuelto.
     *
     * @param  \Illuminate\Support\Collection<int, CambioDevolucionMarketplaceLinea>  $devolver
     * @param  list<int>  $usados
     */
    private function parDeDevolucion($devolver, CambioDevolucionMarketplaceLinea $reemplazo, array &$usados): ?CambioDevolucionMarketplaceLinea
    {
        $par = $this->devolverMismoArticulo($devolver, (int) $reemplazo->articulo_id, $usados);
        if ($par instanceof CambioDevolucionMarketplaceLinea) {
            $usados[] = (int) $par->id;

            return $par;
        }

        return null;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Ventas\Venta_Emision>  $emisiones
     * @return array{precio:float,error:?string,aviso:string}
     */
    private function precioDeReemplazo(
        string $modo,
        CambioDevolucionMarketplace $cambio,
        CambioDevolucionMarketplaceLinea $linea,
        ?CambioDevolucionMarketplaceLinea $par,
        $emisiones,
    ): array {
        $nombre = trim((string) ($linea->descripcion ?: $linea->articulo?->descripcion ?: 'el artículo'));
        if ($modo === CambioDevolucionMarketplacePrecioSupport::MODO_GRILLA) {
            $propio = round((float) $linea->precio_unitario, 4);

            return [
                'precio' => $propio > 0 ? $propio : 0,
                'error' => $propio > 0 ? null : 'Cargá el precio de '.$nombre.' en la grilla y guardalo antes de facturar.',
                'aviso' => '',
            ];
        }

        $precioActual = null;
        if ($modo === CambioDevolucionMarketplacePrecioSupport::MODO_LLENO_ACTUAL) {
            $precioActual = $this->precioActualDeLinea($cambio, $linea);
            if ($precioActual === null) {
                return [
                    'precio' => 0,
                    'error' => 'No hay precio de lista vigente para '.$nombre.'.',
                    'aviso' => '',
                ];
            }
        }

        $facturado = 0.0;
        $descuento = 0.0;
        if ($par instanceof CambioDevolucionMarketplaceLinea) {
            $emision = $this->emisionDeLineaDevolver($par, $emisiones);
            $facturado = round((float) ($emision?->precio ?? 0), 4);
            $descuento = (float) ($emision?->descuento ?? 0);
        }

        if ($modo !== CambioDevolucionMarketplacePrecioSupport::MODO_LLENO_ACTUAL && ! $par instanceof CambioDevolucionMarketplaceLinea) {
            $propio = round((float) $linea->precio_unitario, 4);

            return [
                'precio' => $propio > 0 ? $propio : 0,
                'error' => $propio > 0 ? null : 'La línea de reemplazo '.$nombre.' no tiene precio.',
                'aviso' => $nombre.': no es el mismo artículo que se devuelve, se usó el precio de la línea.',
            ];
        }

        $unitario = CambioDevolucionMarketplacePrecioSupport::unitario($modo, $facturado, $descuento, $precioActual);
        if ($unitario === null || $unitario <= 0) {
            return [
                'precio' => 0,
                'error' => 'No se pudo resolver el precio de '.$nombre.' con la opción elegida.',
                'aviso' => '',
            ];
        }

        return ['precio' => $unitario, 'error' => null, 'aviso' => ''];
    }

    private function precioActualDeLinea(CambioDevolucionMarketplace $cambio, CambioDevolucionMarketplaceLinea $linea): ?float
    {
        $cot = FacturacionLocalPrecioArticuloSupport::paraLocal(
            (int) $cambio->local_venta_id,
            (int) $linea->articulo_id,
            (int) ($linea->combinacion_id ?? 0),
            (int) ($linea->talle_id ?? 0),
        );
        $precio = round((float) ($cot['precio'] ?? 0), 4);

        return $precio > 0 ? $precio : null;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Ventas\Venta_Emision>  $emisiones
     */
    private function emisionDeLineaDevolver(CambioDevolucionMarketplaceLinea $linea, $emisiones)
    {
        $emisionId = (int) ($linea->venta_emision_id ?? 0);
        $emision = $emisionId > 0 ? $emisiones->get($emisionId) : null;
        if ($emision !== null) {
            return $emision;
        }
        $articuloId = (int) $linea->articulo_id;

        return $emisiones->first(fn ($em) => (int) $em->articulo_id === $articuloId);
    }

    /**
     * El reemplazo del mismo artículo se empareja con una línea «A devolver» todavía libre.
     *
     * @param  \Illuminate\Support\Collection<int, CambioDevolucionMarketplaceLinea>  $devolver
     * @param  list<int>  $usados
     */
    private function devolverMismoArticulo($devolver, int $articuloId, array $usados): ?CambioDevolucionMarketplaceLinea
    {
        if ($articuloId <= 0) {
            return null;
        }

        $par = $devolver->first(function (CambioDevolucionMarketplaceLinea $linea) use ($articuloId, $usados) {
            return (int) $linea->articulo_id === $articuloId
                && ! in_array((int) $linea->id, $usados, true);
        });

        return $par instanceof CambioDevolucionMarketplaceLinea ? $par : null;
    }

    /**
     * Deja en la línea de reemplazo el precio que salió en la factura.
     * La línea a devolver no se toca: la nota de crédito elige su precio aparte.
     *
     * @param  list<array{reemplazo:CambioDevolucionMarketplaceLinea,precio:float,anterior:float}>  $ajustes
     */
    private function persistirPreciosFacturados(array $ajustes): string
    {
        if ($ajustes === []) {
            return '';
        }

        $partes = [];
        foreach ($ajustes as $ajuste) {
            $precio = round((float) $ajuste['precio'], 4);
            $reemplazo = $ajuste['reemplazo'];
            $reemplazo->precio_unitario = $precio;
            $reemplazo->save();
            $nombre = trim((string) ($reemplazo->descripcion ?: $reemplazo->articulo?->descripcion ?: 'el artículo'));
            $partes[] = $nombre
                .' $ '.number_format((float) $ajuste['anterior'], 2, ',', '.')
                .' → $ '.number_format($precio, 2, ',', '.');
        }

        return implode('; ', $partes).'.';
    }

    /**
     * Para el control par-por-par: con selección, las pendientes no elegidas no cuentan
     * (el operador las deja afuera a propósito).
     *
     * @param  \Illuminate\Support\Collection<int, CambioDevolucionMarketplaceLinea>  $seleccionadas
     * @return \Illuminate\Support\Collection<int, CambioDevolucionMarketplaceLinea>
     */
    private function lineasParaControlExceso(
        CambioDevolucionMarketplace $cambio,
        $seleccionadas,
        bool $haySeleccion,
    ) {
        if (! $haySeleccion) {
            return $cambio->lineas;
        }
        $idsSel = $seleccionadas->map(static fn ($l) => (int) $l->id)->all();

        return $cambio->lineas->filter(static function ($linea) use ($idsSel) {
            $tipo = (string) ($linea->tipo ?? '');
            if ($tipo === CambioDevolucionMarketplaceCatalogoSupport::TIPO_DEVOLVER) {
                return true;
            }
            if ($tipo !== CambioDevolucionMarketplaceCatalogoSupport::TIPO_REEMPLAZO) {
                return false;
            }
            if ((int) ($linea->venta_fac_id ?? 0) > 0) {
                return true;
            }

            return in_array((int) $linea->id, $idsSel, true);
        })->values();
    }

    /**
     * @param  list<int|string>|null  $ids
     * @return list<int>
     */
    public static function normalizarIds(?array $ids): array
    {
        if ($ids === null || $ids === []) {
            return [];
        }
        $out = [];
        foreach ($ids as $id) {
            $n = (int) $id;
            if ($n > 0 && ! in_array($n, $out, true)) {
                $out[] = $n;
            }
        }

        return $out;
    }
}
