<?php

namespace App\Services\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\ArticuloWaitryEnvio;
use App\Services\Ventas\Gastronomia\Waitry\WaitryHttpClient;
use App\Support\Stock\ArticuloWaitryEstadoSupport;
use App\Support\Stock\ArticuloWaitrySupport;
use App\Support\Ventas\GastronomiaSkuCatalogoSupport;
use App\Support\Ventas\Waitry\WaitryArticuloMenuPayloadSupport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

final class ArticuloWaitrySyncService
{
    /**
     * Catálogo de artículos: solo Avellaneda. Waitry replica a las otras salas.
     *
     * @see docs/waitry (placeId 11782 = BONUS Avellaneda / BSA)
     */
    private const EMPRESA_CATALOGO = 1;

    /** @var array<int, string> */
    private const NOMBRES_SALA = [
        1 => 'Avellaneda',
        2 => 'Kandiko',
        3 => 'Rebisco',
    ];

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

        $decision = $this->decisionSala((int) $articulo->id, self::EMPRESA_CATALOGO);
        if (($decision['vigente'] ?? null) === ArticuloWaitryEnvio::ALTA) {
            return ['ok' => true, 'mensaje' => 'Ya está en Waitry.'];
        }

        $resultado = $this->ejecutar($articulo, ArticuloWaitryEnvio::ALTA);

        return [
            'ok' => (bool) ($resultado['ok'] ?? false),
            'mensaje' => (string) ($resultado['mensaje'] ?? ''),
        ];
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

        $nombre = trim((string) $articulo->descripcion);
        $huboFallo = false;
        $huboEnvio = false;

        $preparar = ArticuloWaitrySupport::marcasDe($articulo)['preparar'];

        foreach ($this->salas() as $sala) {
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
        }

        $mensaje = match (true) {
            $huboFallo => 'Avellaneda no pudo completarse. Se puede reintentar.',
            ! $huboEnvio && $operacion === ArticuloWaitryEnvio::ALTA => 'No hay place Waitry de Avellaneda configurado.',
            ! $huboEnvio => 'No hay un alta registrada en Avellaneda para suspender.',
            $operacion === ArticuloWaitryEnvio::ALTA => 'Producto enviado a Avellaneda. Waitry replica a las otras salas.',
            default => 'Suspensión enviada en Avellaneda hasta 2040.',
        };

        return [
            'ok' => ! $huboFallo,
            'mensaje' => $mensaje,
            'salas' => $this->salasConEstado((int) $articulo->id),
        ];
    }

    /**
     * @param  array{empresa_id:int,place_id:int,nombre:string}  $sala
     * @return array{ok:bool}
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
            ? ($operacion === ArticuloWaitryEnvio::ALTA ? 'Alta aceptada.' : 'Suspensión aceptada.')
            : mb_substr((string) $interpretado['mensaje'], 0, 500);

        ArticuloWaitryEnvio::query()->create([
            'articulo_id' => (int) $articulo->id,
            'empresa_id' => $sala['empresa_id'],
            'place_id' => $sala['place_id'],
            'operacion' => $operacion,
            'ok' => (bool) $interpretado['ok'],
            'http_code' => (int) ($http['http_code'] ?? 0) ?: null,
            'mensaje' => $mensaje,
            'pedido_json' => $this->jsonCorto($payload),
            'respuesta_json' => $this->jsonCorto($http['data'] ?? $http['error'] ?? null),
            'usuario_id' => Auth::id(),
        ]);

        Log::info('waitry.articulo.'.$operacion, [
            'articulo_id' => (int) $articulo->id,
            'sku' => $sku,
            'empresa_id' => $sala['empresa_id'],
            'place_id' => $sala['place_id'],
            'ok' => (bool) $interpretado['ok'],
            'http_code' => $http['http_code'] ?? 0,
        ]);

        return ['ok' => (bool) $interpretado['ok']];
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
     * Solo Avellaneda: Waitry replica el catálogo al resto de salas.
     *
     * @return list<array{empresa_id:int,place_id:int,nombre:string}>
     */
    private function salas(): array
    {
        $map = config('waitry.place_id_por_empresa', []);
        if (! is_array($map)) {
            return [];
        }

        $empresaId = self::EMPRESA_CATALOGO;
        $placeId = (int) ($map[$empresaId] ?? $map[(string) $empresaId] ?? 0);
        if ($placeId <= 0) {
            return [];
        }

        return [[
            'empresa_id' => $empresaId,
            'place_id' => $placeId,
            'nombre' => self::NOMBRES_SALA[$empresaId] ?? 'Avellaneda',
        ]];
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
