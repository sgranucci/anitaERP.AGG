<?php

namespace App\Services\Ventas;

use App\Models\Configuracion\Salida;
use App\Models\Ventas\ComprobanteImpresionLog;
use App\Models\Ventas\CotSesionEnvio;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\Remito;
use App\Models\Ventas\Venta;
use App\Repositories\Configuracion\SeteosalidaRepositoryInterface;
use App\Services\Ventas\CotElectronico\CotConstanciaPdfService;
use App\Support\Configuracion\SalidaImpresionFallbackSupport;
use App\Support\Ventas\ComprobanteImpresionDespachoSupport;
use App\Support\Ventas\ComprobanteImpresionFormulario;
use App\Support\Ventas\ComprobanteImpresionNasPathSupport;
use App\Support\Ventas\ComprobanteImpresionPackSupport;
use App\Support\Ventas\ComprobanteImpresionPedidoDivideSupport;
use App\Support\Ventas\ComprobanteImpresionResolverSupport;
use App\Support\Ventas\ComprobanteImpresionSalidaUsuarioSupport;
use App\Support\Ventas\CotConstanciaSupport;
use App\Support\Ventas\FacturaListadoFiltros;
use App\Support\Ventas\FacturaListadoSupport;
use App\Support\Ventas\PedidoFacturaAnitaArchivosSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Jurosh\PDFMerge\PDFMerger;
use Symfony\Component\Process\Process;

class ComprobanteImpresionSesionService
{
    public function __construct(
        private FacturacionService $facturacionService,
        private PedidoService $pedidoService,
        private RemitoService $remitoService,
        private SeteosalidaRepositoryInterface $seteosalidaRepository,
        private CotConstanciaPdfService $cotConstanciaPdfService,
    ) {
    }

    /**
     * Constancia COT de una sesión ARBA: una copia a la impresora del usuario.
     *
     * @return array<string, mixed>
     */
    public function armarDesdeCotSesion(int $sesionId, ?int $remitoEnvioId = null, string $modo = 'OPERATIVO'): array
    {
        $cotSesion = CotSesionEnvio::query()->find($sesionId);
        if ($cotSesion === null) {
            throw new \InvalidArgumentException('No se encontró la sesión de COT #'.$sesionId);
        }

        $remitos = CotConstanciaSupport::remitosImprimibles(
            $cotSesion->remitos()->orderBy('numero_remito')->get(),
            $remitoEnvioId
        );
        if ($remitos === []) {
            throw new \InvalidArgumentException(
                $remitoEnvioId
                    ? 'Ese remito no tiene COT emitido para imprimir.'
                    : 'La sesión #'.$sesionId.' no tiene COT emitidos para imprimir.'
            );
        }

        $titulo = CotConstanciaSupport::tituloSesion($cotSesion, count($remitos));
        $docs = [
            ComprobanteImpresionFormulario::COT => [
                'id' => (int) $cotSesion->id,
                'codigo' => $titulo,
                'nombre' => $cotSesion->etiquetaRepartos() !== ''
                    ? $cotSesion->etiquetaRepartos()
                    : (count($remitos).' remito(s)'),
                'fecha' => $this->fechaYmd($cotSesion->fecha_envio ?? $cotSesion->fecha_facturas),
            ],
        ];
        $pack = [[
            'formulario' => ComprobanteImpresionFormulario::COT,
            'formulario_etiqueta' => ComprobanteImpresionFormulario::etiquetas()[ComprobanteImpresionFormulario::COT],
            'copia_id' => null,
            'copia_codigo' => 'COT',
            'leyenda' => 'CONSTANCIA',
            'destinatario' => 'Chofer / ARBA',
            'salida_id' => null,
            'salida_nombre' => 'Heredar usuario',
            'incluir_en_pdf_sesion' => true,
            'medio' => 'IMPRESORA',
            'destino_path' => null,
            'documento_id' => (int) $cotSesion->id,
            'documento_codigo' => $titulo,
            'documento_fecha' => $this->fechaYmd($cotSesion->fecha_envio ?? $cotSesion->fecha_facturas),
            'remito_envio_id' => $remitoEnvioId,
        ]];

        $payload = $this->payload(
            [
                'programa' => null,
                'motivo' => 'Impresión directa de la constancia COT emitida ante ARBA',
                'empresa_id' => null,
                'transporte_id' => null,
                'provincia_entrega_id' => null,
                'vendedor_id' => null,
                'cliente_id' => null,
            ],
            $pack,
            'COT',
            (int) $cotSesion->id,
            $modo,
            ComprobanteImpresionFormulario::COT,
            $docs
        );
        $payload['programa'] = [
            'id' => 0,
            'codigo' => 'COT',
            'nombre' => 'Constancia COT electrónico',
            'permite_disparo_al_grabar' => false,
        ];

        return $payload;
    }

    /**
     * Manda la constancia a la impresora del usuario. No abre la sesión de comprobantes.
     *
     * @return array{ok: bool, mensaje: string, impresora: ?string}
     */
    public function imprimirCotDirecto(int $sesionId, ?int $remitoEnvioId = null): array
    {
        $sesion = $this->armarDesdeCotSesion($sesionId, $remitoEnvioId, 'OPERATIVO');
        if (! empty($sesion['faltante_impresora_papel'])) {
            throw new \InvalidArgumentException(
                'No hay impresora asignada para el COT. Configure Mi impresora.'
            );
        }

        $impresoraId = (int) ($sesion['impresora_usuario']['salida_id'] ?? 0);
        if ($impresoraId > 0) {
            foreach ($sesion['pack'] as $i => $linea) {
                if (ComprobanteImpresionSalidaUsuarioSupport::heredaImpresoraUsuario($linea)) {
                    $sesion['pack'][$i]['salida_id'] = $impresoraId;
                }
            }
        }

        $this->ejecutar($sesion);
        $nombre = trim((string) ($sesion['impresora_usuario']['nombre'] ?? ''));

        return [
            'ok' => true,
            'mensaje' => $nombre !== ''
                ? 'Constancia COT enviada a '.$nombre.'.'
                : 'Constancia COT enviada a la impresora.',
            'impresora' => $nombre !== '' ? $nombre : null,
        ];
    }

    public function generarPdfCot(int $sesionId, ?int $remitoEnvioId = null): string
    {
        return $this->cotConstanciaPdfService->generarPdf($sesionId, $remitoEnvioId);
    }

    /**
     * Mismo PDF que la descarga «Pdf» del detalle de la sesión (listado de remitos).
     */
    public function generarPdfListadoCot(int $sesionId): string
    {
        $sesion = CotSesionEnvio::query()->find($sesionId);
        if ($sesion === null) {
            throw new \InvalidArgumentException('No se encontró la sesión de COT #'.$sesionId);
        }

        $filas = $sesion->remitos()->orderBy('numero_remito')->get();
        $titulo = 'Detalle sesión COT #'.$sesion->id;
        $repartoTxt = $sesion->etiquetaRepartos();
        $subtitulo = 'Fecha facturas: '.$sesion->fecha_facturas?->format('d/m/Y')
            .' — Envío: '.$sesion->fecha_envio?->format('d/m/Y H:i');
        if ($repartoTxt !== '') {
            $subtitulo .= ' — Reparto: '.$repartoTxt;
        }

        $view = view('ventas.cot_electronico.historico.listado', compact(
            'filas',
            'titulo',
            'subtitulo',
            'sesion',
        ))->render();

        $dir = storage_path('pdf/listados');
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear el directorio de PDF del listado COT.');
        }

        $ruta = $dir.DIRECTORY_SEPARATOR.'cot_sesion_'.$sesion->id.'_'.date('Ymd_His').'.pdf';
        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('legal', 'landscape');
        $pdf->loadHTML($view, 'UTF-8')->save($ruta);

        return $ruta;
    }

    /**
     * El listado se arma en oficio apaisado. La láser de facturación tiene A4:
     * si el PDF pide oficio, el trabajo queda esperando esa bandeja y no sale.
     */
    private function encajarListadoEnA4(string $ruta): string
    {
        $destino = preg_replace('/\.pdf$/', '-a4.pdf', $ruta) ?: ($ruta.'-a4.pdf');
        $process = new Process([
            'gs', '-q', '-dSAFER', '-dNOPAUSE', '-dBATCH',
            '-sDEVICE=pdfwrite',
            '-dFIXEDMEDIA',
            '-dPDFFitPage',
            '-dDEVICEWIDTHPOINTS=842',
            '-dDEVICEHEIGHTPOINTS=595',
            '-dAutoRotatePages=/None',
            '-sOutputFile='.$destino,
            $ruta,
        ]);
        $process->setTimeout(60);
        $process->run();

        if (! $process->isSuccessful() || ! is_file($destino)) {
            $detalle = trim($process->getErrorOutput());
            throw new \RuntimeException(
                $detalle !== ''
                    ? 'No se pudo ajustar el listado a A4: '.$detalle
                    : 'No se pudo ajustar el listado a A4 para la impresora.'
            );
        }

        return $destino;
    }

    /**
     * Manda a la impresora del usuario el listado de la sesión (el mismo PDF de descarga).
     *
     * @return array{ok: bool, mensaje: string, impresora: ?string}
     */
    public function imprimirListadoCotDirecto(int $sesionId): array
    {
        $resumen = ComprobanteImpresionSalidaUsuarioSupport::resumenImpresora(
            null,
            ComprobanteImpresionFormulario::COT
        );
        $salidaId = (int) ($resumen['salida_id'] ?? 0);
        if ($salidaId < 1) {
            throw new \InvalidArgumentException(
                'No hay impresora asignada para el listado COT. Configure Mi impresora.'
            );
        }

        $salida = Salida::query()->find($salidaId);
        if ($salida === null || ! SalidaImpresionFallbackSupport::comandoPdfCompatible($salida)) {
            throw new \InvalidArgumentException(
                'La impresora asignada no sirve para imprimir el listado COT.'
            );
        }

        $ruta = $this->encajarListadoEnA4($this->generarPdfListadoCot($sesionId));
        $despacho = ComprobanteImpresionDespachoSupport::despachar($ruta, $salida, null);
        if (! $despacho['ok']) {
            throw new \RuntimeException($despacho['mensaje']);
        }

        $nombre = trim((string) ($resumen['nombre'] ?? $salida->nombre));

        return [
            'ok' => true,
            'mensaje' => $nombre !== ''
                ? 'Listado COT enviado a '.$nombre.'.'
                : 'Listado COT enviado a la impresora.',
            'impresora' => $nombre !== '' ? $nombre : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function armarDesdeVenta(Venta $venta, string $modo = 'OPERATIVO', ?string $soloFormulario = null): array
    {
        $venta->loadMissing(['puntoventas', 'puntoventaremito', 'pedidos', 'remitos', 'clientes.coeficientes']);
        $contexto = ComprobanteImpresionResolverSupport::contextoDesdeVenta($venta);
        $docs = $this->documentosDesdeVenta($venta);
        $docs = ComprobanteImpresionPedidoDivideSupport::filtrarDocumentos(
            $docs,
            $contexto['programa'] ?? null,
            $venta->clientes,
            $soloFormulario
        );
        // Al facturar: solo lo del programa (INC/CINAMIG = factura + NAS). Remito/pedido
        // se completan desde DEFAULT solo si la sesión pide un formulario concreto.
        $pack = $this->packDesdeContexto(
            $contexto,
            $docs,
            $modo,
            $soloFormulario,
            $soloFormulario !== null
        );

        return $this->payload($contexto, $pack, 'FACTURA', (int) $venta->id, $modo, $soloFormulario, $docs);
    }

    /**
     * @return array<string, mixed>
     */
    public function armarDesdePedido(Pedido $pedido, string $modo = 'OPERATIVO', ?string $soloFormulario = null, bool $packCompleto = false): array
    {
        $pedido->loadMissing(['clientes.coeficientes']);
        $contexto = ComprobanteImpresionResolverSupport::contextoDesdePedido($pedido);
        $incluirHermanos = $packCompleto || $soloFormulario === null;
        $docs = $this->documentosDesdePedido($pedido, $incluirHermanos);
        $formulario = $incluirHermanos ? $soloFormulario : ($soloFormulario ?? ComprobanteImpresionFormulario::PEDIDO);
        $docs = ComprobanteImpresionPedidoDivideSupport::filtrarDocumentos(
            $docs,
            $contexto['programa'] ?? null,
            $pedido->clientes,
            $formulario
        );
        $pack = $this->packDesdeContexto($contexto, $docs, $modo, $formulario, true);

        return $this->payload($contexto, $pack, 'PEDIDO', (int) $pedido->id, $modo, $formulario, $docs);
    }

    /**
     * @return array<string, mixed>
     */
    public function armarDesdeRemito(Remito $remito, string $modo = 'OPERATIVO', ?string $soloFormulario = null, bool $packCompleto = false): array
    {
        $remito->loadMissing(['clientes.coeficientes']);
        $contexto = ComprobanteImpresionResolverSupport::contextoDesdeRemito($remito);
        $incluirHermanos = $packCompleto || $soloFormulario === null;
        $docs = $this->documentosDesdeRemito($remito, $incluirHermanos);
        $formulario = $incluirHermanos ? $soloFormulario : ($soloFormulario ?? ComprobanteImpresionFormulario::REMITO);
        $docs = ComprobanteImpresionPedidoDivideSupport::filtrarDocumentos(
            $docs,
            $contexto['programa'] ?? null,
            $remito->clientes,
            $formulario
        );
        $pack = $this->packDesdeContexto($contexto, $docs, $modo, $formulario, true);

        return $this->payload($contexto, $pack, 'REMITO', (int) $remito->id, $modo, $formulario, $docs);
    }

    /**
     * Sesión cabecera: una línea por copia de papel para imprimir N facturas del reparto.
     * Con `$packCompleto` incluye NAS y dispara el pack entero (post facturación lote).
     *
     * @param  list<int>  $ventaIds
     * @param  array<string, mixed>  $retorno
     * @return array<string, mixed>
     */
    public function armarDesdeReparto(array $ventaIds, string $modo = 'OPERATIVO', string $etiqueta = '', array $retorno = [], bool $soloCopias = false, bool $packCompleto = false): array
    {
        $ventaIds = array_values(array_unique(array_filter(array_map('intval', $ventaIds))));
        if ($ventaIds === []) {
            throw new \InvalidArgumentException('No hay comprobantes en este reparto para el filtro actual.');
        }

        $ventas = Venta::query()
            ->with(['puntoventas', 'pedidos', 'remitos', 'transportes', 'gastronomiaEmision', 'estacionamientoEmision'])
            ->whereIn('id', $ventaIds)
            ->get()
            ->keyBy('id');

        $idsOk = [];
        $primera = null;
        foreach ($ventaIds as $id) {
            $venta = $ventas->get($id);
            if (! $venta || $venta->gastronomiaEmision || $venta->estacionamientoEmision) {
                continue;
            }
            $idsOk[] = $id;
            $primera ??= $venta;
        }
        if ($primera === null || $idsOk === []) {
            throw new \InvalidArgumentException('No hay comprobantes imprimibles en este reparto.');
        }

        $base = $this->armarDesdeVenta($primera, $modo, ComprobanteImpresionFormulario::FACTURA);
        $packCabecera = [];
        $vistos = [];
        foreach ($base['pack'] as $linea) {
            if (! $packCompleto && ComprobanteImpresionPackSupport::esNas($linea)) {
                continue;
            }
            $clave = strtoupper((string) ($linea['copia_codigo'] ?? ''));
            if ($clave === '' || isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $packCabecera[] = $linea;
        }

        if ($soloCopias) {
            $packCabecera = array_values(array_filter(
                $packCabecera,
                static fn (array $linea): bool => ! ComprobanteImpresionPackSupport::esOriginal($linea)
            ));
            if ($packCabecera === []) {
                throw new \InvalidArgumentException('No hay copias (sin original) configuradas para imprimir este reparto.');
            }
        }

        $transporteId = (int) ($primera->transporte_id ?? 0);
        if ($etiqueta === '') {
            $etiqueta = FacturaListadoSupport::etiquetaReparto($primera);
            if ($etiqueta === '') {
                $etiqueta = 'Sin reparto';
            }
        }

        $base['origen_tipo'] = 'REPARTO';
        $base['origen_id'] = $transporteId;
        $base['lote_venta_ids'] = $idsOk;
        $base['lote_etiqueta'] = $etiqueta;
        $base['lote_cantidad'] = count($idsOk);
        $base['lote_retorno'] = $retorno;
        $base['solo_copias'] = $soloCopias;
        $base['lote_pack_completo'] = $packCompleto;
        $base['solo_formulario'] = ComprobanteImpresionFormulario::FACTURA;
        $base['pack'] = $this->aplicarImpresoraUsuarioAlPack($packCabecera);
        $base['faltante_impresora_papel'] = $this->packFaltaImpresoraPapel($base['pack']);
        $base['documentos'] = [
            'REPARTO' => [
                'id' => $transporteId,
                'codigo' => 'Reparto '.$etiqueta,
                'nombre' => count($idsOk).' comprobantes',
                'fecha' => '',
            ],
        ];
        $base['motivo'] = $packCompleto
            ? 'Impresión de todas las copias de las facturas emitidas del reparto (igual que al facturar pedido por pedido)'
            : ($soloCopias
                ? 'Impresión de copias del reparto (sin original): elegí la copia y se envía a todas las facturas del filtro'
                : 'Impresión por reparto: elegí la copia y se envía a todas las facturas del filtro');
        $base['tiene_venta'] = false;

        return $base;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function armarDesdeRepartoPorFiltros(array $filtros, int $transporteId, string $modo = 'OPERATIVO', bool $soloCopias = false): array
    {
        $ids = $this->facturacionService->idsIndexPorReparto($filtros, $transporteId);
        $retorno = FacturaListadoFiltros::paraQueryString($filtros);
        if ($soloCopias) {
            $retorno['solo_copias'] = 1;
        }

        return $this->armarDesdeReparto(
            $ids,
            $modo,
            '',
            $retorno,
            $soloCopias
        );
    }

    /**
     * Sesión cabecera: imprimir N pedidos (comprobante pedido) del reparto.
     *
     * @param  list<int>  $pedidoIds
     * @param  array<string, mixed>  $retorno
     * @return array<string, mixed>
     */
    public function armarDesdeRepartoPedidos(array $pedidoIds, string $modo = 'OPERATIVO', string $etiqueta = '', array $retorno = [], bool $soloCopias = false): array
    {
        $pedidoIds = array_values(array_unique(array_filter(array_map('intval', $pedidoIds))));
        if ($pedidoIds === []) {
            throw new \InvalidArgumentException('No hay pedidos en este reparto para el filtro actual.');
        }

        $pedidos = Pedido::query()
            ->with(['clientes', 'transportes'])
            ->whereIn('id', $pedidoIds)
            ->get()
            ->keyBy('id');

        $idsOk = [];
        $primero = null;
        foreach ($pedidoIds as $id) {
            $pedido = $pedidos->get($id);
            if (! $pedido) {
                continue;
            }
            $idsOk[] = $id;
            $primero ??= $pedido;
        }
        if ($primero === null || $idsOk === []) {
            throw new \InvalidArgumentException('No hay pedidos imprimibles en este reparto.');
        }

        $base = $this->armarDesdePedido($primero, $modo, ComprobanteImpresionFormulario::PEDIDO, false);
        $packCabecera = [];
        $vistos = [];
        foreach ($base['pack'] as $linea) {
            if (ComprobanteImpresionPackSupport::esNas($linea)) {
                continue;
            }
            $clave = strtoupper((string) ($linea['copia_codigo'] ?? ''));
            if ($clave === '' || isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $packCabecera[] = $linea;
        }

        if ($soloCopias) {
            $packCabecera = array_values(array_filter(
                $packCabecera,
                static fn (array $linea): bool => ! ComprobanteImpresionPackSupport::esOriginal($linea)
            ));
            if ($packCabecera === []) {
                throw new \InvalidArgumentException('No hay copias (sin original) configuradas para imprimir este reparto.');
            }
        }

        $transporteId = (int) ($primero->transporte_id ?? 0);
        if ($etiqueta === '') {
            $codigo = trim((string) (optional($primero->transportes)->codigo ?? ''));
            $nombre = trim((string) (optional($primero->transportes)->nombre ?? ''));
            $etiqueta = trim($codigo.' '.$nombre);
            if ($etiqueta === '') {
                $etiqueta = 'Sin reparto';
            }
        }

        $base['origen_tipo'] = 'REPARTO';
        $base['origen_id'] = $transporteId;
        $base['lote_pedido_ids'] = $idsOk;
        $base['lote_venta_ids'] = [];
        $base['lote_etiqueta'] = $etiqueta;
        $base['lote_cantidad'] = count($idsOk);
        $base['lote_retorno'] = $retorno;
        $base['lote_origen'] = 'pedidos_comprobantes';
        $base['solo_copias'] = $soloCopias;
        $base['lote_pack_completo'] = false;
        $base['solo_formulario'] = ComprobanteImpresionFormulario::PEDIDO;
        $base['pack'] = $this->aplicarImpresoraUsuarioAlPack($packCabecera);
        $base['faltante_impresora_papel'] = $this->packFaltaImpresoraPapel($base['pack']);
        $base['documentos'] = [
            'REPARTO' => [
                'id' => $transporteId,
                'codigo' => 'Reparto '.$etiqueta,
                'nombre' => count($idsOk).' pedidos',
                'fecha' => '',
            ],
        ];
        $base['motivo'] = $soloCopias
            ? 'Impresión de copias de pedidos del reparto (sin original): elegí la copia y se envía a todos los pedidos del filtro'
            : 'Impresión de pedidos del reparto: elegí la copia y se envía a todos los pedidos del filtro';
        $base['tiene_venta'] = false;

        return $base;
    }

    /**
     * @param  array<string, mixed>  $sesion
     * @return array<string, mixed>
     */
    /**
     * @param  list<int>|null  $soloPackIdxs
     */
    public function ejecutar(array $sesion, ?array $soloPackIdxs = null, bool $soloCopia = false): array
    {
        if ($this->esLoteReparto($sesion)) {
            return $this->ejecutarLoteCabecera($sesion, $soloPackIdxs, $soloCopia);
        }

        ini_set('memory_limit', '512M');
        $modo = (string) ($sesion['modo'] ?? 'OPERATIVO');
        $resultados = [];
        $usuarioId = Auth::id() ? (int) Auth::id() : null;
        $pack = $sesion['pack'] ?? [];
        $soloPackIdxs = $this->normalizarPackIdxs($soloPackIdxs, $pack);
        $partes = ComprobanteImpresionPackSupport::idxsPapelYNas($pack, $soloPackIdxs, $soloCopia);

        $soloBackground = $soloCopia
            && $partes['papel'] === []
            && ($partes['nas'] !== [] || ($partes['mail'] ?? []) !== []);
        if ($soloBackground) {
            foreach ($partes['nas'] as $idx) {
                $resultados[$idx] = $this->ejecutarLinea($pack[$idx] ?? [], $modo, $usuarioId);
            }
            foreach ($partes['mail'] ?? [] as $idx) {
                $resultados[$idx] = $this->ejecutarLinea($pack[$idx] ?? [], $modo, $usuarioId);
            }

            return $this->payloadEjecucion($sesion, $resultados, null);
        }

        foreach ($partes['papel'] as $idx) {
            $resultados[$idx] = $this->resultadoPendiente(
                $pack[$idx] ?? [],
                'Imprimiendo en segundo plano…',
                ComprobanteImpresionLog::MEDIO_IMPRESORA
            );
        }
        foreach ($partes['nas'] as $idx) {
            $resultados[$idx] = $this->resultadoPendiente(
                $pack[$idx] ?? [],
                'Archivando en segundo plano (no va al PDF de Acrobat)',
                ComprobanteImpresionLog::MEDIO_ARCHIVO
            );
        }
        foreach ($partes['mail'] ?? [] as $idx) {
            $resultados[$idx] = $this->resultadoPendiente(
                $pack[$idx] ?? [],
                'Enviando mail al cliente en segundo plano',
                ComprobanteImpresionLog::MEDIO_MAIL
            );
        }

        // static: un closure de instancia captura $this y Redis/afterResponse
        // no puede rehidratarlo (bindTo() on null). El papel queda pendiente.
        dispatch(static function () use ($sesion, $partes, $modo, $usuarioId) {
            app(self::class)->ejecutarPapelYNasDiferido($sesion, $partes, $modo, $usuarioId);
        })->afterResponse();

        return $this->payloadEjecucion($sesion, $resultados, $this->rutaPdfSesionEstable($sesion));
    }

    /**
     * @param  list<int>|null  $soloPackIdxs
     * @param  array<string, mixed>  $sesion
     * @return array<string, mixed>
     */
    private function ejecutarLoteCabecera(array $sesion, ?array $soloPackIdxs, bool $soloCopia): array
    {
        $expandida = $this->expandirPackLote($sesion, $soloPackIdxs, $soloCopia);
        $cantidad = count($expandida['pack'] ?? []);
        unset($expandida['lote_venta_ids'], $expandida['lote_pedido_ids']);
        $this->ejecutar($expandida, null, false);

        $esPedidos = $this->esLotePedidosComprobantes($sesion);
        $idxs = $this->normalizarPackIdxs($soloPackIdxs, $sesion['pack'] ?? []);
        $resultados = [];
        foreach ($sesion['pack'] ?? [] as $idx => $linea) {
            if ($idxs !== null && ! in_array((int) $idx, $idxs, true)) {
                continue;
            }
            $resultados[$idx] = $this->resultadoPendiente(
                $linea,
                $cantidad.' copias en segundo plano ('.($esPedidos ? 'todos los pedidos' : 'todas las facturas').' del reparto)',
                ComprobanteImpresionLog::MEDIO_IMPRESORA
            );
        }

        return $this->payloadEjecucion($sesion, $resultados, $this->rutaPdfSesionEstable($sesion));
    }

    /**
     * @param  list<int>|null  $soloPackIdxs
     * @param  array<string, mixed>  $sesion
     * @return array<string, mixed>
     */
    private function expandirPackLote(array $sesion, ?array $soloPackIdxs, bool $soloCopia = false): array
    {
        $pedidoIds = array_values(array_filter(array_map('intval', $sesion['lote_pedido_ids'] ?? [])));
        if ($pedidoIds !== []) {
            return $this->expandirPackLotePedidos($sesion, $pedidoIds, $soloPackIdxs);
        }

        $ventaIds = array_values(array_filter(array_map('intval', $sesion['lote_venta_ids'] ?? [])));
        $packCabecera = $sesion['pack'] ?? [];
        $idxs = $this->normalizarPackIdxs($soloPackIdxs, $packCabecera);
        $packCompleto = ! empty($sesion['lote_pack_completo']);
        $codigos = [];
        foreach ($packCabecera as $idx => $linea) {
            $usarPorSeleccion = $idxs === null || in_array((int) $idx, $idxs, true);
            $usarBackgroundCompleto = $packCompleto && (
                ComprobanteImpresionPackSupport::esNas($linea)
                || ComprobanteImpresionPackSupport::esMail($linea)
            );
            if (! $usarPorSeleccion && ! $usarBackgroundCompleto) {
                continue;
            }
            $codigos[] = strtoupper((string) ($linea['copia_codigo'] ?? ''));
        }
        $codigos = array_values(array_unique(array_filter($codigos)));
        $pack = [];
        $modo = (string) ($sesion['modo'] ?? 'OPERATIVO');
        if ($codigos !== []) {
            foreach ($ventaIds as $ventaId) {
                $venta = Venta::query()
                    ->with(['puntoventas', 'pedidos', 'remitos', 'gastronomiaEmision', 'estacionamientoEmision'])
                    ->find($ventaId);
                if (! $venta || $venta->gastronomiaEmision || $venta->estacionamientoEmision) {
                    continue;
                }
                $una = $this->armarDesdeVenta($venta, $modo, ComprobanteImpresionFormulario::FACTURA);
                foreach ($una['pack'] as $linea) {
                    if (! $packCompleto && (
                        ComprobanteImpresionPackSupport::esNas($linea)
                        || ComprobanteImpresionPackSupport::esMail($linea)
                    )) {
                        continue;
                    }
                    if (in_array(strtoupper((string) ($linea['copia_codigo'] ?? '')), $codigos, true)) {
                        $pack[] = $linea;
                    }
                }
            }
        }
        $sesion['pack'] = $this->aplicarImpresoraUsuarioAlPack($pack);

        return $sesion;
    }

    /**
     * @param  array<string, mixed>  $sesion
     * @param  list<int>  $pedidoIds
     * @param  list<int>|null  $soloPackIdxs
     * @return array<string, mixed>
     */
    private function expandirPackLotePedidos(array $sesion, array $pedidoIds, ?array $soloPackIdxs): array
    {
        $packCabecera = $sesion['pack'] ?? [];
        $idxs = $this->normalizarPackIdxs($soloPackIdxs, $packCabecera);
        $codigos = [];
        foreach ($packCabecera as $idx => $linea) {
            if ($idxs !== null && ! in_array((int) $idx, $idxs, true)) {
                continue;
            }
            $codigos[] = strtoupper((string) ($linea['copia_codigo'] ?? ''));
        }
        $codigos = array_values(array_unique(array_filter($codigos)));
        $pack = [];
        $modo = (string) ($sesion['modo'] ?? 'OPERATIVO');
        if ($codigos !== []) {
            foreach ($pedidoIds as $pedidoId) {
                $pedido = Pedido::query()->find($pedidoId);
                if (! $pedido) {
                    continue;
                }
                $una = $this->armarDesdePedido($pedido, $modo, ComprobanteImpresionFormulario::PEDIDO, false);
                foreach ($una['pack'] as $linea) {
                    if (ComprobanteImpresionPackSupport::esNas($linea)) {
                        continue;
                    }
                    if (in_array(strtoupper((string) ($linea['copia_codigo'] ?? '')), $codigos, true)) {
                        $pack[] = $linea;
                    }
                }
            }
        }
        $sesion['pack'] = $this->aplicarImpresoraUsuarioAlPack($pack);

        return $sesion;
    }

    /**
     * @param  array<string, mixed>  $sesion
     */
    private function esLoteReparto(array $sesion): bool
    {
        return ! empty($sesion['lote_venta_ids']) || ! empty($sesion['lote_pedido_ids']);
    }

    /**
     * @param  array<string, mixed>  $sesion
     */
    private function esLotePedidosComprobantes(array $sesion): bool
    {
        return ($sesion['lote_origen'] ?? '') === 'pedidos_comprobantes'
            || ! empty($sesion['lote_pedido_ids']);
    }

    /**
     * @param  array{papel: list<int>, nas: list<int>, mail?: list<int>}  $partes
     */
    public function ejecutarPapelYNasDiferido(array $sesion, array $partes, string $modo, ?int $usuarioId): void
    {
        $this->ampliarLimitePdfLote();
        ini_set('memory_limit', '512M');
        $pack = $sesion['pack'] ?? [];
        $resultados = [];
        $pdfsSesion = [];
        $idxsPapel = $partes['papel'] ?? [];
        $idxsNas = $partes['nas'] ?? [];
        $idxsMail = $partes['mail'] ?? [];

        try {
            $pdfsLote = $this->generarPdfsLoteFactura($sesion, $idxsPapel === [] ? [] : $idxsPapel);
            $resultadosPapel = config('impresion_comprobante.papel_trabajo_unico', true)
                ? $this->ejecutarPapelTrabajoUnico($pack, $idxsPapel, $pdfsLote, $modo, $usuarioId)
                : [];
            foreach ($idxsPapel as $idx) {
                $resultado = $resultadosPapel[$idx]
                    ?? $this->ejecutarLinea($pack[$idx] ?? [], $modo, $usuarioId, null, $pdfsLote[$idx] ?? null);
                $resultados[$idx] = $resultado;
                if (
                    ! empty($resultado['pdf_path'])
                    && is_file($resultado['pdf_path'])
                    && ComprobanteImpresionPackSupport::vaAlPdfSesion($resultado)
                ) {
                    $pdfsSesion[] = $resultado['pdf_path'];
                }
            }
            $this->fusionar($pdfsSesion, $sesion);
            foreach ($idxsNas as $idx) {
                $linea = $pack[$idx] ?? [];
                $reuso = ComprobanteImpresionPackSupport::pdfReusoParaNas($linea, $resultados);
                $this->ejecutarLinea($linea, $modo, $usuarioId, null, $reuso);
            }
            foreach ($idxsMail as $idx) {
                $this->ejecutarLinea($pack[$idx] ?? [], $modo, $usuarioId);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Copias de papel con la misma salida van en un solo PDF / trabajo, en el orden del pack.
     * Devuelve solo los idx despachados así; el resto sigue por ejecutarLinea.
     *
     * @param  array<int, array<string, mixed>>  $pack
     * @param  list<int>  $idxs
     * @param  array<int, string>  $pdfsLote
     * @return array<int, array<string, mixed>>
     */
    private function ejecutarPapelTrabajoUnico(array $pack, array $idxs, array $pdfsLote, string $modo, ?int $usuarioId): array
    {
        $grupos = [];
        $pdfs = [];
        foreach ($idxs as $idx) {
            $linea = $pack[$idx] ?? [];
            if (! empty($linea['destino_path'])) {
                continue;
            }
            $pdf = $pdfsLote[$idx] ?? null;
            if (! is_string($pdf) || ! is_file($pdf)) {
                try {
                    $pdf = $this->generarPdf(
                        (string) ($linea['formulario'] ?? ''),
                        (int) ($linea['documento_id'] ?? 0),
                        (string) ($linea['leyenda'] ?? 'ORIGINAL'),
                        $linea
                    );
                } catch (\Throwable) {
                    continue;
                }
            }
            $salida = $this->resolverSalida($linea);
            if ($salida === null || ! is_file($pdf)) {
                continue;
            }
            $pdfs[$idx] = $pdf;
            $grupos[$salida->id]['salida'] = $salida;
            $grupos[$salida->id]['idxs'][] = $idx;
        }

        $resultados = [];
        foreach ($grupos as $grupo) {
            if (count($grupo['idxs']) < 2) {
                continue;
            }
            $unido = $this->unirPdfsTrabajo(array_map(fn (int $i) => $pdfs[$i], $grupo['idxs']));
            if ($unido === null) {
                continue;
            }
            try {
                $despacho = ComprobanteImpresionDespachoSupport::despachar($unido, $grupo['salida'], null);
            } finally {
                @unlink($unido);
            }
            foreach ($grupo['idxs'] as $idx) {
                $resultados[$idx] = $this->registrarDespachoLinea($pack[$idx] ?? [], $modo, $usuarioId, $grupo['salida'], $despacho, $pdfs[$idx]);
            }
        }

        return $resultados;
    }

    /**
     * @param  list<string>  $rutas
     */
    private function unirPdfsTrabajo(array $rutas): ?string
    {
        $dir = storage_path('pdf/impresion_sesion');
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return null;
        }
        $destino = $dir.'/trabajo-'.uniqid('', true).'.pdf';
        $temporales = [];
        try {
            $merger = new PDFMerger;
            foreach ($rutas as $i => $ruta) {
                $tmp = $dir.'/trabajo-src-'.uniqid('', true).'-'.$i.'.pdf';
                copy($ruta, $tmp);
                $temporales[] = $tmp;
                $merger->addPDF($tmp, 'all', $this->orientacionPdf($tmp));
            }
            $merger->merge('file', $destino);
        } catch (\Throwable $e) {
            report($e);
            @unlink($destino);

            return null;
        } finally {
            foreach ($temporales as $tmp) {
                @unlink($tmp);
            }
        }

        return is_file($destino) ? $destino : null;
    }

    /**
     * @param  array<string, mixed>  $linea
     * @param  array{ok: bool, mensaje: string, medio: string}  $despacho
     * @return array<string, mixed>
     */
    private function registrarDespachoLinea(array $linea, string $modo, ?int $usuarioId, Salida $salida, array $despacho, string $pdfPath): array
    {
        $ok = (bool) $despacho['ok'];
        $estado = $ok ? ComprobanteImpresionLog::ESTADO_OK : ComprobanteImpresionLog::ESTADO_ERROR;
        $formulario = (string) ($linea['formulario'] ?? '');
        $leyenda = (string) ($linea['leyenda'] ?? 'ORIGINAL');

        ComprobanteImpresionLog::query()->create([
            'documento_tipo' => $linea['documento_tipo'] ?? $formulario,
            'documento_id' => (int) ($linea['documento_id'] ?? 0),
            'formulario' => $formulario,
            'copia_codigo' => (string) ($linea['copia_codigo'] ?? ''),
            'copia_leyenda' => $leyenda,
            'salida_id' => $salida->id,
            'destino_path' => null,
            'estado' => $estado,
            'mensaje' => $despacho['mensaje'],
            'intentos' => 1,
            'medio' => $despacho['medio'],
            'modo' => $modo,
            'usuario_id' => $usuarioId,
        ]);

        return array_merge($linea, [
            'ok' => $ok,
            'mensaje' => $despacho['mensaje'],
            'estado' => $estado,
            'pdf_path' => $pdfPath,
            'incluir_en_pdf_sesion' => (bool) ($linea['incluir_en_pdf_sesion'] ?? false),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $resultados
     * @return array<string, mixed>
     */
    private function payloadEjecucion(array $sesion, array $resultados, ?string $pdfSesion): array
    {
        return [
            'origen_tipo' => $sesion['origen_tipo'] ?? null,
            'origen_id' => $sesion['origen_id'] ?? null,
            'resultados' => $resultados,
            'pdf_sesion' => $pdfSesion,
            'ok' => collect($resultados)->contains(
                fn ($r) => ! empty($r['ok']) || ($r['estado'] ?? '') === ComprobanteImpresionLog::ESTADO_PENDIENTE
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $linea
     * @return array<string, mixed>
     */
    private function resultadoPendiente(array $linea, string $mensaje, string $medio): array
    {
        return array_merge($linea, [
            'ok' => true,
            'mensaje' => $mensaje,
            'estado' => ComprobanteImpresionLog::ESTADO_PENDIENTE,
            'pdf_path' => null,
            'incluir_en_pdf_sesion' => $medio !== ComprobanteImpresionLog::MEDIO_ARCHIVO
                && $medio !== ComprobanteImpresionLog::MEDIO_MAIL
                && (bool) ($linea['incluir_en_pdf_sesion'] ?? false),
            'es_nas' => $medio === ComprobanteImpresionLog::MEDIO_ARCHIVO,
            'es_mail' => $medio === ComprobanteImpresionLog::MEDIO_MAIL,
        ]);
    }

    /**
     * PDF de papel para Acrobat. Siempre se regenera: descripciones, leyendas
     * y plantilla pueden haber cambiado sin tocar venta.updated_at.
     *
     * @param  list<int>|null  $soloPackIdxs
     */
    public function asegurarPdfSesionPapel(array $sesion, ?array $soloPackIdxs = null): ?string
    {
        $this->ampliarLimitePdfLote();

        if ($this->esLoteReparto($sesion)) {
            $expandida = $this->expandirPackLote($sesion, $soloPackIdxs);
            unset($expandida['lote_venta_ids'], $expandida['lote_pedido_ids']);

            return $this->asegurarPdfSesionPapel($expandida, null);
        }

        $pack = $sesion['pack'] ?? [];
        $partes = ComprobanteImpresionPackSupport::idxsPapelYNas($pack, $soloPackIdxs, false);
        $idxsPapel = $partes['papel'];
        if ($idxsPapel === []) {
            return null;
        }

        $pdfsLote = $this->generarPdfsLoteFactura($sesion, $idxsPapel);
        $rutas = [];
        $errores = [];
        foreach ($idxsPapel as $idx) {
            $linea = $pack[$idx] ?? [];
            $path = $pdfsLote[$idx] ?? null;
            if (! is_string($path) || ! is_file($path)) {
                try {
                    $path = $this->generarPdf(
                        (string) ($linea['formulario'] ?? ''),
                        (int) ($linea['documento_id'] ?? 0),
                        (string) ($linea['leyenda'] ?? 'ORIGINAL'),
                        $linea
                    );
                } catch (\Throwable $e) {
                    try {
                        report($e);
                    } catch (\Throwable) {
                        // Evitar que un fallo de logging tape el error real del PDF.
                    }
                    $etiqueta = trim((string) ($linea['leyenda'] ?? '').' '.($linea['copia_codigo'] ?? ''));
                    $errores[] = ($etiqueta !== '' ? $etiqueta : 'copia '.$idx).': '.$e->getMessage();
                    continue;
                }
            }
            if (is_string($path) && is_file($path) && ComprobanteImpresionPackSupport::vaAlPdfSesion($linea + ['incluir_en_pdf_sesion' => $linea['incluir_en_pdf_sesion'] ?? true])) {
                $rutas[] = $path;
            }
        }

        if ($rutas === [] && $errores !== []) {
            throw new \RuntimeException(implode(' | ', $errores));
        }

        return $this->fusionar($rutas, $sesion, $idxsPapel);
    }

    /**
     * @param  list<int>|null  $idxsPapel
     */
    public function rutaPdfSesionEstable(array $sesion, ?array $idxsPapel = null): string
    {
        $dir = storage_path('pdf/impresion_sesion');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $marca = 'ultimo';
        if ($idxsPapel !== null) {
            $norm = array_values(array_unique(array_map('intval', $idxsPapel)));
            sort($norm);
            $marca = 'idx-'.implode('-', $norm);
        }

        return sprintf(
            '%s/sesion-%s-%d-%s.pdf',
            $dir,
            strtolower((string) ($sesion['origen_tipo'] ?? 'doc')),
            (int) ($sesion['origen_id'] ?? 0),
            $marca
        );
    }

    public function dispararAlGrabarVenta(int $ventaId): void
    {
        if ($ventaId <= 0) {
            return;
        }

        $venta = Venta::query()->with(['puntoventas', 'gastronomiaEmision', 'estacionamientoEmision'])->find($ventaId);
        if (! $venta) {
            return;
        }
        if ($venta->gastronomiaEmision || $venta->estacionamientoEmision) {
            return;
        }

        $sesion = $this->armarDesdeVenta($venta, 'OPERATIVO');
        $programa = $sesion['programa'] ?? null;
        if (! $programa || empty($programa['permite_disparo_al_grabar'])) {
            return;
        }

        $usuarioId = Auth::id();
        if (! $usuarioId) {
            return;
        }

        if (! $this->usuarioDisparaAlGrabar($usuarioId)) {
            return;
        }

        $this->ejecutar($sesion);
    }

    /**
     * @param  array<string, mixed>  $linea
     * @return array<string, mixed>
     */
    public function reintentarLog(ComprobanteImpresionLog $log): array
    {
        $linea = [
            'formulario' => $log->formulario,
            'copia_codigo' => $log->copia_codigo,
            'leyenda' => $log->copia_leyenda,
            'salida_id' => $log->salida_id,
            'destino_path' => $log->destino_path,
            'incluir_en_pdf_sesion' => false,
            'documento_id' => $log->documento_id,
            'documento_tipo' => $log->documento_tipo,
            'medio' => $log->medio,
        ];
        $resultado = $this->ejecutarLinea($linea, $log->modo ?: 'OPERATIVO', $log->usuario_id, $log);

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $contexto
     * @param  array<string, array{id: int, codigo: string, fecha: string}>  $docs
     * @return list<array<string, mixed>>
     */
    private function packDesdeContexto(
        array $contexto,
        array $docs,
        string $modo,
        ?string $soloFormulario,
        bool $completarDesdeDefault = false
    ): array {
        $programa = $contexto['programa'] ?? null;
        if (! $programa) {
            return [];
        }

        $pack = ComprobanteImpresionResolverSupport::pack(
            $programa,
            $docs,
            $modo,
            $soloFormulario,
            $modo === 'CONSULTA'
        );
        $empresaId = (int) ($contexto['empresa_id'] ?? 0);
        if ($empresaId <= 0 && $programa && $programa->empresa_id) {
            $empresaId = (int) $programa->empresa_id;
        }

        $pack = ComprobanteImpresionResolverSupport::anexarEnvioAlPack(
            $pack,
            $empresaId > 0 ? $empresaId : null,
            $docs,
            $soloFormulario,
            $modo === 'CONSULTA'
        );

        // Remito/pedido: completar formularios ausentes del programa con DEFAULT.
        // Facturar: no (programa solo-FACTURA de INC/CINAMIG no debe sumar remito/pedido).
        return ComprobanteImpresionResolverSupport::anexarFormulariosFaltantesDesdeDefault(
            $pack,
            $empresaId > 0 ? $empresaId : null,
            $docs,
            $soloFormulario,
            $modo === 'CONSULTA',
            $completarDesdeDefault
        );
    }

    /**
     * @param  array<string, mixed>  $contexto
     * @param  list<array<string, mixed>>  $pack
     * @param  array<string, array{id: int, codigo: string, fecha: string}>  $docs
     * @return array<string, mixed>
     */
    private function payload(
        array $contexto,
        array $pack,
        string $origenTipo,
        int $origenId,
        string $modo,
        ?string $soloFormulario,
        array $docs
    ): array {
        $programa = $contexto['programa'] ?? null;
        $pack = $this->aplicarImpresoraUsuarioAlPack($pack);
        $impresoraUsuario = $this->resumenImpresoraUsuario();

        return [
            'origen_tipo' => $origenTipo,
            'origen_id' => $origenId,
            'modo' => $modo,
            'solo_formulario' => $soloFormulario,
            'motivo' => $contexto['motivo'] ?? '',
            'empresa_id' => $contexto['empresa_id'] ?? null,
            'transporte_id' => $contexto['transporte_id'] ?? null,
            'provincia_entrega_id' => $contexto['provincia_entrega_id'] ?? null,
            'vendedor_id' => $contexto['vendedor_id'] ?? null,
            'cliente_id' => $contexto['cliente_id'] ?? null,
            'programa' => $programa ? [
                'id' => $programa->id,
                'codigo' => $programa->codigo,
                'nombre' => $programa->nombre,
                'permite_disparo_al_grabar' => (bool) $programa->permite_disparo_al_grabar,
                'enviar_automatico_al_facturar' => (bool) $programa->enviar_automatico_al_facturar,
            ] : null,
            'pack' => $pack,
            'documentos' => $docs,
            'tiene_venta' => isset($docs[ComprobanteImpresionFormulario::FACTURA]),
            'impresora_usuario' => $impresoraUsuario,
            'faltante_impresora_papel' => $this->packFaltaImpresoraPapel($pack),
        ];
    }

    /**
     * @return array<string, array{id: int, codigo: string, fecha: string, nombre?: string, cuit?: string}>
     */
    private function documentosDesdeVenta(Venta $venta): array
    {
        $venta->loadMissing(['clientes', 'remitos.clientes', 'pedidos.clientes']);
        $nombreFactura = trim((string) ($venta->nombre ?? ''));
        if ($nombreFactura === '') {
            $nombreFactura = trim((string) (optional($venta->clientes)->nombre ?? ''));
        }
        $cuit = $this->cuitDesdeCliente(optional($venta->clientes));

        $docs = [
            ComprobanteImpresionFormulario::FACTURA => [
                'id' => (int) $venta->id,
                'codigo' => (string) $venta->codigo,
                'fecha' => $this->fechaYmd($venta->fecha),
                'nombre' => $nombreFactura,
                'cuit' => $cuit,
            ],
        ];
        if ($venta->remito_id) {
            $remito = $venta->relationLoaded('remitos') ? $venta->remitos : Remito::query()->with('clientes')->find($venta->remito_id);
            if ($remito) {
                $docs[ComprobanteImpresionFormulario::REMITO] = [
                    'id' => (int) $remito->id,
                    'codigo' => (string) ($remito->codigo ?: $remito->id),
                    'fecha' => $this->fechaYmd($remito->fecha),
                    'nombre' => trim((string) (optional($remito->clientes)->nombre ?? '')) ?: $nombreFactura,
                    'cuit' => $this->cuitDesdeCliente(optional($remito->clientes)) ?: $cuit,
                ];
            }
        } elseif ((int) ($venta->numeroremito ?? 0) > 0) {
            // Ferli / Anita: remito numerado en la venta sin fila en remito.
            $docs[ComprobanteImpresionFormulario::REMITO] = [
                'id' => (int) $venta->id,
                'codigo' => trim((string) (
                    $venta->puntoventaremito?->codigo
                    ?? ''
                )).'-'.str_pad((string) (int) $venta->numeroremito, 8, '0', STR_PAD_LEFT),
                'fecha' => $this->fechaYmd($venta->fecha),
                'nombre' => $nombreFactura,
                'cuit' => $cuit,
                'venta_id_directa' => (int) $venta->id,
            ];
        }
        if ($venta->pedido_id) {
            $pedido = $venta->relationLoaded('pedidos') ? $venta->pedidos : Pedido::query()->with('clientes')->find($venta->pedido_id);
            if ($pedido) {
                $docs[ComprobanteImpresionFormulario::PEDIDO] = [
                    'id' => (int) $pedido->id,
                    'codigo' => (string) ($pedido->codigo ?: $pedido->id),
                    'fecha' => $this->fechaYmd($pedido->fecha),
                    'nombre' => trim((string) (optional($pedido->clientes)->nombre ?? '')) ?: $nombreFactura,
                    'cuit' => $this->cuitDesdeCliente(optional($pedido->clientes)) ?: $cuit,
                ];
            }
        }

        // ENVÍO: hay remito. La copia entra al pack si algún programa de la empresa la tiene cargada.
        if (isset($docs[ComprobanteImpresionFormulario::REMITO])) {
            $docs[ComprobanteImpresionFormulario::ENVIO] = [
                'id' => (int) $venta->id,
                'codigo' => 'ENV-'.(string) $venta->codigo,
                'fecha' => $this->fechaYmd($venta->fecha),
                'nombre' => $nombreFactura,
                'cuit' => $cuit,
                'venta_id_directa' => (int) $venta->id,
            ];
        }

        return $docs;
    }

    /**
     * @return array<string, array{id: int, codigo: string, fecha: string, nombre?: string, cuit?: string}>
     */
    private function documentosDesdePedido(Pedido $pedido, bool $packCompleto): array
    {
        $pedido->loadMissing(['clientes']);
        $nombre = trim((string) (optional($pedido->clientes)->nombre ?? ''));
        $cuit = $this->cuitDesdeCliente(optional($pedido->clientes));
        $docs = [
            ComprobanteImpresionFormulario::PEDIDO => [
                'id' => (int) $pedido->id,
                'codigo' => (string) ($pedido->codigo ?: $pedido->id),
                'fecha' => $this->fechaYmd($pedido->fecha),
                'nombre' => $nombre,
                'cuit' => $cuit,
            ],
        ];
        if (! $packCompleto) {
            return $docs;
        }
        $ventas = Venta::query()->where('pedido_id', $pedido->id)->orderByDesc('id')->get();
        $ventaVisible = PedidoFacturaAnitaArchivosSupport::ventasVisiblesEnPedido($ventas)->first();
        if ($ventaVisible) {
            return array_merge($this->documentosDesdeVenta($ventaVisible), $docs);
        }
        $remito = Remito::query()->with('clientes')->where('pedido_id', $pedido->id)->orderByDesc('id')->first();
        if ($remito) {
            $docs[ComprobanteImpresionFormulario::REMITO] = [
                'id' => (int) $remito->id,
                'codigo' => (string) ($remito->codigo ?: $remito->id),
                'fecha' => $this->fechaYmd($remito->fecha),
                'nombre' => trim((string) (optional($remito->clientes)->nombre ?? '')) ?: $nombre,
                'cuit' => $this->cuitDesdeCliente(optional($remito->clientes)) ?: $cuit,
            ];
        }

        return $docs;
    }

    /**
     * @return array<string, array{id: int, codigo: string, fecha: string, nombre?: string, cuit?: string}>
     */
    private function documentosDesdeRemito(Remito $remito, bool $packCompleto): array
    {
        $remito->loadMissing(['clientes']);
        $nombre = trim((string) (optional($remito->clientes)->nombre ?? ''));
        $cuit = $this->cuitDesdeCliente(optional($remito->clientes));
        $docs = [
            ComprobanteImpresionFormulario::REMITO => [
                'id' => (int) $remito->id,
                'codigo' => (string) ($remito->codigo ?: $remito->id),
                'fecha' => $this->fechaYmd($remito->fecha),
                'nombre' => $nombre,
                'cuit' => $cuit,
            ],
        ];
        if (! $packCompleto) {
            return $docs;
        }
        $venta = $this->ventaOperativaDeRemito($remito);
        if ($venta) {
            $docs = array_merge($this->documentosDesdeVenta($venta), $docs);
        } elseif ($remito->pedido_id) {
            $pedido = Pedido::query()->with('clientes')->find($remito->pedido_id);
            if ($pedido) {
                $docs[ComprobanteImpresionFormulario::PEDIDO] = [
                    'id' => (int) $pedido->id,
                    'codigo' => (string) ($pedido->codigo ?: $pedido->id),
                    'fecha' => $this->fechaYmd($pedido->fecha),
                    'nombre' => trim((string) (optional($pedido->clientes)->nombre ?? '')) ?: $nombre,
                    'cuit' => $this->cuitDesdeCliente(optional($pedido->clientes)) ?: $cuit,
                ];
            }
        }

        return $docs;
    }

    private function cuitDesdeCliente(mixed $cliente): string
    {
        if ($cliente === null) {
            return '';
        }

        return trim((string) ($cliente->numerodocumento ?? ''));
    }

    private function ventaOperativaDeRemito(Remito $remito): ?Venta
    {
        $venta = $remito->venta_id
            ? Venta::query()->find($remito->venta_id)
            : Venta::query()->where('remito_id', $remito->id)->orderByDesc('id')->first();
        if (! $venta || ! PedidoFacturaAnitaArchivosSupport::esVentaVisible($venta)) {
            return null;
        }

        return $venta;
    }

    /**
     * @param  array<string, mixed>  $linea
     * @return array<string, mixed>
     */
    private function ejecutarLinea(array $linea, string $modo, ?int $usuarioId, ?ComprobanteImpresionLog $logExistente = null, ?string $pdfPrevio = null): array
    {
        if (ComprobanteImpresionPackSupport::esMail($linea)) {
            return $this->ejecutarLineaMail($linea, $modo, $usuarioId, $logExistente);
        }

        $formulario = (string) ($linea['formulario'] ?? '');
        $documentoId = (int) ($linea['documento_id'] ?? 0);
        $leyenda = (string) ($linea['leyenda'] ?? 'ORIGINAL');
        $pdfPath = null;
        $errorPdf = null;

        try {
            $pdfPath = ($pdfPrevio && is_file($pdfPrevio))
                ? $pdfPrevio
                : $this->generarPdf($formulario, $documentoId, $leyenda, $linea);
        } catch (\Throwable $e) {
            $errorPdf = $e->getMessage();
        }

        $salida = $this->resolverSalida($linea);
        $destino = $linea['destino_path'] ?? null;
        $medio = (string) ($linea['medio'] ?? 'IMPRESORA');
        $estado = ComprobanteImpresionLog::ESTADO_ERROR;
        $mensaje = $errorPdf ?? 'Sin PDF';
        $ok = false;

        if ($pdfPath && is_file($pdfPath)) {
            if ($salida) {
                $metaNas = ! empty($destino) ? [
                    'cuit' => $linea['documento_cuit'] ?? null,
                    'codigo' => $linea['documento_codigo'] ?? null,
                    'fecha' => $linea['documento_fecha'] ?? null,
                    'nombre' => $linea['documento_nombre'] ?? null,
                    'formulario' => $formulario,
                ] : null;
                $despacho = ComprobanteImpresionDespachoSupport::despachar($pdfPath, $salida, $destino, $metaNas);
                $ok = $despacho['ok'];
                $mensaje = $despacho['mensaje'];
                $medio = $despacho['medio'];
                $estado = $ok
                    ? ComprobanteImpresionLog::ESTADO_OK
                    : ($medio === ComprobanteImpresionLog::MEDIO_ARCHIVO
                        ? ComprobanteImpresionLog::ESTADO_PENDIENTE
                        : ComprobanteImpresionLog::ESTADO_ERROR);
            } else {
                $ok = true;
                $mensaje = 'PDF generado (sin salida: no se imprimió ni archivó)';
                $estado = ComprobanteImpresionLog::ESTADO_OK;
            }
        }

        $payloadLog = [
            'documento_tipo' => $linea['documento_tipo'] ?? $formulario,
            'documento_id' => $documentoId,
            'formulario' => $formulario,
            'copia_codigo' => (string) ($linea['copia_codigo'] ?? ''),
            'copia_leyenda' => $leyenda,
            'salida_id' => $salida?->id,
            'destino_path' => $destino,
            'estado' => $estado,
            'mensaje' => $mensaje,
            'intentos' => $logExistente ? ((int) $logExistente->intentos + 1) : 1,
            'medio' => $medio,
            'modo' => $modo,
            'usuario_id' => $usuarioId,
        ];

        if ($logExistente) {
            $logExistente->update($payloadLog);
        } else {
            ComprobanteImpresionLog::query()->create($payloadLog);
        }

        return array_merge($linea, [
            'ok' => $ok,
            'mensaje' => $mensaje,
            'estado' => $estado,
            'pdf_path' => $pdfPath,
            'incluir_en_pdf_sesion' => (bool) ($linea['incluir_en_pdf_sesion'] ?? false),
        ]);
    }

    /**
     * @param  array<string, mixed>  $linea
     * @return array<string, mixed>
     */
    private function ejecutarLineaMail(array $linea, string $modo, ?int $usuarioId, ?ComprobanteImpresionLog $logExistente = null): array
    {
        $formulario = (string) ($linea['formulario'] ?? '');
        $documentoId = (int) ($linea['documento_id'] ?? 0);
        $leyenda = (string) ($linea['leyenda'] ?? 'MAIL');
        $salida = $this->resolverSalida($linea);
        $medio = ComprobanteImpresionLog::MEDIO_MAIL;
        $ok = false;
        $mensaje = 'Formulario no soporta envío por mail';
        $destino = null;

        if ($formulario === ComprobanteImpresionFormulario::FACTURA && $documentoId > 0) {
            $envio = app(FacturaMailEnvioService::class)->enviarDesdeProgramaImpresion($documentoId);
            $ok = (bool) ($envio['ok'] ?? false);
            $mensaje = (string) ($envio['mensaje'] ?? 'Error al enviar mail');
            $destino = isset($envio['destinatarios']) && is_array($envio['destinatarios'])
                ? implode(', ', $envio['destinatarios'])
                : null;
        } elseif ($formulario !== ComprobanteImpresionFormulario::FACTURA) {
            $mensaje = 'La copia Mail solo aplica a factura';
        } else {
            $mensaje = 'Sin documento de factura para enviar por mail';
        }

        $estado = $ok
            ? ComprobanteImpresionLog::ESTADO_OK
            : ComprobanteImpresionLog::ESTADO_PENDIENTE;

        $payloadLog = [
            'documento_tipo' => $linea['documento_tipo'] ?? $formulario,
            'documento_id' => $documentoId,
            'formulario' => $formulario,
            'copia_codigo' => (string) ($linea['copia_codigo'] ?? 'MAIL'),
            'copia_leyenda' => $leyenda,
            'salida_id' => $salida?->id,
            'destino_path' => $destino,
            'estado' => $estado,
            'mensaje' => $mensaje,
            'intentos' => $logExistente ? ((int) $logExistente->intentos + 1) : 1,
            'medio' => $medio,
            'modo' => $modo,
            'usuario_id' => $usuarioId,
        ];

        if ($logExistente) {
            $logExistente->update($payloadLog);
        } else {
            ComprobanteImpresionLog::query()->create($payloadLog);
        }

        return array_merge($linea, [
            'ok' => $ok,
            'mensaje' => $mensaje,
            'estado' => $estado,
            'pdf_path' => null,
            'incluir_en_pdf_sesion' => false,
            'es_mail' => true,
            'destino_path' => $destino,
        ]);
    }

    /**
     * Una factura (varias copias) sale de un solo contexto: el QR y DomPDF no se rehacen por copia.
     * Un reparto agrupa por venta; si no, cada copia volvía a armar el comprobante y PHP cortaba a los 30 s.
     *
     * @param  array<string, mixed>  $sesion
     * @param  list<int>|null  $soloPackIdxs
     * @return array<int, string>
     */
    private function generarPdfsLoteFactura(array $sesion, ?array $soloPackIdxs = null): array
    {
        $ventaSesion = (int) (($sesion['documentos'][ComprobanteImpresionFormulario::FACTURA]['id'] ?? 0)
            ?: (($sesion['origen_tipo'] ?? '') === 'FACTURA' ? ($sesion['origen_id'] ?? 0) : 0));

        $porVenta = [];
        foreach ($sesion['pack'] ?? [] as $idx => $linea) {
            if ($soloPackIdxs !== null && ! in_array((int) $idx, $soloPackIdxs, true)) {
                continue;
            }
            $formulario = (string) ($linea['formulario'] ?? '');
            $ventaId = 0;
            $trabajo = null;
            if ($formulario === ComprobanteImpresionFormulario::FACTURA) {
                $ventaId = (int) ($linea['documento_id'] ?? 0);
                if ($ventaId <= 0) {
                    $ventaId = $ventaSesion;
                }
                $trabajo = [
                    'leyenda' => (string) ($linea['leyenda'] ?? 'ORIGINAL'),
                    'omitir_remito' => true,
                    'solo_remito' => false,
                ];
            } elseif ($formulario === ComprobanteImpresionFormulario::REMITO) {
                $ventaId = (int) ($linea['venta_id_directa'] ?? 0);
                if ($ventaId <= 0) {
                    $ventaId = $this->ventaIdDeRemito((int) ($linea['documento_id'] ?? 0));
                }
                if ($ventaId > 0) {
                    $trabajo = [
                        'leyenda' => (string) ($linea['leyenda'] ?? 'ORIGINAL'),
                        'omitir_remito' => false,
                        'solo_remito' => true,
                    ];
                }
            }
            if ($ventaId <= 0 || $trabajo === null) {
                continue;
            }
            $porVenta[$ventaId][(int) $idx] = $trabajo;
        }
        if ($porVenta === []) {
            return [];
        }

        $rutas = [];
        foreach ($porVenta as $ventaId => $trabajos) {
            try {
                $ctx = $this->facturacionService->prepararContextoPdfFactura((int) $ventaId);
                foreach ($this->facturacionService->renderPdfFacturaLote($ctx, $trabajos) as $idx => $ruta) {
                    $rutas[$idx] = $ruta;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $rutas;
    }

    private function ampliarLimitePdfLote(): void
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');
    }

    private function ventaIdDeRemito(int $remitoId): int
    {
        if ($remitoId <= 0) {
            return 0;
        }
        $ventaId = (int) (Venta::query()->where('remito_id', $remitoId)->value('id') ?? 0);
        if ($ventaId <= 0) {
            $ventaId = (int) (Remito::query()->whereKey($remitoId)->value('venta_id') ?? 0);
        }
        if ($ventaId <= 0 || ! PedidoFacturaAnitaArchivosSupport::esVentaIdVisible($ventaId)) {
            return 0;
        }

        return $ventaId;
    }

    /**
     * @param  array<string, mixed>  $linea
     */
    private function generarPdf(string $formulario, int $documentoId, string $leyenda, array $linea = []): string
    {
        return match ($formulario) {
            ComprobanteImpresionFormulario::FACTURA => $this->facturacionService->generarPdfFacturaArchivo(
                $documentoId,
                $leyenda,
                true
            ),
            ComprobanteImpresionFormulario::PEDIDO => tap(
                $this->pedidoService->generarPdfPedidoArchivo($documentoId),
                static function (string $ruta) {
                    if ($ruta === '') {
                        throw new \RuntimeException('Pedido no encontrado');
                    }
                }
            ),
            ComprobanteImpresionFormulario::REMITO => $this->generarPdfRemito($documentoId, $leyenda, $linea),
            ComprobanteImpresionFormulario::ENVIO => app(EnvioComprobantePdfService::class)->generarPdfDesdeVenta(
                (int) ($linea['venta_id_directa'] ?? $documentoId)
            ),
            ComprobanteImpresionFormulario::COT => $this->cotConstanciaPdfService->generarPdf(
                $documentoId,
                isset($linea['remito_envio_id']) ? ((int) $linea['remito_envio_id'] ?: null) : null
            ),
            default => throw new \RuntimeException('Formulario no implementado: '.$formulario),
        };
    }

    private function resolverSalida(array $linea): ?Salida
    {
        $salidaId = (int) ($linea['salida_id'] ?? 0);
        if ($salidaId > 0) {
            return Salida::query()->find($salidaId);
        }

        $usuarioId = Auth::id() ? (int) Auth::id() : null;

        return $this->salidaUsuarioParaFormulario((string) ($linea['formulario'] ?? ''), $usuarioId);
    }

    /**
     * @param  list<array<string, mixed>>  $pack
     * @return list<array<string, mixed>>
     */
    private function aplicarImpresoraUsuarioAlPack(array $pack): array
    {
        $usuarioId = Auth::id() ? (int) Auth::id() : null;
        foreach ($pack as $i => $linea) {
            $esNas = ComprobanteImpresionPackSupport::esNas($linea);
            $esMail = ComprobanteImpresionPackSupport::esMail($linea);
            $pack[$i]['es_nas'] = $esNas;
            $pack[$i]['es_mail'] = $esMail;
            if ($esNas || $esMail) {
                $pack[$i]['incluir_en_pdf_sesion'] = false;
            }
            $hereda = ComprobanteImpresionSalidaUsuarioSupport::heredaImpresoraUsuario($linea);
            $pack[$i]['hereda_usuario'] = $hereda;
            if (! $hereda) {
                $pack[$i]['salida_usuario_ok'] = true;
                continue;
            }
            $salida = $this->salidaUsuarioParaFormulario((string) ($linea['formulario'] ?? ''), $usuarioId);
            $pack[$i]['salida_nombre'] = $salida?->nombre ?? 'Sin impresora seteada';
            $pack[$i]['salida_usuario_ok'] = $salida !== null;
        }

        return $pack;
    }

    /**
     * @return array{programa: string, salida_id: int|null, nombre: ?string, ubicacion: string, disparar_al_grabar: bool}
     */
    private function resumenImpresoraUsuario(): array
    {
        $usuarioId = Auth::id() ? (int) Auth::id() : null;
        $seteo = $this->seteoUsuarioComprobantes($usuarioId);
        $salida = $seteo?->salidas;

        return [
            'programa' => ComprobanteImpresionSalidaUsuarioSupport::programaUnificado(),
            'salida_id' => $salida?->id ? (int) $salida->id : null,
            'nombre' => $salida?->nombre,
            'ubicacion' => trim((string) ($salida?->ubicacion ?? '')),
            'disparar_al_grabar' => $this->usuarioDisparaAlGrabar($usuarioId),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $pack
     */
    private function packFaltaImpresoraPapel(array $pack): bool
    {
        foreach ($pack as $linea) {
            if (! empty($linea['hereda_usuario']) && empty($linea['salida_usuario_ok'])) {
                return true;
            }
        }

        return false;
    }

    private function salidaUsuarioParaFormulario(string $formulario, ?int $usuarioId): ?Salida
    {
        $seteo = $this->seteoUsuarioComprobantes($usuarioId, $formulario);

        return $seteo?->salidas;
    }

    private function seteoUsuarioComprobantes(?int $usuarioId, ?string $formulario = null): mixed
    {
        if (! $usuarioId) {
            return null;
        }

        foreach (ComprobanteImpresionSalidaUsuarioSupport::programasBusqueda($formulario) as $programa) {
            $seteo = $this->seteosalidaRepository->buscaSeteo($usuarioId, $programa);
            if ($seteo?->salidas
                && SalidaImpresionFallbackSupport::comandoPdfCompatible($seteo->salidas)
            ) {
                return $seteo;
            }
        }

        $fallback = $this->seteosalidaRepository->buscaSeteo(
            $usuarioId,
            ComprobanteImpresionSalidaUsuarioSupport::programaUnificado()
        );
        if ($fallback?->salidas
            && SalidaImpresionFallbackSupport::comandoPdfCompatible($fallback->salidas)
        ) {
            return $fallback;
        }

        return null;
    }

    private function usuarioDisparaAlGrabar(?int $usuarioId): bool
    {
        return ComprobanteImpresionSalidaUsuarioSupport::disparaAlGrabar($usuarioId);
    }

    /**
     * @param  list<int>|null  $idxs
     * @param  array<int, mixed>  $pack
     * @return list<int>|null
     */
    private function normalizarPackIdxs(?array $idxs, array $pack): ?array
    {
        if ($idxs === null) {
            return null;
        }
        $normalizados = array_values(array_unique(array_map('intval', $idxs)));
        if ($normalizados === []) {
            throw new \InvalidArgumentException('Elegí al menos una copia para imprimir.');
        }
        foreach ($normalizados as $idx) {
            if (! array_key_exists($idx, $pack)) {
                throw new \InvalidArgumentException('La copia elegida no está en la ruta de impresión.');
            }
        }

        return $normalizados;
    }

    /**
     * @param  list<string>  $rutas
     * @param  array<string, mixed>  $sesion
     * @param  list<int>|null  $idxsPapel
     */
    private function fusionar(array $rutas, array $sesion, ?array $idxsPapel = null): ?string
    {
        $rutas = array_values(array_filter($rutas, fn ($r) => is_string($r) && is_file($r)));
        if ($rutas === []) {
            return null;
        }

        $destino = $this->rutaPdfSesionEstable($sesion, $idxsPapel);
        $dir = dirname($destino);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return $rutas[0];
        }

        $rutas = array_values(array_unique($rutas));
        if (count($rutas) === 1) {
            copy($rutas[0], $destino);

            return $destino;
        }

        $temporales = [];
        try {
            $merger = new PDFMerger;
            foreach ($rutas as $i => $ruta) {
                $tmp = $dir.'/src-'.$i.'-'.basename($ruta);
                if ($tmp !== $ruta) {
                    copy($ruta, $tmp);
                    $temporales[] = $tmp;
                    $ruta = $tmp;
                }
                $merger->addPDF($ruta, 'all', $this->orientacionPdf($ruta));
            }
            $merger->merge('file', $destino);
        } catch (\Throwable $e) {
            report($e);
            copy($rutas[0], $destino);
        } finally {
            foreach ($temporales as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        return is_file($destino) ? $destino : $rutas[0];
    }

    private function generarPdfRemito(int $documentoId, string $leyenda, array $linea = []): string
    {
        $ventaId = (int) ($linea['venta_id_directa'] ?? 0);
        if ($ventaId <= 0) {
            $ventaId = $this->ventaIdDeRemito($documentoId);
        }
        if ($ventaId > 0) {
            return $this->facturacionService->generarPdfFacturaArchivo($ventaId, $leyenda, false, true);
        }

        return $this->remitoService->generarPdfRemitoArchivo($documentoId, $leyenda);
    }

    private function orientacionPdf(string $ruta): string
    {
        try {
            $fpdi = new \setasign\Fpdi\Fpdi;
            $fpdi->setSourceFile($ruta);
            $template = $fpdi->importPage(1);
            $size = $fpdi->getTemplateSize($template);
            $ancho = (float) ($size['width'] ?? $size['w'] ?? 0);
            $alto = (float) ($size['height'] ?? $size['h'] ?? 0);

            return $ancho > $alto ? 'horizontal' : 'vertical';
        } catch (\Throwable $e) {
            return str_contains($ruta, '/remito/')
                ? 'horizontal'
                : 'vertical';
        }
    }

    private function fechaYmd(mixed $fecha): string
    {
        if ($fecha instanceof Carbon) {
            return $fecha->format('Y-m-d');
        }
        $texto = trim((string) $fecha);
        if ($texto === '') {
            return date('Y-m-d');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $texto)) {
            return substr($texto, 0, 10);
        }
        try {
            return Carbon::parse($texto)->format('Y-m-d');
        } catch (\Throwable $e) {
            return date('Y-m-d');
        }
    }
}
