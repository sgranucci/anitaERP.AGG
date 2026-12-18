<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Controller;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\Remito;
use App\Models\Ventas\Venta;
use App\Repositories\Configuracion\SalidaRepositoryInterface;
use App\Services\Ventas\ComprobanteImpresionSesionService;
use App\Support\Ventas\ComprobanteImpresionFormulario;
use App\Support\Ventas\ComprobanteImpresionPackSupport;
use App\Support\Ventas\ComprobanteImpresionSalidaUsuarioSupport;
use App\Support\Ventas\ComprobanteImpresionSesionUrlSupport;
use App\Support\Ventas\FacturaListadoFiltros;
use App\Support\Ventas\PedidoListadoFiltros;
use App\Support\Ventas\PedidoListadoSupport;
use App\Queries\Ventas\PedidoQueryInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ComprobanteImpresionSesionController extends Controller
{
    public function __construct(
        private ComprobanteImpresionSesionService $sesionService,
        private SalidaRepositoryInterface $salidaRepository,
        private PedidoQueryInterface $pedidoQuery,
    ) {
        $this->middleware('auth');
    }

    /**
     * Retorno de impresión abierta desde la solapa embebida (cuenta corriente).
     * Cierra el panel. Si la misma URL se abre sola, vuelve al listado de facturas.
     */
    public function cerrarSolapaEmbed()
    {
        return response()->view('ventas.programa_impresion.cerrar_solapa', [
            'urlListado' => route('factura'),
        ]);
    }

    public function factura(Request $request, int $id)
    {
        $venta = Venta::query()->with(['puntoventas', 'gastronomiaEmision', 'estacionamientoEmision'])->findOrFail($id);
        if ($venta->gastronomiaEmision || $venta->estacionamientoEmision) {
            return redirect()->route('lista_una_factura', $id);
        }

        try {
            $sesion = $this->sesionService->armarDesdeVenta(
                $venta,
                $this->modo($request),
                $request->query('solo_formulario')
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->route('factura')
                ->with('errores', [$e->getMessage()]);
        }

        return $this->mostrar($request, $sesion);
    }

    public function pedido(Request $request, int $id)
    {
        $pedido = Pedido::query()->findOrFail($id);
        $pack = $request->boolean('pack');

        return $this->mostrar($request, $this->sesionService->armarDesdePedido(
            $pedido,
            $this->modo($request),
            $this->soloFormulario($request, $pack, ComprobanteImpresionFormulario::PEDIDO),
            $pack
        ));
    }

    public function reparto(Request $request, int $transporteId)
    {
        can('listar-factura');

        $filtros = FacturaListadoFiltros::resolverDesdeRequest($request);
        $pdfDirecto = $request->boolean('pdf');

        try {
            $sesion = $this->sesionService->armarDesdeRepartoPorFiltros(
                $filtros,
                $transporteId,
                $this->modo($request),
                // PDF del index: originales juntos, sin pantalla de copias.
                $pdfDirecto ? false : $request->boolean('solo_copias')
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->route('factura', FacturaListadoFiltros::paraQueryString($filtros))
                ->with('errores', [$e->getMessage()]);
        }

        if ($pdfDirecto) {
            $sesion = $this->sesionSoloOriginalesPapelParaPdf($sesion);
            if (empty($sesion['pack'])) {
                return redirect()
                    ->route('factura', FacturaListadoFiltros::paraQueryString($filtros))
                    ->with('errores', ['No hay originales de papel para armar el PDF de este reparto.']);
            }
        }

        return $this->mostrar($request, $sesion);
    }

    public function repartoPedidos(Request $request, int $transporteId)
    {
        can('listar-factura');

        $filtros = PedidoListadoFiltros::resolverDesdeRequest($request);
        $soloCopias = $request->boolean('solo_copias');
        $packCompleto = $request->boolean('pack_completo');
        $idsQuery = trim((string) $request->query('venta_ids', ''));
        $ids = $idsQuery !== ''
            ? array_values(array_filter(array_map('intval', explode(',', $idsQuery))))
            : $this->pedidoQuery->ventaIdsIndexPorReparto($filtros, $transporteId);

        $retornoQs = PedidoListadoFiltros::paraQueryString($filtros);
        $retornoPath = ComprobanteImpresionSesionUrlSupport::pathConCarpeta(
            (string) $request->query('retorno', PedidoListadoSupport::pathRetornoIndex($retornoQs))
        );

        try {
            $sesion = $this->sesionService->armarDesdeReparto(
                $ids,
                $this->modo($request),
                '',
                $retornoQs,
                $soloCopias,
                $packCompleto
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->to(ComprobanteImpresionSesionUrlSupport::urlAbsolutaRetorno(
                    $retornoPath !== '' ? $retornoPath : urlAppDesdeRoute('pedido', $retornoQs)
                ))
                ->with('errores', [$e->getMessage()]);
        }

        if ($retornoPath !== '') {
            $sesion['retorno'] = $retornoPath;
        }
        $sesion['lote_origen'] = 'pedidos';

        return $this->mostrar($request, $sesion);
    }

    /**
     * Impresión de los comprobantes de pedido de un reparto (index de pedidos).
     */
    public function repartoComprobantesPedido(Request $request, int $transporteId)
    {
        can('listar-pedidos');

        $filtros = PedidoListadoFiltros::resolverDesdeRequest($request);
        $soloCopias = $request->boolean('solo_copias');
        $idsQuery = trim((string) $request->query('pedido_ids', ''));
        $ids = $idsQuery !== ''
            ? array_values(array_filter(array_map('intval', explode(',', $idsQuery))))
            : $this->pedidoQuery->pedidoIdsIndexPorReparto($filtros, $transporteId);

        $retornoQs = PedidoListadoFiltros::paraQueryString($filtros);
        $retornoPath = ComprobanteImpresionSesionUrlSupport::pathConCarpeta(
            (string) $request->query('retorno', PedidoListadoSupport::pathRetornoIndex($retornoQs))
        );

        try {
            $sesion = $this->sesionService->armarDesdeRepartoPedidos(
                $ids,
                $this->modo($request),
                '',
                $retornoQs,
                $soloCopias
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->to(ComprobanteImpresionSesionUrlSupport::urlAbsolutaRetorno(
                    $retornoPath !== '' ? $retornoPath : urlAppDesdeRoute('pedido', $retornoQs)
                ))
                ->with('errores', [$e->getMessage()]);
        }

        if ($retornoPath !== '') {
            $sesion['retorno'] = $retornoPath;
        }

        return $this->mostrar($request, $sesion);
    }

    /**
     * Impresión de una o varias facturas de un pedido (lote tipo reparto).
     * Query: venta_ids=1,2,3 (vacío = todas las del pedido), auto=1, enviar_impresora=1.
     */
    public function pedidoFacturas(Request $request, int $pedidoId)
    {
        can('listar-factura');

        $pedido = Pedido::query()->findOrFail($pedidoId);
        $idsQuery = trim((string) $request->query('venta_ids', ''));
        if ($idsQuery !== '') {
            $ids = array_values(array_filter(array_map('intval', explode(',', $idsQuery))));
            $ids = array_values(array_filter(
                $ids,
                static fn (int $id): bool => Venta::query()
                    ->whereKey($id)
                    ->where('pedido_id', $pedidoId)
                    ->exists()
            ));
        } else {
            $ids = Venta::query()
                ->where('pedido_id', $pedidoId)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $retornoPath = ComprobanteImpresionSesionUrlSupport::pathConCarpeta(
            (string) $request->query('retorno', '')
        );
        if ($retornoPath === '') {
            $retornoPath = urlAppDesdeRoute('pedido');
        }

        try {
            $sesion = $this->sesionService->armarDesdeReparto(
                $ids,
                $this->modo($request),
                'Pedido '.((string) ($pedido->codigo ?? $pedidoId)),
                [],
                false,
                true
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->to(ComprobanteImpresionSesionUrlSupport::urlAbsolutaRetorno($retornoPath))
                ->with('errores', [$e->getMessage()]);
        }

        if ($retornoPath !== '') {
            $sesion['retorno'] = $retornoPath;
        }
        $sesion['lote_origen'] = 'pedido_facturas';

        return $this->mostrar($request, $sesion);
    }

    public function remito(Request $request, int $id)
    {
        $remito = Remito::query()->findOrFail($id);
        $pack = $request->boolean('pack');

        $sesion = $this->sesionService->armarDesdeRemito(
            $remito,
            $this->modo($request),
            $this->soloFormulario($request, $pack, ComprobanteImpresionFormulario::REMITO),
            $pack
        );

        // Remito nacido de un pedido: sin retorno explícito, Volver va al index de
        // pedidos (no al de remitos). Generar/listar desde el pedido lo necesita.
        $retornoPath = ComprobanteImpresionSesionUrlSupport::pathConCarpeta(
            (string) $request->query('retorno', '')
        );
        if ($retornoPath === '' && (int) ($remito->pedido_id ?? 0) > 0) {
            $retornoPath = PedidoListadoSupport::pathRetornoIndex();
        }
        if ($retornoPath !== '') {
            $sesion['retorno'] = $retornoPath;
        }

        return $this->mostrar($request, $sesion);
    }

    public function cot(Request $request, int $id)
    {
        can('procesar-cot-electronico');

        $remitoEnvioId = $request->integer('remito_envio_id') ?: null;
        $retorno = $this->urlRetornoCot($id);

        if ($request->boolean('pdf')) {
            try {
                $ruta = $this->sesionService->generarPdfCot($id, $remitoEnvioId);
            } catch (\InvalidArgumentException|\RuntimeException $e) {
                return redirect()->to($retorno)->with('errores', [$e->getMessage()]);
            }

            return response()->download($ruta, basename($ruta), [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        }

        if ($request->boolean('reporte')) {
            try {
                $resultado = $this->sesionService->imprimirListadoCotDirecto($id);
            } catch (\InvalidArgumentException|\RuntimeException $e) {
                return redirect()->to($retorno)->with('errores', [$e->getMessage()]);
            } catch (\Throwable $e) {
                Log::error('ventas.impresion_cot_listado', [
                    'sesion_id' => $id,
                    'error' => $e->getMessage(),
                ]);

                return redirect()->to($retorno)
                    ->with('errores', ['No se pudo imprimir el listado COT: '.$e->getMessage()]);
            }

            return redirect()->to($retorno)->with('mensaje', $resultado['mensaje']);
        }

        try {
            $resultado = $this->sesionService->imprimirCotDirecto($id, $remitoEnvioId);
        } catch (\InvalidArgumentException $e) {
            return redirect()->to($retorno)->with('errores', [$e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('ventas.impresion_cot', [
                'sesion_id' => $id,
                'remito_envio_id' => $remitoEnvioId,
                'error' => $e->getMessage(),
            ]);

            return redirect()->to($retorno)
                ->with('errores', ['No se pudo imprimir el COT: '.$e->getMessage()]);
        }

        return redirect()->to($retorno)->with('mensaje', $resultado['mensaje']);
    }

    public function ejecutar(Request $request)
    {
        try {
            $sesion = $this->resolverSesionParaEjecutar($request);
        } catch (\InvalidArgumentException $e) {
            return back()->with('errores', [$e->getMessage()]);
        }
        if (! is_array($sesion) || empty($sesion['pack'])) {
            return back()->with('errores', ['No hay una sesión de impresión armada.']);
        }

        if (! $request->boolean('enviar_impresora') && ! $request->boolean('solo_copia')) {
            try {
                $this->sesionService->asegurarPdfSesionPapel(
                    $sesion,
                    $this->soloPackIdxs($request, $sesion)
                );
            } catch (\Throwable $e) {
                Log::error('ventas.impresion_sesion.pdf', ['error' => $e->getMessage()]);

                return $this->redirectSesion($sesion)
                    ->with('errores', ['No se pudo armar el PDF: '.$e->getMessage()]);
            }

            $request->session()->put('comprobante_impresion_sesion', $sesion);
            $request->session()->forget('comprobante_impresion_sesion_resultado');

            return $this->redirectSesion($sesion)
                ->with('mensaje', 'PDF listo. No se envió a la impresora.');
        }

        try {
            $resultado = $this->sesionService->ejecutar(
                $sesion,
                $this->soloPackIdxs($request, $sesion),
                $request->boolean('solo_copia')
            );
        } catch (\InvalidArgumentException $e) {
            return $this->redirectSesion($sesion)->with('errores', [$e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('ventas.impresion_sesion.ejecutar', ['error' => $e->getMessage()]);

            return $this->redirectSesion($sesion)
                ->with('errores', ['No se pudo ejecutar la sesión: '.$e->getMessage()]);
        }

        $request->session()->put('comprobante_impresion_sesion', $sesion);
        $request->session()->put('comprobante_impresion_sesion_resultado', $resultado);

        $mensaje = 'Papel, NAS y mail se envían en segundo plano. La pantalla ya puede usarse.';
        // Impresión automática al facturar: vuelve al index/origen (pedidos, factura, remito, …).
        if ($request->boolean('auto')) {
            return redirect()
                ->to($this->urlVolver($sesion, $request))
                ->with('mensaje', $mensaje);
        }

        return $this->redirectSesion($sesion)->with('mensaje', $mensaje);
    }

    public function descargar(Request $request)
    {
        $sesion = $request->session()->get('comprobante_impresion_sesion');
        if (! is_array($sesion) || empty($sesion['pack'])) {
            return back()->with('errores', ['No hay una sesión de impresión para descargar.']);
        }

        try {
            $ruta = $this->sesionService->asegurarPdfSesionPapel(
                $sesion,
                $this->soloPackIdxs($request, $sesion)
            );
        } catch (\Throwable $e) {
            Log::error('ventas.impresion_sesion.descargar', ['error' => $e->getMessage()]);

            return back()->with('errores', ['No se pudo armar el PDF: '.$e->getMessage()]);
        }
        if (! $ruta || ! is_file($ruta)) {
            return back()->with('errores', ['No hay copias de papel para armar el PDF.']);
        }

        return response()->download($ruta, basename($ruta), [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * @param  array<string, mixed>  $sesion
     */
    private function mostrar(Request $request, array $sesion)
    {
        $retorno = $this->resolverRetornoPath($request, $sesion);
        if ($retorno !== '') {
            $sesion['retorno'] = $retorno;
        }
        $request->session()->put('comprobante_impresion_sesion', $sesion);
        $autoPdf = $request->boolean('pdf');
        $esLote = ($sesion['origen_tipo'] ?? '') === 'REPARTO';
        $lotePackCompleto = ! empty($sesion['lote_pack_completo']);
        $enviarImpresora = $esLote ? true : $this->enviarImpresoraDesdeRequest($request);
        $forzarRegen = $request->boolean('auto')
            || $autoPdf
            || $request->boolean('elegir');
        $resultado = $forzarRegen ? null : $request->session()->get('comprobante_impresion_sesion_resultado');
        if ($forzarRegen) {
            $request->session()->forget('comprobante_impresion_sesion_resultado');
        } elseif (
            is_array($resultado)
            && (
                ($resultado['origen_tipo'] ?? null) !== ($sesion['origen_tipo'] ?? null)
                || (int) ($resultado['origen_id'] ?? 0) !== (int) ($sesion['origen_id'] ?? 0)
            )
        ) {
            $resultado = null;
            $request->session()->forget('comprobante_impresion_sesion_resultado');
        }
        $faltanteImpresora = ! empty($sesion['faltante_impresora_papel']);
        // PDF directo del reparto (index): auto=1+pdf=1 aunque el lote no sea pack completo.
        $autoPedido = $request->boolean('auto')
            && (! $esLote || $lotePackCompleto || $autoPdf)
            && ! empty($sesion['pack']);
        $autoEjecutar = $autoPedido
            && $enviarImpresora
            && ! $faltanteImpresora
            && ! $autoPdf;
        // Sin impresora de papel, o PDF del index de facturas: abrir descarga (no alert / no elegir copia).
        $autoDescargarPdf = $autoPedido && ($faltanteImpresora || $autoPdf);
        $impresora = $sesion['impresora_usuario'] ?? [];
        $programaSeteo = ComprobanteImpresionSalidaUsuarioSupport::programaUnificado();

        // El reparto se arma al descargar. Prearmarlo acá corre en paralelo con ese PDF
        // y los dos procesos se cortan a los 30 s de PHP.
        if (! $autoEjecutar && ! $esLote && ! empty($sesion['pack'])) {
            $sesionPdf = $sesion;
            dispatch(static function () use ($sesionPdf) {
                app(ComprobanteImpresionSesionService::class)->asegurarPdfSesionPapel($sesionPdf);
            })->afterResponse();
        }

        return view('ventas.programa_impresion.sesion', [
            'sesion' => $sesion,
            'resultado' => $resultado,
            'programaSeteo' => $programaSeteo,
            'autoEjecutar' => $autoEjecutar,
            'autoDescargarPdf' => $autoDescargarPdf,
            'enviarImpresora' => $enviarImpresora,
            'volverUrl' => $this->urlVolver($sesion, $request),
            'salidasUsuario' => $this->salidaRepository->paraProgramaSeteo(
                $programaSeteo,
                isset($impresora['salida_id']) ? (int) $impresora['salida_id'] : null
            ),
        ]);
    }

    /**
     * @param  array<string, mixed>  $sesion
     */
    private function urlVolver(array $sesion, Request $request): string
    {
        $retorno = $this->resolverRetornoPath($request, $sesion);
        if ($retorno !== '') {
            return ComprobanteImpresionSesionUrlSupport::urlAbsolutaRetorno($retorno);
        }

        if (($sesion['origen_tipo'] ?? '') === 'REPARTO') {
            $retorno = is_array($sesion['lote_retorno'] ?? null) ? $sesion['lote_retorno'] : [];
            $loteOrigen = (string) ($sesion['lote_origen'] ?? '');
            if (in_array($loteOrigen, ['pedidos', 'pedidos_comprobantes'], true) || ! empty($sesion['lote_pedido_ids'])) {
                return route('pedido', $retorno);
            }

            return route('factura', $retorno);
        }

        if (($sesion['origen_tipo'] ?? '') === 'REMITO') {
            $pedidoIdSesion = (int) ($sesion['documentos']['PEDIDO']['id'] ?? 0);
            if ($pedidoIdSesion <= 0) {
                $pedidoIdSesion = (int) (Remito::query()
                    ->whereKey((int) ($sesion['origen_id'] ?? 0))
                    ->value('pedido_id') ?: 0);
            }
            if ($pedidoIdSesion > 0) {
                return route('pedido');
            }

            return route('remito');
        }

        return match ($sesion['origen_tipo'] ?? '') {
            'PEDIDO' => route('pedido'),
            'COT' => $this->urlRetornoCot((int) ($sesion['origen_id'] ?? 0)),
            // route() usa el root de la petición; url(urlAppDesdeRoute()) duplicaba APP_CARPETA → 404.
            default => route('factura'),
        };
    }

    /**
     * @param  array<string, mixed>  $sesion
     */
    private function redirectSesion(array $sesion)
    {
        $params = ['id' => (int) ($sesion['origen_id'] ?? 0)];
        if (! empty($sesion['retorno'])) {
            $params['retorno'] = $sesion['retorno'];
        }
        if (($sesion['modo'] ?? '') === 'CONSULTA') {
            $params['modo'] = 'CONSULTA';
        }
        if (! empty($sesion['solo_formulario'])) {
            $params['solo_formulario'] = $sesion['solo_formulario'];
        } elseif (($sesion['origen_tipo'] ?? '') !== 'FACTURA') {
            $params['pack'] = 1;
        }

        if (($sesion['origen_tipo'] ?? '') === 'REPARTO') {
            $retorno = is_array($sesion['lote_retorno'] ?? null) ? $sesion['lote_retorno'] : [];
            $params = ['transporteId' => (int) ($sesion['origen_id'] ?? 0)] + $retorno;
            if (! empty($sesion['retorno'])) {
                $params['retorno'] = $sesion['retorno'];
            }
            if (! empty($sesion['solo_copias'])) {
                $params['solo_copias'] = 1;
            }
            if (($sesion['lote_origen'] ?? '') === 'pedidos_comprobantes' || ! empty($sesion['lote_pedido_ids'])) {
                if (! empty($sesion['lote_pedido_ids']) && is_array($sesion['lote_pedido_ids'])) {
                    $params['pedido_ids'] = implode(',', $sesion['lote_pedido_ids']);
                }

                return redirect()->route('sesion_impresion_reparto_comprobantes_pedido', $params);
            }
            if (($sesion['lote_origen'] ?? '') === 'pedidos') {
                if (! empty($sesion['lote_venta_ids']) && is_array($sesion['lote_venta_ids'])) {
                    $params['venta_ids'] = implode(',', $sesion['lote_venta_ids']);
                }
                if (! empty($sesion['lote_pack_completo'])) {
                    $params['pack_completo'] = 1;
                }

                return redirect()->route('sesion_impresion_reparto_pedidos', $params);
            }

            return redirect()->route('sesion_impresion_reparto', $params);
        }

        if (($sesion['origen_tipo'] ?? '') === 'COT') {
            return redirect()->to($this->urlRetornoCot((int) ($sesion['origen_id'] ?? 0)));
        }

        return match ($sesion['origen_tipo'] ?? '') {
            'PEDIDO' => redirect()->route('sesion_impresion_pedido', $params),
            'REMITO' => redirect()->route('sesion_impresion_remito', $params),
            default => redirect()->route('sesion_impresion_factura', $params),
        };
    }

    /**
     * @param  array<string, mixed>  $sesion
     * @return list<int>|null
     */
    private function soloPackIdxs(Request $request, array $sesion): ?array
    {
        if (! $request->exists('pack_idx')) {
            return null;
        }
        $raw = $request->input('pack_idx');
        if (! is_array($raw)) {
            if ($raw === null || $raw === '') {
                return null;
            }
            $raw = [$raw];
        }
        $idxs = [];
        foreach ($raw as $valor) {
            if ($valor === '' || $valor === null) {
                continue;
            }
            $idxs[] = (int) $valor;
        }

        return $idxs;
    }

    private function enviarImpresoraDesdeRequest(Request $request): bool
    {
        if ($request->boolean('pdf')) {
            return false;
        }
        if ($request->exists('enviar_impresora')) {
            return $request->boolean('enviar_impresora');
        }

        return true;
    }

    private function modo(Request $request): string
    {
        return strtoupper((string) $request->query('modo', 'OPERATIVO')) === 'CONSULTA'
            ? 'CONSULTA'
            : 'OPERATIVO';
    }

    private function soloFormulario(Request $request, bool $pack, string $default): ?string
    {
        if ($request->has('solo_formulario')) {
            $solo = trim((string) $request->query('solo_formulario', ''));

            return $solo !== '' ? $solo : null;
        }

        return $pack ? null : $default;
    }

    /**
     * El POST de ejecutar no lleva el id en la URL: si solo se lee la sesión PHP,
     * un tab anterior (u otro GET del listado de pedidos) puede dejar la factura vieja.
     * El formulario manda origen_tipo + origen_id y se rearma el pack desde ahí.
     *
     * @return array<string, mixed>
     */
    private function resolverSesionParaEjecutar(Request $request): array
    {
        $tipo = strtoupper(trim((string) $request->input('origen_tipo', '')));
        $id = (int) $request->input('origen_id', 0);
        $sesionSesion = $request->session()->get('comprobante_impresion_sesion');
        if (! in_array($tipo, ['FACTURA', 'PEDIDO', 'REMITO', 'REPARTO', 'COT'], true)) {
            return is_array($sesionSesion) ? $sesionSesion : [];
        }
        if ($tipo !== 'REPARTO' && $id <= 0) {
            return is_array($sesionSesion) ? $sesionSesion : [];
        }

        $modo = strtoupper((string) $request->input('modo', 'OPERATIVO')) === 'CONSULTA'
            ? 'CONSULTA'
            : 'OPERATIVO';
        $solo = $request->input('solo_formulario');
        $solo = is_string($solo) && $solo !== '' ? $solo : null;

        if ($tipo === 'REPARTO') {
            $pedidoIds = is_array($sesionSesion) ? ($sesionSesion['lote_pedido_ids'] ?? []) : [];
            if ($pedidoIds !== []) {
                $sesion = $this->sesionService->armarDesdeRepartoPedidos(
                    $pedidoIds,
                    $modo,
                    (string) ($sesionSesion['lote_etiqueta'] ?? ''),
                    is_array($sesionSesion['lote_retorno'] ?? null) ? $sesionSesion['lote_retorno'] : [],
                    ! empty($sesionSesion['solo_copias']) || $request->boolean('solo_copias')
                );
                if (! empty($sesionSesion['retorno'])) {
                    $sesion['retorno'] = $sesionSesion['retorno'];
                }
                $request->session()->put('comprobante_impresion_sesion', $sesion);

                return $sesion;
            }
            $ids = is_array($sesionSesion) ? ($sesionSesion['lote_venta_ids'] ?? []) : [];
            if ($ids === []) {
                return is_array($sesionSesion) ? $sesionSesion : [];
            }
            $sesion = $this->sesionService->armarDesdeReparto(
                $ids,
                $modo,
                (string) ($sesionSesion['lote_etiqueta'] ?? ''),
                is_array($sesionSesion['lote_retorno'] ?? null) ? $sesionSesion['lote_retorno'] : [],
                ! empty($sesionSesion['solo_copias']) || $request->boolean('solo_copias')
            );
            if (($sesionSesion['lote_origen'] ?? '') === 'pedidos') {
                $sesion['lote_origen'] = 'pedidos';
            }
            if (! empty($sesionSesion['retorno'])) {
                $sesion['retorno'] = $sesionSesion['retorno'];
            }
            $request->session()->put('comprobante_impresion_sesion', $sesion);

            return $sesion;
        }

        if (
            is_array($sesionSesion)
            && (($sesionSesion['origen_tipo'] ?? '') !== $tipo
                || (int) ($sesionSesion['origen_id'] ?? 0) !== $id)
        ) {
            Log::warning('ventas.impresion_sesion.sesion_desfasada', [
                'form_tipo' => $tipo,
                'form_id' => $id,
                'sesion_tipo' => $sesionSesion['origen_tipo'] ?? null,
                'sesion_id' => $sesionSesion['origen_id'] ?? null,
            ]);
        }

        if ($tipo === 'COT') {
            $remitoEnvioId = $request->integer('remito_envio_id') ?: null;
            if ($remitoEnvioId === null && is_array($sesionSesion)) {
                $remitoEnvioId = (int) ($sesionSesion['pack'][0]['remito_envio_id'] ?? 0) ?: null;
            }
            $sesion = $this->sesionService->armarDesdeCotSesion($id, $remitoEnvioId, $modo);
            $retorno = $this->resolverRetornoPath($request, is_array($sesionSesion) ? $sesionSesion : []);
            if ($retorno !== '') {
                $sesion['retorno'] = $retorno;
            }
            $request->session()->put('comprobante_impresion_sesion', $sesion);

            return $sesion;
        }

        $pack = $request->boolean('pack') || $solo === null;
        $sesion = match ($tipo) {
            'PEDIDO' => $this->sesionService->armarDesdePedido(
                Pedido::query()->findOrFail($id),
                $modo,
                $solo,
                $pack
            ),
            'REMITO' => $this->sesionService->armarDesdeRemito(
                Remito::query()->findOrFail($id),
                $modo,
                $solo,
                $pack
            ),
            default => $this->sesionService->armarDesdeVenta(
                Venta::query()->with(['puntoventas', 'pedidos', 'remitos'])->findOrFail($id),
                $modo,
                $solo
            ),
        };
        $retorno = $this->resolverRetornoPath($request, is_array($sesionSesion) ? $sesionSesion : []);
        if ($retorno !== '') {
            $sesion['retorno'] = $retorno;
        }
        $request->session()->put('comprobante_impresion_sesion', $sesion);

        return $sesion;
    }

    /**
     * Cabecera de lote solo con ORIGINAL de papel (PDF del index de facturas por reparto).
     *
     * @param  array<string, mixed>  $sesion
     * @return array<string, mixed>
     */
    private function sesionSoloOriginalesPapelParaPdf(array $sesion): array
    {
        $pack = [];
        foreach ($sesion['pack'] ?? [] as $linea) {
            if (! is_array($linea)) {
                continue;
            }
            if (ComprobanteImpresionPackSupport::esNas($linea) || ComprobanteImpresionPackSupport::esMail($linea)) {
                continue;
            }
            if (! ComprobanteImpresionPackSupport::esOriginal($linea)) {
                continue;
            }
            $pack[] = $linea;
        }
        $sesion['pack'] = $pack;
        $sesion['solo_copias'] = false;
        $sesion['motivo'] = 'PDF de las facturas del reparto (originales juntos, sin elegir copia)';

        return $sesion;
    }

    /**
     * @param  array<string, mixed>  $sesion
     */
    private function resolverRetornoPath(Request $request, array $sesion): string
    {
        foreach ([$request->query('retorno', ''), $request->input('retorno', ''), $sesion['retorno'] ?? ''] as $candidato) {
            $path = ComprobanteImpresionSesionUrlSupport::pathConCarpeta((string) $candidato);
            if ($path !== '') {
                return $path;
            }
        }

        return '';
    }

    private function urlRetornoCot(int $sesionId): string
    {
        $params = array_filter(['sesion_id' => $sesionId > 0 ? $sesionId : null]);
        $base = route('cot_electronico', $params);

        return $base.($sesionId > 0 ? '#sesion-detalle' : '');
    }
}
