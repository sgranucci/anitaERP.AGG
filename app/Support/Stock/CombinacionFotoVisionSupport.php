<?php

namespace App\Support\Stock;

use App\Support\Ai\AiLlmHttpProxySupport;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Visión Gemini para describir calzado y rankear candidatos del catálogo.
 */
final class CombinacionFotoVisionSupport
{
    /**
     * @return array{ok:bool,disponible:bool,mensaje?:string,provider?:string,model?:string}
     */
    public static function estado(): array
    {
        if (! filter_var(config('combinacion_busqueda_foto.vision_habilitado', true), FILTER_VALIDATE_BOOLEAN)) {
            return [
                'ok' => false,
                'disponible' => false,
                'mensaje' => 'La búsqueda por visión está deshabilitada.',
            ];
        }

        $prov = self::proveedor();
        if ($prov === null) {
            return [
                'ok' => false,
                'disponible' => false,
                'mensaje' => 'Falta API key de Gemini (CI_LLM_GEMINI_API_KEY).',
            ];
        }

        return [
            'ok' => true,
            'disponible' => true,
            'provider' => $prov['id'],
            'model' => $prov['model'],
            'rank_model' => self::proveedor(self::modeloRank())['model'] ?? $prov['model'],
        ];
    }

    /**
     * JPEG redimensionado para guardar como referencia (mismo tamaño que el que se manda a la API).
     */
    public static function jpegNormalizado(string $binario): ?string
    {
        return self::redimensionarJpeg($binario);
    }

    private static function modeloRank(): ?string
    {
        $m = trim((string) config('combinacion_busqueda_foto.vision_rank_model', ''));

        return $m !== '' ? $m : null;
    }

    /**
     * @return array{
     *   ok:bool,
     *   ms:int,
     *   mensaje?:string,
     *   atributos?:array<string,mixed>
     * }
     */
    public static function describir(string $binarioJpegOPng): array
    {
        $prov = self::proveedor();
        if ($prov === null) {
            return ['ok' => false, 'ms' => 0, 'mensaje' => 'Visión no disponible.'];
        }

        $dataUrl = self::dataUrlDesdeBinario($binarioJpegOPng);
        if ($dataUrl === null) {
            return ['ok' => false, 'ms' => 0, 'mensaje' => 'No se pudo preparar la imagen para visión.'];
        }

        $prompt = <<<'PROMPT'
Analizá la foto del calzado (puede ser en góndola). Devolvé JSON con:
{
  "tipo": "bota|botin|sandalia|zapatilla|otro",
  "silueta": "bota_alta|botin|pantubota|slide|tong|tira_t|flatform|deportiva|otro",
  "genero": "mujer|hombre|nino|nina|unisex|desconocido",
  "color_principal": "texto corto",
  "colores_secundarios": ["..."],
  "estilo": "texto corto",
  "material_aparente": "texto",
  "marca_visible": "texto o vacio",
  "talle_visible": "texto o vacio",
  "detalles_distintivos": ["3 a 8 rasgos visuales, sin inventar SKU ni nombre de modelo"],
  "descripcion_corta": "una frase en español",
  "consulta_sugerida": "palabras de búsqueda por forma/color/detalle (NUNCA un SKU ni nombre de modelo inventado)",
  "confianza": 0.0
}
PROMPT;

        $r = self::chatVision($prov, $prompt, [
            ['type' => 'text', 'text' => $prompt],
            ['type' => 'image_url', 'image_url' => ['url' => $dataUrl]],
        ]);

        if (! $r['ok']) {
            return $r;
        }

        $attrs = self::normalizarAtributos($r['data'] ?? []);

        return [
            'ok' => true,
            'ms' => (int) ($r['ms'] ?? 0),
            'atributos' => $attrs,
        ];
    }

    /**
     * @param  list<array{sku:string,codigo:string,nombre:string,descripcion:string,path:string}>  $candidatos
     * @return array{
     *   ok:bool,
     *   ms:int,
     *   mensaje?:string,
     *   eleccion?:array<string,mixed>
     * }
     */
    public static function rankear(string $binarioConsulta, array $candidatos): array
    {
        $prov = self::proveedor(self::modeloRank());
        if ($prov === null) {
            return ['ok' => false, 'ms' => 0, 'mensaje' => 'Visión no disponible.'];
        }

        if ($candidatos === []) {
            return [
                'ok' => true,
                'ms' => 0,
                'eleccion' => [
                    'candidato_nro' => 0,
                    'sku' => '',
                    'codigo' => '',
                    'es_mismo_producto' => false,
                    'confianza' => 0.0,
                    'motivo' => 'No hay candidatos con foto para comparar.',
                    'consulta_sugerida' => '',
                    'orden' => [],
                ],
            ];
        }

        $dataUrlConsulta = self::dataUrlDesdeBinario($binarioConsulta);
        if ($dataUrlConsulta === null) {
            return ['ok' => false, 'ms' => 0, 'mensaje' => 'No se pudo preparar la imagen de consulta.'];
        }

        $lista = [];
        $parts = [
            [
                'type' => 'text',
                'text' => 'Foto de consulta = primera imagen. Después: fotos de catálogo Ferli.'
                    ."\nSé ESTRICTO: es_mismo_producto=true SOLO si es el mismo modelo (misma silueta/construcción y mismo diseño), no un 'parecido'."
                    ."\nEjemplos de NO match: slide vs sandalia con tira en T/tong; botín corto vs bota caña alta; color distinto; strass en banda ancha vs flores en tira fina."
                    ."\nSi dudás, es_mismo_producto=false y candidato_nro=0."
                    ."\nJSON:\n"
                    ."{\n"
                    ."  \"candidato_nro\": 0,\n"
                    ."  \"sku\": \"\",\n"
                    ."  \"codigo\": \"\",\n"
                    ."  \"es_mismo_producto\": false,\n"
                    ."  \"confianza\": 0.0,\n"
                    ."  \"silueta_consulta\": \"slide|tong|tira_t|bota_alta|botin|otro\",\n"
                    ."  \"silueta_candidato\": \"slide|tong|tira_t|bota_alta|botin|otro\",\n"
                    ."  \"motivo\": \"frase corta comparando siluetas\",\n"
                    ."  \"consulta_sugerida\": \"palabras por forma/color/detalle, sin SKU\",\n"
                    ."  \"orden\": [1,2,3]\n"
                    ."}\n"
                    .'orden = del más parecido al menos (aunque ninguno sea exacto).',
            ],
            ['type' => 'image_url', 'image_url' => ['url' => $dataUrlConsulta]],
        ];

        foreach ($candidatos as $i => $c) {
            $n = $i + 1;
            $label = $n.') SKU '.$c['sku'].' comb '.$c['codigo'].' — '.$c['descripcion'].' / '.$c['nombre']
                .(! empty($c['es_referencia']) ? ' (foto tomada en el local)' : '');
            $lista[] = $label;
            $path = (string) ($c['path'] ?? '');
            if ($path === '' || ! is_file($path)) {
                continue;
            }
            $urlCand = self::dataUrlDesdeArchivo($path);
            if ($urlCand === null) {
                continue;
            }
            $parts[] = ['type' => 'text', 'text' => 'Candidato '.$label];
            $parts[] = ['type' => 'image_url', 'image_url' => ['url' => $urlCand]];
        }

        $parts[0]['text'] .= "\nCandidatos:\n".implode("\n", $lista);

        $r = self::chatVision($prov, 'Experto calzado Ferli. Solo JSON.', $parts);
        if (! $r['ok']) {
            return $r;
        }

        $data = is_array($r['data'] ?? null) ? $r['data'] : [];
        $nro = (int) ($data['candidato_nro'] ?? 0);
        $mismo = filter_var($data['es_mismo_producto'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $conf = (float) ($data['confianza'] ?? 0);
        if ($conf > 1.0) {
            $conf = $conf / 100.0;
        }
        $conf = max(0.0, min(1.0, $conf));

        // Guardas: siluetas distintas o confianza baja ⇒ no es match exacto
        $silConsulta = mb_strtolower(trim((string) ($data['silueta_consulta'] ?? '')));
        $silCand = mb_strtolower(trim((string) ($data['silueta_candidato'] ?? '')));
        if ($mismo && $silConsulta !== '' && $silCand !== '' && $silConsulta !== $silCand) {
            $mismo = false;
            $nro = 0;
            $conf = 0.0;
            $data['motivo'] = trim(
                ((string) ($data['motivo'] ?? ''))
                .' (silueta distinta: '.$silConsulta.' vs '.$silCand.')'
            );
        }
        if ($mismo && $conf < 0.92) {
            $mismo = false;
            $nro = 0;
        }

        $orden = [];
        if (isset($data['orden']) && is_array($data['orden'])) {
            foreach ($data['orden'] as $o) {
                $oi = (int) $o;
                if ($oi >= 1 && $oi <= count($candidatos) && ! in_array($oi, $orden, true)) {
                    $orden[] = $oi;
                }
            }
        }
        if ($orden === []) {
            for ($i = 1; $i <= count($candidatos); $i++) {
                $orden[] = $i;
            }
        }

        $sku = trim((string) ($data['sku'] ?? ''));
        $codigo = trim((string) ($data['codigo'] ?? ''));
        if ($mismo && $nro >= 1 && $nro <= count($candidatos)) {
            $elegido = $candidatos[$nro - 1];
            if ($sku === '') {
                $sku = (string) $elegido['sku'];
            }
            if ($codigo === '') {
                $codigo = (string) $elegido['codigo'];
            }
        }

        return [
            'ok' => true,
            'ms' => (int) ($r['ms'] ?? 0),
            'eleccion' => [
                'candidato_nro' => $mismo ? $nro : 0,
                'sku' => $sku,
                'codigo' => $codigo,
                'es_mismo_producto' => $mismo,
                'confianza' => $conf,
                'motivo' => trim((string) ($data['motivo'] ?? '')),
                'consulta_sugerida' => trim((string) ($data['consulta_sugerida'] ?? '')),
                'orden' => $orden,
            ],
        ];
    }

    /**
     * @return array{id:string,nombre:string,api_key:string,base_url:string,model:string,timeout:int}|null
     */
    private static function proveedor(?string $modelo = null): ?array
    {
        $catalogo = config('consulta_inteligente.llm_providers', []);
        if (! is_array($catalogo)) {
            return null;
        }

        $preferidos = ['gemini', 'primary'];
        $overrideModel = $modelo ?? trim((string) config('combinacion_busqueda_foto.vision_model', ''));
        $timeout = max(30, (int) config('combinacion_busqueda_foto.vision_timeout', 90));

        foreach ($preferidos as $id) {
            if (! isset($catalogo[$id]) || ! is_array($catalogo[$id])) {
                continue;
            }
            $apiKey = trim((string) ($catalogo[$id]['api_key'] ?? ''));
            $base = rtrim(trim((string) ($catalogo[$id]['base_url'] ?? '')), '/');
            $model = $overrideModel !== ''
                ? $overrideModel
                : trim((string) ($catalogo[$id]['model'] ?? ''));
            if ($apiKey === '' || $base === '' || $model === '') {
                continue;
            }
            // Groq texto no sirve para visión; solo gemini/primary con modelo vision-capable.
            if ($id === 'gemini' || str_contains(strtolower($model), 'gemini') || str_contains(strtolower($model), 'gpt-4o') || str_contains(strtolower($model), 'vision')) {
                return [
                    'id' => $id,
                    'nombre' => (string) ($catalogo[$id]['nombre'] ?? $id),
                    'api_key' => $apiKey,
                    'base_url' => $base,
                    'model' => $model,
                    'timeout' => $timeout,
                ];
            }
        }

        return null;
    }

    /**
     * @param  list<array<string,mixed>>  $userContent
     * @return array{ok:bool,ms:int,mensaje?:string,data?:array<string,mixed>}
     */
    private static function chatVision(array $prov, string $system, array $userContent): array
    {
        $payload = [
            'model' => $prov['model'],
            'temperature' => 0.1,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $system !== '' ? $system : 'Respondé solo JSON válido.'],
                ['role' => 'user', 'content' => $userContent],
            ],
        ];

        $inicio = microtime(true);
        try {
            $res = AiLlmHttpProxySupport::cliente($prov['api_key'], (int) $prov['timeout'])
                ->post($prov['base_url'].'/chat/completions', $payload);
            $ms = (int) round((microtime(true) - $inicio) * 1000);

            if (! $res->successful()) {
                Log::warning('combinacion_foto_vision.http', [
                    'status' => $res->status(),
                    'body' => mb_substr($res->body(), 0, 400),
                    'model' => $prov['model'],
                ]);

                return [
                    'ok' => false,
                    'ms' => $ms,
                    'mensaje' => 'El modelo de visión respondió HTTP '.$res->status().'.',
                ];
            }

            $content = (string) data_get($res->json(), 'choices.0.message.content', '');
            $decoded = json_decode($content, true);
            if (! is_array($decoded) && preg_match('/\{[\s\S]*\}/', $content, $m)) {
                $decoded = json_decode($m[0], true);
            }
            if (! is_array($decoded)) {
                return [
                    'ok' => false,
                    'ms' => $ms,
                    'mensaje' => 'El modelo de visión no devolvió JSON válido.',
                ];
            }

            return ['ok' => true, 'ms' => $ms, 'data' => $decoded];
        } catch (Throwable $e) {
            Log::warning('combinacion_foto_vision.error', ['error' => $e->getMessage()]);

            return [
                'ok' => false,
                'ms' => (int) round((microtime(true) - $inicio) * 1000),
                'mensaje' => 'Error al consultar visión: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<string,mixed>  $raw
     * @return array<string,mixed>
     */
    private static function normalizarAtributos(array $raw): array
    {
        $detalles = [];
        if (isset($raw['detalles_distintivos']) && is_array($raw['detalles_distintivos'])) {
            foreach ($raw['detalles_distintivos'] as $d) {
                $d = trim((string) $d);
                if ($d !== '') {
                    $detalles[] = $d;
                }
            }
        }

        $coloresSec = [];
        if (isset($raw['colores_secundarios']) && is_array($raw['colores_secundarios'])) {
            foreach ($raw['colores_secundarios'] as $c) {
                $c = trim((string) $c);
                if ($c !== '') {
                    $coloresSec[] = $c;
                }
            }
        }

        $conf = (float) ($raw['confianza'] ?? 0);
        if ($conf > 1.0) {
            $conf = $conf / 100.0;
        }

        $consulta = trim((string) ($raw['consulta_sugerida'] ?? ''));
        // Evitar que el modelo invente SKUs/nombres de modelo como “búsqueda”
        if (preg_match('/\b\d{6,}\b/', $consulta) || preg_match('/\b(RAQUEL|PURA|MADY|CATA)\s*\d+/iu', $consulta)) {
            $consulta = trim((string) ($raw['descripcion_corta'] ?? ''));
        }

        return [
            'tipo' => mb_strtolower(trim((string) ($raw['tipo'] ?? 'otro'))),
            'silueta' => mb_strtolower(trim((string) ($raw['silueta'] ?? 'otro'))),
            'genero' => mb_strtolower(trim((string) ($raw['genero'] ?? 'desconocido'))),
            'color_principal' => trim((string) ($raw['color_principal'] ?? '')),
            'colores_secundarios' => $coloresSec,
            'estilo' => trim((string) ($raw['estilo'] ?? '')),
            'material_aparente' => trim((string) ($raw['material_aparente'] ?? '')),
            'marca_visible' => trim((string) ($raw['marca_visible'] ?? '')),
            'talle_visible' => trim((string) ($raw['talle_visible'] ?? '')),
            'detalles_distintivos' => array_slice($detalles, 0, 10),
            'descripcion_corta' => trim((string) ($raw['descripcion_corta'] ?? '')),
            'consulta_sugerida' => $consulta,
            'confianza' => max(0.0, min(1.0, $conf)),
        ];
    }

    private static function dataUrlDesdeBinario(string $binario): ?string
    {
        if ($binario === '') {
            return null;
        }

        $jpeg = self::redimensionarJpeg($binario);
        if ($jpeg === null) {
            // fallback: original si parece jpeg/png chico
            if (strlen($binario) > 2_500_000) {
                return null;
            }
            $mime = str_starts_with($binario, "\x89PNG") ? 'image/png' : 'image/jpeg';

            return 'data:'.$mime.';base64,'.base64_encode($binario);
        }

        return 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }

    private static function dataUrlDesdeArchivo(string $path): ?string
    {
        $bin = @file_get_contents($path);
        if ($bin === false || $bin === '') {
            return null;
        }

        return self::dataUrlDesdeBinario($bin);
    }

    private static function redimensionarJpeg(string $binario): ?string
    {
        $img = @imagecreatefromstring($binario);
        if ($img === false) {
            return null;
        }

        try {
            $w = imagesx($img);
            $h = imagesy($img);
            if ($w < 1 || $h < 1) {
                return null;
            }
            $max = max(480, min(1280, (int) config('combinacion_busqueda_foto.vision_max_lado', 1024)));
            $escala = min(1.0, $max / max($w, $h));
            $nw = max(1, (int) round($w * $escala));
            $nh = max(1, (int) round($h * $escala));
            if ($nw !== $w || $nh !== $h) {
                $dst = imagecreatetruecolor($nw, $nh);
                if ($dst === false) {
                    return null;
                }
                imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagedestroy($img);
                $img = $dst;
            }
            ob_start();
            $ok = imagejpeg($img, null, 78);
            $out = ob_get_clean();
            if (! $ok || ! is_string($out) || $out === '') {
                return null;
            }

            return $out;
        } finally {
            if ($img instanceof \GdImage) {
                imagedestroy($img);
            }
        }
    }
}
