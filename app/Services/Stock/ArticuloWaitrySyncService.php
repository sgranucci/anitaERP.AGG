<?php

namespace App\Services\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\ArticuloWaitryEnvio;
use App\Services\Ventas\Gastronomia\Waitry\WaitryHttpClient;
use App\Support\Stock\ArticuloWaitryEstadoSupport;
use App\Support\Stock\ArticuloWaitrySupport;
use App\Support\Ventas\GastronomiaSkuCatalogoSupport;
use App\Support\Ventas\Waitry\WaitryArticuloMenuPayloadSupport;
use App\Support\Ventas\Waitry\WaitryMenuSkuConsultaSupport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

final class ArticuloWaitrySyncService
{
    /**
     * Catálogo de artículos en cada place Waitry (Avellaneda, Kandiko, Rebisco).
     * La réplica automática desde Avellaneda no alcanza: el push de Kandiko/Rebisco
     * devolvía "items not added" con el alta solo en 11782.
     *
     * @see docs/waitry (placeId 11782 = BONUS Avellaneda / BSA)
     */

    /** @var array<int, string> */
    private const NOMBRES_SALA = [
        1 => 'Avellaneda',
        2 => 'Kandiko',
        3 => 'Rebisco',
    ];

    /** @var array<int, array<string, true>|null> */
    private array $skusMenuPorPlace = [];

    public function __construct(
        private readonly WaitryHttpClient $httpClient,
    ) {}

    /**
     * @return array{sku:string,descripcion:string,marcas:array{preparar:bool},salas:list<array<string,mixed>>,puede_enviar:bool}
     */
    public function panel(?Articulo $articulo, bool $puedeActualizar): array
    {
        $sku = trim((string) ($articulo->sku ?? ''));
        $id = (int) ($articulo->id ?? 0);

        return [
            'sku' => $sku,
            'descripcion' => trim((string) ($articulo->descripcion ?? '')),
            'marcas' => ArticuloWaitrySupport::marcasDe($articulo),
            'salas' => $this->salasConEstado($id),
            'puede_enviar' => $id > 0 && $puedeActualizar && GastronomiaSkuCatalogoSupport::skuPermitido($sku),
        ];
    }

    /**
     * Alta de catálogo si el SKU todavía no está vigente en Waitry.
     * No reenvía si el último estado exitoso ya es alta.
     *
     * @return array{ok:bool,mensaje:string}
     */
    public function asegurarAltaCatalogo(Articulo $articulo): array
    {
        $sku = mb_strtoupper(trim((string) $articulo->sku), 'UTF-8');
        if (! GastronomiaSkuCatalogoSupport::skuPermitido($sku)) {
            return ['ok' => true, 'mensaje' => 'SKU fuera del catálogo Waitry.'];
        }

        $faltan = [];
        foreach ($this->salas() as $sala) {
            $decision = $this->decisionSala((int) $articulo->id, (int) $sala['empresa_id']);
            if (($decision['vigente'] ?? null) !== ArticuloWaitryEnvio::ALTA) {
                $faltan[] = $sala;
            }
        }
        if ($faltan === []) {
            return ['ok' => true, 'mensaje' => 'Ya está en Waitry.'];
        }

        $resultado = $this->enviarOperacion($articulo, ArticuloWaitryEnvio::ALTA, $faltan);

        return [
            'ok' => (bool) ($resultado['ok'] ?? false),
            'mensaje' => (string) ($resultado['mensaje'] ?? ''),
        ];
    }

    /**
     * Reenvía el alta aunque el ERP ya la tenga vigente. Waitry puede haber
     * rechazado el ítem en esa sala aunque el último envío local figure OK.
     *
     * @return array{ok:bool,mensaje:string}
     */
    public function reenviarAltaCatalogo(Articulo $articulo, ?int $placeId = null): array
    {
        $sku = mb_strtoupper(trim((string) $articulo->sku), 'UTF-8');
        if (! GastronomiaSkuCatalogoSupport::skuPermitido($sku)) {
            return ['ok' => true, 'mensaje' => 'SKU fuera del catálogo Waitry.'];
        }

        $salas = $this->salas();
        if ($placeId !== null && $placeId > 0) {
            $salas = array_values(array_filter(
                $salas,
                static fn (array $sala): bool => (int) $sala['place_id'] === $placeId,
            ));
        }
        if ($salas === []) {
            return ['ok' => false, 'mensaje' => 'No hay place Waitry para reenviar el alta.'];
        }

        $resultado = $this->enviarOperacion($articulo, ArticuloWaitryEnvio::ALTA, $salas);

        return [
            'ok' => (bool) ($resultado['ok'] ?? false),
            'mensaje' => (string) ($resultado['mensaje'] ?? ''),
        ];
    }

    public function altaVigenteEnPlace(int $articuloId, int $placeId): bool
    {
        if ($articuloId <= 0 || $placeId <= 0) {
            return false;
        }

        foreach ($this->salas() as $sala) {
            if ((int) $sala['place_id'] !== $placeId) {
                continue;
            }
            $decision = $this->decisionSala($articuloId, (int) $sala['empresa_id']);

            return ($decision['vigente'] ?? null) === ArticuloWaitryEnvio::ALTA;
        }

        return false;
    }

    /**
     * @return array{ok:bool,mensaje:string,salas:list<array<string,mixed>>}
     */
    public function ejecutar(Articulo $articulo, string $operacion): array
    {
        $sku = mb_strtoupper(trim((string) $articulo->sku), 'UTF-8');
        if (! GastronomiaSkuCatalogoSupport::skuPermitido($sku)) {
            return [
                'ok' => false,
                'mensaje' => 'Este SKU no se envía a Waitry.',
                'salas' => $this->salasConEstado((int) $articulo->id),
            ];
        }

        if (! config('waitry.habilitado', false)) {
            return [
                'ok' => false,
                'mensaje' => 'La integración Waitry está apagada.',
                'salas' => $this->salasConEstado((int) $articulo->id),
            ];
        }

        return $this->enviarOperacion($articulo, $operacion, $this->salas());
    }

    /**
     * @param  list<array{empresa_id:int,place_id:int,nombre:string}>  $salas
     * @return array{ok:bool,mensaje:string,salas:list<array<string,mixed>>}
     */
    private function enviarOperacion(Articulo $articulo, string $operacion, array $salas): array
    {
        $sku = mb_strtoupper(trim((string) $articulo->sku), 'UTF-8');
        $nombre = trim((string) $articulo->descripcion);
        $huboFallo = false;
        $huboEnvio = false;
        $huboConservacion = false;
        $huboAltaNueva = false;

        $preparar = ArticuloWaitrySupport::marcasDe($articulo)['preparar'];

        foreach ($salas as $sala) {
            $decision = $this->decisionSala((int) $articulo->id, (int) $sala['empresa_id']);
            if ($operacion === ArticuloWaitryEnvio::BAJA && ! $decision['puede_baja']) {
                continue;
            }

            $huboEnvio = true;
            $resultado = $this->enviarSala(
                $articulo,
                $sku,
                $nombre,
                $operacion,
                $sala,
                $preparar,
                $decision['vigente'] === ArticuloWaitryEnvio::BAJA
            );
            if (! $resultado['ok']) {
                $huboFallo = true;
            }
            if (! empty($resultado['conservo_categoria'])) {
                $huboConservacion = true;
            }
            if (! empty($resultado['alta_nueva'])) {
                $huboAltaNueva = true;
            }
        }

        $mensaje = match (true) {
            $huboFallo => 'Alguna sala Waitry no pudo completarse. Se puede reintentar.',
            ! $huboEnvio && $operacion === ArticuloWaitryEnvio::ALTA => 'No hay place Waitry configurado.',
            ! $huboEnvio => 'No hay un alta registrada para suspender.',
            $operacion === ArticuloWaitryEnvio::ALTA && $huboConservacion && ! $huboAltaNueva => 'El producto ya está en la carta de Waitry. Se conservó la categoría.',
            $operacion === ArticuloWaitryEnvio::ALTA && $huboConservacion => 'Producto enviado a Waitry. En las salas donde ya estaba se conservó la categoría.',
            $operacion === ArticuloWaitryEnvio::ALTA => 'Producto enviado a las salas Waitry.',
            default => 'Suspensión enviada a las salas Waitry hasta 2040.',
        };

        return [
            'ok' => ! $huboFallo,
            'mensaje' => $mensaje,
            'salas' => $this->salasConEstado((int) $articulo->id),
        ];
    }

    /**
     * @param  array{empresa_id:int,place_id:int,nombre:string}  $sala
     * @return array{ok:bool,conservo_categoria?:bool,alta_nueva?:bool}
     */
    private function enviarSala(
        Articulo $articulo,
        string $sku,
        string $nombre,
        string $operacion,
        array $sala,
        bool $preparar,
        bool $levantarSuspension,
    ): array {
        $conservarCategoria = false;
        if ($operacion === ArticuloWaitryEnvio::ALTA && $preparar) {
            $enCarta = $this->estadoSkuEnCarta($sku, (int) $sala['place_id']);
            if ($enCarta === null) {
                $this->registrarEnvio(
                    $articulo,
                    $sala,
                    $operacion,
                    false,
                    null,
                    'No se pudo leer la carta Waitry. No se reenvió para no pisar la categoría.',
                    ['omitido' => 'get_menu_fallo'],
                    null
                );

                return ['ok' => false];
            }
            $conservarCategoria = $enCarta;
        }

        if ($conservarCategoria) {
            $interpretado = ['ok' => true, 'mensaje' => ''];
            $http = ['http_code' => null, 'data' => ['omitido' => 'sku_ya_en_carta']];
            $payload = ['omitido' => 'sku_ya_en_carta', 'sku' => $sku];
        } else {
            $payload = $operacion === ArticuloWaitryEnvio::ALTA
                ? WaitryArticuloMenuPayloadSupport::alta($sku, $nombre, $preparar)
                : WaitryArticuloMenuPayloadSupport::baja($sku);

            $base = $operacion === ArticuloWaitryEnvio::ALTA
                ? (string) config('waitry.sync_menu_pos_url')
                : (string) config('waitry.sync_items_pos_url');

            $url = $base.'?'.http_build_query(['placeId' => $sala['place_id']]);
            $http = $this->httpClient->postJson($url, $payload, 'articulo_'.$operacion);

            $interpretado = ($http['ok'] ?? false) && is_array($http['data'])
                ? WaitryArticuloMenuPayloadSupport::interpretar($http['data'])
                : ['ok' => false, 'mensaje' => (string) ($http['error'] ?? 'Waitry no respondió.')];
        }

        if ($interpretado['ok'] && $operacion === ArticuloWaitryEnvio::ALTA && $levantarSuspension) {
            $reactivacion = WaitryArticuloMenuPayloadSupport::reactivar($sku);
            $httpClear = $this->httpClient->postJson(
                (string) config('waitry.sync_items_pos_url').'?'.http_build_query(['placeId' => $sala['place_id']]),
                $reactivacion,
                'articulo_reactivar'
            );
            $clear = ($httpClear['ok'] ?? false) && is_array($httpClear['data'])
                ? WaitryArticuloMenuPayloadSupport::interpretar($httpClear['data'])
                : ['ok' => false, 'mensaje' => (string) ($httpClear['error'] ?? 'Waitry no respondió.')];
            $payload = ['alta' => $payload, 'reactivacion' => $reactivacion];
            $http['data'] = ['alta' => $http['data'] ?? null, 'reactivacion' => $httpClear['data'] ?? $httpClear['error'] ?? null];
            $http['http_code'] = $httpClear['http_code'] ?? $http['http_code'] ?? 0;
            if (! $clear['ok']) {
                $interpretado = [
                    'ok' => false,
                    'mensaje' => 'El producto se actualizó pero sigue suspendido: '.$clear['mensaje'],
                ];
            }
        }

        $mensaje = $interpretado['ok']
            ? ($conservarCategoria
                ? 'Ya estaba en la carta. Se conservó la categoría.'
                : ($operacion === ArticuloWaitryEnvio::ALTA ? 'Alta aceptada.' : 'Suspensión aceptada.'))
            : mb_substr((string) $interpretado['mensaje'], 0, 500);

        $this->registrarEnvio(
            $articulo,
            $sala,
            $operacion,
            (bool) $interpretado['ok'],
            (int) ($http['http_code'] ?? 0) ?: null,
            $mensaje,
            $payload,
            $http['data'] ?? $http['error'] ?? null
        );

        Log::info('waitry.articulo.'.$operacion, [
            'articulo_id' => (int) $articulo->id,
            'sku' => $sku,
            'empresa_id' => $sala['empresa_id'],
            'place_id' => $sala['place_id'],
            'conservar_categoria' => $conservarCategoria,
            'ok' => (bool) $interpretado['ok'],
            'http_code' => $http['http_code'] ?? 0,
        ]);

        return [
            'ok' => (bool) $interpretado['ok'],
            'conservo_categoria' => $conservarCategoria && (bool) $interpretado['ok'],
            'alta_nueva' => $operacion === ArticuloWaitryEnvio::ALTA && ! $conservarCategoria && (bool) $interpretado['ok'],
        ];
    }

    /**
     * @param  array{empresa_id:int,place_id:int,nombre:string}  $sala
     */
    private function registrarEnvio(
        Articulo $articulo,
        array $sala,
        string $operacion,
        bool $ok,
        ?int $httpCode,
        string $mensaje,
        mixed $pedido,
        mixed $respuesta,
    ): void {
        ArticuloWaitryEnvio::query()->create([
            'articulo_id' => (int) $articulo->id,
            'empresa_id' => $sala['empresa_id'],
            'place_id' => $sala['place_id'],
            'operacion' => $operacion,
            'ok' => $ok,
            'http_code' => $httpCode,
            'mensaje' => mb_substr($mensaje, 0, 500),
            'pedido_json' => $this->jsonCorto($pedido),
            'respuesta_json' => $this->jsonCorto($respuesta),
            'usuario_id' => Auth::id(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function salasConEstado(int $articuloId): array
    {
        $salas = [];
        foreach ($this->salas() as $sala) {
            $decision = $this->decisionSala($articuloId, (int) $sala['empresa_id']);
            $salas[] = array_merge($sala, $decision);
        }

        return $salas;
    }

    /**
     * @return array{vigente:?string,puede_alta:bool,puede_baja:bool,ultimo_error:?string,estado:string}
     */
    private function decisionSala(int $articuloId, int $empresaId): array
    {
        if ($articuloId <= 0) {
            return ArticuloWaitryEstadoSupport::decidir([]);
        }

        $intentos = ArticuloWaitryEnvio::query()
            ->where('articulo_id', $articuloId)
            ->where('empresa_id', $empresaId)
            ->orderBy('id')
            ->get(['operacion', 'ok', 'mensaje'])
            ->map(static fn (ArticuloWaitryEnvio $row): array => [
                'operacion' => (string) $row->operacion,
                'ok' => (bool) $row->ok,
                'mensaje' => (string) ($row->mensaje ?? ''),
            ])
            ->all();

        return ArticuloWaitryEstadoSupport::decidir($intentos);
    }

    /**
     * Todas las salas con placeId. El alta tiene que existir en la sala del pedido.
     *
     * @return list<array{empresa_id:int,place_id:int,nombre:string}>
     */
    private function salas(): array
    {
        $map = config('waitry.place_id_por_empresa', []);
        if (! is_array($map)) {
            return [];
        }

        $salas = [];
        foreach ($map as $empresaId => $placeId) {
            $empresaId = (int) $empresaId;
            $placeId = (int) $placeId;
            if ($empresaId <= 0 || $placeId <= 0) {
                continue;
            }
            $salas[] = [
                'empresa_id' => $empresaId,
                'place_id' => $placeId,
                'nombre' => self::NOMBRES_SALA[$empresaId] ?? ('Empresa '.$empresaId),
            ];
        }

        return $salas;
    }

    /**
     * true = está en la carta pública; false = no está; null = no se pudo leer.
     */
    private function estadoSkuEnCarta(string $sku, int $placeId): ?bool
    {
        $skus = $this->skusDelMenu($placeId);
        if ($skus === null) {
            return null;
        }

        return isset($skus[$sku]);
    }

    /**
     * @return array<string, true>|null
     */
    private function skusDelMenu(int $placeId): ?array
    {
        if (array_key_exists($placeId, $this->skusMenuPorPlace)) {
            return $this->skusMenuPorPlace[$placeId];
        }

        $http = $this->httpClient->postJson(
            (string) config('waitry.get_menu_url'),
            [
                'place_id' => $placeId,
                'deep' => true,
                'lang' => 'es',
            ],
            'articulo_get_menu'
        );

        if (! ($http['ok'] ?? false) || ! is_array($http['data'] ?? null) || (($http['data']['ok'] ?? true) === false)) {
            Log::warning('waitry.articulo.get_menu_fallo', [
                'place_id' => $placeId,
                'http_code' => $http['http_code'] ?? 0,
                'error' => $http['error'] ?? ($http['data']['message'] ?? ''),
            ]);
            $this->skusMenuPorPlace[$placeId] = null;

            return null;
        }

        $this->skusMenuPorPlace[$placeId] = WaitryMenuSkuConsultaSupport::skusDeRespuesta($http['data']);

        return $this->skusMenuPorPlace[$placeId];
    }

    private function jsonCorto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $json = json_encode($valor, JSON_UNESCAPED_UNICODE);
        if (! is_string($json)) {
            return null;
        }

        return mb_substr($json, 0, 20000);
    }
}
