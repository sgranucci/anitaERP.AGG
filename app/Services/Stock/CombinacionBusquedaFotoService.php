<?php

namespace App\Services\Stock;

use App\Models\Stock\Combinacion;
use App\Support\Stock\ArticuloCombinacionFotoSupport;
use App\Support\Stock\CombinacionFotoCandidatosCatalogoSupport;
use App\Support\Stock\CombinacionFotoHuellaSupport;
use App\Support\Stock\CombinacionFotoIndiceSupport;
use App\Support\Stock\CombinacionFotoIndiceVisualSupport;
use App\Support\Stock\CombinacionFotoUniversoSupport;
use App\Support\Stock\CombinacionFotoVisionSupport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CombinacionBusquedaFotoService
{
    /**
     * Reindexa combinaciones con foto. Devuelve métricas de corrida.
     *
     * @param  callable(int $procesados, int $total, ?string $msg): void|null  $onProgress
     * @return array{procesados:int,indexados:int,omitidos:int,errores:int,total:int,path:string}
     */
    public function indexar(bool $force = false, ?int $limit = null, ?callable $onProgress = null): array
    {
        $query = Combinacion::query()
            ->select(['id', 'articulo_id', 'codigo', 'nombre', 'foto'])
            ->with(['articulos:id,sku,descripcion'])
            ->whereNotNull('foto')
            ->where('foto', '!=', '')
            ->orderBy('id');

        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        $filas = $query->get();
        $total = $filas->count();
        $indice = $force ? [
            'version' => CombinacionFotoHuellaSupport::VERSION,
            'generado_en' => null,
            'cantidad' => 0,
            'items' => [],
        ] : CombinacionFotoIndiceSupport::leer();

        $procesados = 0;
        $indexados = 0;
        $omitidos = 0;
        $errores = 0;

        foreach ($filas as $combo) {
            $procesados++;
            $key = (string) $combo->id;
            $sku = (string) ($combo->articulos->sku ?? '');
            $path = ArticuloCombinacionFotoSupport::rutaAbsoluta(
                (string) ($combo->foto ?? ''),
                $sku,
                (string) ($combo->codigo ?? '')
            );

            if ($path === null) {
                $omitidos++;
                if (isset($indice['items'][$key])) {
                    unset($indice['items'][$key]);
                }
                if ($onProgress) {
                    $onProgress($procesados, $total, 'sin archivo id='.$combo->id);
                }
                continue;
            }

            $mtime = (int) (@filemtime($path) ?: 0);
            $bytes = (int) (@filesize($path) ?: 0);
            $prev = $indice['items'][$key] ?? null;
            if (
                ! $force
                && is_array($prev)
                && (int) ($prev['mtime'] ?? 0) === $mtime
                && (int) ($prev['bytes'] ?? 0) === $bytes
                && ! empty($prev['dhash'])
                && is_array($prev['hist'] ?? null)
            ) {
                $omitidos++;
                if ($onProgress) {
                    $onProgress($procesados, $total, null);
                }
                continue;
            }

            try {
                $huella = CombinacionFotoHuellaSupport::desdeArchivo($path);
                if ($huella === null) {
                    $errores++;
                    if ($onProgress) {
                        $onProgress($procesados, $total, 'huella null id='.$combo->id);
                    }
                    continue;
                }
                $indice['items'][$key] = [
                    'combinacion_id' => (int) $combo->id,
                    'articulo_id' => (int) $combo->articulo_id,
                    'sku' => $sku,
                    'codigo' => (string) ($combo->codigo ?? ''),
                    'nombre' => (string) ($combo->nombre ?? ''),
                    'foto' => basename($path),
                    'dhash' => $huella['dhash'],
                    'hist' => $huella['hist'],
                    'mtime' => $huella['mtime'] ?? $mtime,
                    'bytes' => $huella['bytes'] ?? $bytes,
                ];
                $indexados++;
            } catch (Throwable $e) {
                $errores++;
                Log::warning('combinacion_busqueda_foto.indexar_error', [
                    'combinacion_id' => $combo->id,
                    'error' => $e->getMessage(),
                ]);
            }

            if ($onProgress) {
                $onProgress($procesados, $total, null);
            }

            // Checkpoint poco frecuente: el JSON crece y escribir seguido se pone lento.
            if ($indexados > 0 && ($indexados % 1500) === 0) {
                CombinacionFotoIndiceSupport::escribir($indice);
            }
        }

        CombinacionFotoIndiceSupport::escribir($indice);

        return [
            'procesados' => $procesados,
            'indexados' => $indexados,
            'omitidos' => $omitidos,
            'errores' => $errores,
            'total' => $total,
            'path' => CombinacionFotoIndiceSupport::pathAbsoluto(),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function buscarDesdeUpload(UploadedFile $foto, ?int $topK = null): array
    {
        if (! CombinacionFotoIndiceSupport::habilitado()
            && ! (CombinacionFotoVisionSupport::estado()['disponible'] ?? false)
        ) {
            return [
                'ok' => false,
                'motor' => 'ninguno',
                'mensaje' => 'La búsqueda por foto está deshabilitada.',
                'indice_cantidad' => 0,
                'resultados' => [],
            ];
        }

        $indice = CombinacionFotoIndiceSupport::leer();
        $indiceCantidad = (int) ($indice['cantidad'] ?? 0);

        $bin = @file_get_contents($foto->getRealPath() ?: '');
        if ($bin === false || $bin === '') {
            return [
                'ok' => false,
                'motor' => 'ninguno',
                'mensaje' => 'No se pudo leer la foto subida.',
                'indice_cantidad' => $indiceCantidad,
                'resultados' => [],
            ];
        }

        $visionEstado = CombinacionFotoVisionSupport::estado();
        if ($visionEstado['disponible'] ?? false) {
            $vision = $this->buscarConVision($bin, $indice, $topK);
            if ($vision['ok'] ?? false) {
                return $vision;
            }
            // Si visión falla, cae a dHash con aviso.
            $fallback = $this->buscarConDhash($bin, $indice, $topK);
            if ($fallback['ok'] ?? false) {
                $fallback['motor'] = 'dhash';
                $fallback['mensaje'] = trim(
                    ((string) ($vision['mensaje'] ?? 'Visión no disponible.')).' '
                    .'Mostrando coincidencias aproximadas por forma/color.'
                );
                $fallback['descripcion'] = $vision['descripcion'] ?? null;

                return $fallback;
            }

            return [
                'ok' => false,
                'motor' => 'vision',
                'mensaje' => (string) ($vision['mensaje'] ?? 'No se pudo reconocer el producto.'),
                'indice_cantidad' => $indiceCantidad,
                'descripcion' => $vision['descripcion'] ?? null,
                'resultados' => [],
            ];
        }

        if ($indiceCantidad < 1) {
            return [
                'ok' => false,
                'motor' => 'dhash',
                'mensaje' => 'No hay índice de fotos. Ejecutá: php artisan stock:indexar-combinacion-fotos',
                'indice_cantidad' => 0,
                'resultados' => [],
            ];
        }

        return $this->buscarConDhash($bin, $indice, $topK);
    }

    /**
     * @param  array{version?:int,generado_en?:?string,cantidad?:int,items?:array<string,array<string,mixed>>}  $indice
     * @return array<string,mixed>
     */
    private function buscarConVision(string $bin, array $indice, ?int $topK = null): array
    {
        $topK = $topK ?? (int) config('combinacion_busqueda_foto.top_k', 12);
        $rankMax = max(1, min(8, (int) config('combinacion_busqueda_foto.vision_rank_max', 6)));
        $indiceCantidad = (int) ($indice['cantidad'] ?? 0);
        $msTotal = 0;
        $tiempos = ['describir' => 0, 'candidatos' => 0, 'rankear' => 0, 'atajo' => false];

        $desc = CombinacionFotoVisionSupport::describir($bin);
        $tiempos['describir'] = (int) ($desc['ms'] ?? 0);
        $msTotal += $tiempos['describir'];
        if (! ($desc['ok'] ?? false)) {
            return [
                'ok' => false,
                'motor' => 'vision',
                'mensaje' => (string) ($desc['mensaje'] ?? 'No se pudo describir la foto.'),
                'indice_cantidad' => $indiceCantidad,
                'ms' => $msTotal,
                'tiempos' => $tiempos,
                'resultados' => [],
            ];
        }

        /** @var array<string,mixed> $atributos */
        $atributos = $desc['atributos'] ?? [];
        $consultaToken = $this->guardarConsultaTemporal($bin, $atributos);
        $tPool = microtime(true);
        $pool = $this->poolCandidatos($atributos);
        $tiempos['candidatos'] = (int) round((microtime(true) - $tPool) * 1000);
        $msTotal += $tiempos['candidatos'];

        // Solo con imagen (catálogo o referencia del local) van a Gemini; los sin foto se avisan por texto.
        $conFoto = array_values(array_filter($pool, static fn ($c) => ! empty($c['tiene_foto']) && ! empty($c['path'])));
        $sinFoto = array_values(array_filter($pool, static fn ($c) => empty($c['tiene_foto'])));

        $paraRank = array_slice($conFoto, 0, $rankMax);

        // Atajo: índice visual con ganador claro → no mandar las 3 fotos a Gemini (ahorra varios segundos).
        $atajo = $this->atajoIndiceVisual($conFoto);
        if ($atajo !== null) {
            $tiempos['atajo'] = true;
            $ganadorId = (int) $atajo['combinacion_id'];
            usort($paraRank, static function ($a, $b) use ($ganadorId) {
                if ((int) $a['combinacion_id'] === $ganadorId) {
                    return -1;
                }
                if ((int) $b['combinacion_id'] === $ganadorId) {
                    return 1;
                }

                return ($b['score_visual'] ?? 0) <=> ($a['score_visual'] ?? 0);
            });
            if ($paraRank === [] || (int) ($paraRank[0]['combinacion_id'] ?? 0) !== $ganadorId) {
                array_unshift($paraRank, $atajo);
                $paraRank = array_slice($paraRank, 0, $rankMax);
            }
            $orden = range(1, count($paraRank));
            $mismo = true;
            $nroElegido = 1;
            $confElegido = round(max(0.75, min(0.95, (float) ($atajo['score_visual'] ?? 0.8))), 2);
            $eleccion = [
                'candidato_nro' => 1,
                'sku' => (string) ($atajo['sku'] ?? ''),
                'codigo' => (string) ($atajo['codigo'] ?? ''),
                'es_mismo_producto' => true,
                'confianza' => $confElegido,
                'motivo' => 'Coincidencia fuerte por índice visual (sin re-comparar fotos).',
                'orden' => $orden,
            ];
            $rank = ['ok' => true, 'ms' => 0];
        } else {
            $rank = CombinacionFotoVisionSupport::rankear($bin, $paraRank);
            $tiempos['rankear'] = (int) ($rank['ms'] ?? 0);
            $msTotal += $tiempos['rankear'];

            $eleccion = ($rank['ok'] ?? false) ? ($rank['eleccion'] ?? []) : [];
            $orden = is_array($eleccion['orden'] ?? null) ? $eleccion['orden'] : [];
            $mismo = filter_var($eleccion['es_mismo_producto'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $nroElegido = (int) ($eleccion['candidato_nro'] ?? 0);
            $confElegido = (float) ($eleccion['confianza'] ?? 0);
        }

        // Si la visión “elige” algo que no coincide con señales fuertes (TEXANA, STRASS…), no confiar.
        // Solo cuando el elegido no tiene respaldo del índice visual: la descripción del artículo suele no nombrar esos rasgos.
        if ($mismo && $nroElegido >= 1 && isset($paraRank[$nroElegido - 1])
            && (float) ($paraRank[$nroElegido - 1]['score_visual'] ?? 0) < 0.5
        ) {
            $elegidoTxt = mb_strtoupper(
                ($paraRank[$nroElegido - 1]['descripcion'] ?? '').' '
                .($paraRank[$nroElegido - 1]['nombre'] ?? '')
            );
            $consultaTxt = mb_strtoupper(implode(' ', [
                (string) ($atributos['estilo'] ?? ''),
                (string) ($atributos['descripcion_corta'] ?? ''),
                (string) ($atributos['consulta_sugerida'] ?? ''),
                implode(' ', is_array($atributos['detalles_distintivos'] ?? null) ? $atributos['detalles_distintivos'] : []),
            ]));
            $siluetaConsulta = mb_strtolower((string) ($atributos['silueta'] ?? ''));
            // Slide vs tong / tira en T con flores: no marcar como mismo producto.
            // No usar solo "tira" en silueta: muchas sandalias con velcro/abrojo disparan ese falso positivo.
            $consultaEsTongOFloral = str_contains($siluetaConsulta, 'tong')
                || str_contains($siluetaConsulta, 'tira_t')
                || str_contains($consultaTxt, 'FLOR')
                || str_contains($consultaTxt, 'TIRA EN T')
                || str_contains($consultaTxt, 'TONG');
            if ($mismo && $consultaEsTongOFloral) {
                if (! str_contains($elegidoTxt, 'FLOR') && ! str_contains($elegidoTxt, 'TIRA')
                    && ! str_contains($elegidoTxt, 'TONG') && ! str_contains($elegidoTxt, 'ESTRELL')) {
                    $mismo = false;
                    $nroElegido = 0;
                    $confElegido = 0.0;
                    $eleccion['motivo'] = 'La consulta parece sandalia con tira/flores; el candidato con foto no coincide en silueta.';
                }
            }

            $senales = ['TEXAN', 'WESTERN', 'PEDRER', 'ESTRELL', 'SLOUCH', 'CAÑA ALTA', 'CANA ALTA', 'FLOR'];
            foreach ($senales as $sen) {
                if (str_contains($consultaTxt, $sen) && ! str_contains($elegidoTxt, $sen)
                    && ! (str_contains($sen, 'CAÑA') && str_contains($elegidoTxt, 'BOTA ALTA'))
                    && ! (str_contains($sen, 'CANA') && str_contains($elegidoTxt, 'BOTA ALTA'))
                    && ! (str_contains($sen, 'WESTERN') && str_contains($elegidoTxt, 'TEXAN'))
                    && ! (str_contains($sen, 'PEDRER') && (str_contains($elegidoTxt, 'STRASS') || str_contains($elegidoTxt, 'FLOR')))
                    && ! (str_contains($sen, 'SLOUCH') && str_contains($elegidoTxt, 'TEXAN'))
                    && ! (str_contains($sen, 'FLOR') && str_contains($elegidoTxt, 'FLORAL'))
                ) {
                    // Hay un candidato de texto mucho más alineado (ej. PURA TEXANA sin foto)
                    $mejorTexto = null;
                    foreach ($pool as $cand) {
                        $blob = mb_strtoupper(($cand['descripcion'] ?? '').' '.($cand['nombre'] ?? ''));
                        if (str_contains($blob, $sen) || (str_contains($sen, 'TEXAN') && str_contains($blob, 'TEXAN'))) {
                            $mejorTexto = $cand;
                            break;
                        }
                    }
                    if ($mejorTexto !== null) {
                        $mismo = false;
                        $nroElegido = 0;
                        $confElegido = 0.0;
                        $eleccion['motivo'] = trim(
                            ((string) ($eleccion['motivo'] ?? ''))
                            .' La visión eligió un parecido con foto; por descripción conviene revisar también '
                            .($mejorTexto['sku'] ?? '').' '.($mejorTexto['descripcion'] ?? '').'.'
                        );
                    }
                    break;
                }
            }
        }

        $resultados = [];
        $vistos = [];
        $agregar = function (array $cand, float $score, string $origen, ?string $motivo = null, bool $esMismo = false) use (&$resultados, &$vistos): void {
            $key = $cand['combinacion_id'];
            if (isset($vistos[$key])) {
                return;
            }
            $vistos[$key] = true;
            $foto = (string) ($cand['foto'] ?? '');
            $resultados[] = [
                'combinacion_id' => (int) $cand['combinacion_id'],
                'articulo_id' => (int) $cand['articulo_id'],
                'sku' => (string) $cand['sku'],
                'codigo' => (string) $cand['codigo'],
                'nombre' => (string) $cand['nombre'],
                'descripcion' => (string) ($cand['descripcion'] ?? ''),
                'foto' => $foto,
                'foto_url' => ! empty($cand['referencia_url']) ? (string) $cand['referencia_url'] : $this->urlFotoPublica($foto),
                'es_referencia' => ! empty($cand['es_referencia']),
                'score' => round(max(0.0, min(1.0, $score)), 4),
                'origen' => $origen,
                'motivo' => $motivo,
                'es_mismo_producto' => $esMismo,
                'tiene_foto' => ! empty($cand['tiene_foto']),
            ];
        };

        // Solo tarjetas CON imagen. Los SKU sin JPG van como aviso de texto (no en la grilla).
        $avisosSinFoto = [];
        foreach ($sinFoto as $cand) {
            if ((int) ($cand['score_txt'] ?? 0) < 14) {
                continue;
            }
            $avisosSinFoto[] = [
                'sku' => (string) ($cand['sku'] ?? ''),
                'codigo' => (string) ($cand['codigo'] ?? ''),
                'descripcion' => (string) ($cand['descripcion'] ?? ''),
                'nombre' => (string) ($cand['nombre'] ?? ''),
                'combinacion_id' => (int) ($cand['combinacion_id'] ?? 0),
                'articulo_id' => (int) ($cand['articulo_id'] ?? 0),
            ];
            if (count($avisosSinFoto) >= 5) {
                break;
            }
        }

        if ($mismo && $nroElegido >= 1 && isset($paraRank[$nroElegido - 1])) {
            $agregar(
                $paraRank[$nroElegido - 1],
                max(0.55, $confElegido),
                'vision_elegido',
                (string) ($eleccion['motivo'] ?? ''),
                true
            );
        }

        // Orden sugerido por el modelo (solo los que tenían foto)
        foreach ($orden as $pos => $nro) {
            $idx = ((int) $nro) - 1;
            if (! isset($paraRank[$idx])) {
                continue;
            }
            $cand = $paraRank[$idx];
            $esMismo = $mismo && ((int) $nro) === $nroElegido;
            if ($esMismo) {
                continue; // ya agregado arriba
            }
            $score = max(0.35, 0.72 - ($pos * 0.06));
            $agregar(
                $cand,
                $score,
                'vision_candidato',
                null,
                false
            );
        }

        // Resto del pool: solo con foto en disco
        foreach ($conFoto as $cand) {
            if (count($resultados) >= $topK) {
                break;
            }
            $scoreTxt = (int) ($cand['score_txt'] ?? 0);
            $scoreVis = (float) ($cand['score_visual'] ?? 0);
            $agregar($cand, min(0.55, max(0.30 + ($scoreTxt * 0.03), $scoreVis * 0.6)), 'catalogo', null, false);
        }

        $sugerencia = trim((string) (
            ($atributos['consulta_sugerida'] ?? '')
            ?: ($atributos['descripcion_corta'] ?? '')
        ));
        // No mostrar SKU/nombre de modelo como “búsqueda”
        if ($sugerencia !== '' && (preg_match('/\b\d{6,}\b/', $sugerencia) || preg_match('/\b(RAQUEL|PURA|MADY|CATA)\s*\d+/iu', $sugerencia))) {
            $sugerencia = trim((string) ($atributos['descripcion_corta'] ?? ''));
        }

        $mensaje = $mismo && $nroElegido > 0
            ? 'Producto probable identificado por visión.'
            : (
                $resultados !== []
                    ? 'No hubo match exacto. Mostramos candidatos con foto del catálogo.'
                    : (
                        $avisosSinFoto !== []
                            ? 'No hay candidatos con foto. Hay SKU posibles sin imagen en el servidor.'
                            : 'No encontramos candidatos en el catálogo para esa descripción.'
                    )
            );

        if (! ($rank['ok'] ?? false) && $paraRank !== []) {
            $mensaje = trim((string) ($rank['mensaje'] ?? '')).' Mostrando candidatos con foto.';
            if ($resultados === []) {
                foreach ($paraRank as $cand) {
                    $agregar($cand, 0.4, 'catalogo', null, false);
                }
            }
        }

        return [
            'ok' => true,
            'motor' => 'vision',
            'mensaje' => $mensaje,
            'indice_cantidad' => $indiceCantidad,
            'ms' => $msTotal,
            'tiempos' => $tiempos,
            'descripcion' => $atributos,
            'sugerencia_busqueda' => $sugerencia,
            'avisos_sin_foto' => $avisosSinFoto,
            'consulta_token' => $consultaToken,
            'universo' => CombinacionFotoUniversoSupport::etiqueta(),
            'eleccion' => [
                'es_mismo_producto' => $mismo,
                'confianza' => $confElegido,
                'motivo' => (string) ($eleccion['motivo'] ?? ''),
            ],
            'resultados' => array_slice($resultados, 0, max(1, $topK)),
        ];
    }

    /**
     * @param  array{version?:int,generado_en?:?string,cantidad?:int,items?:array<string,array<string,mixed>>}  $indice
     * @return array<string,mixed>
     */
    private function buscarConDhash(string $bin, array $indice, ?int $topK = null): array
    {
        $indiceCantidad = (int) ($indice['cantidad'] ?? 0);
        if ($indiceCantidad < 1 || empty($indice['items']) || ! is_array($indice['items'])) {
            return [
                'ok' => false,
                'motor' => 'dhash',
                'mensaje' => 'No hay índice de fotos. Ejecutá: php artisan stock:indexar-combinacion-fotos',
                'indice_cantidad' => $indiceCantidad,
                'resultados' => [],
            ];
        }

        $query = CombinacionFotoHuellaSupport::desdeBinario($bin);
        if ($query === null) {
            return [
                'ok' => false,
                'motor' => 'dhash',
                'mensaje' => 'Formato de imagen no soportado.',
                'indice_cantidad' => $indiceCantidad,
                'resultados' => [],
            ];
        }

        $topK = $topK ?? (int) config('combinacion_busqueda_foto.top_k', 12);
        $scoreMin = (float) config('combinacion_busqueda_foto.score_minimo', 0.42);
        $peso = (float) config('combinacion_busqueda_foto.peso_dhash', 0.40);

        $candidatos = [];
        foreach ($indice['items'] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $score = CombinacionFotoHuellaSupport::similitud($query, $item, $peso);
            if ($score < $scoreMin) {
                continue;
            }
            $candidatos[] = [
                'combinacion_id' => (int) ($item['combinacion_id'] ?? 0),
                'articulo_id' => (int) ($item['articulo_id'] ?? 0),
                'sku' => (string) ($item['sku'] ?? ''),
                'codigo' => (string) ($item['codigo'] ?? ''),
                'nombre' => (string) ($item['nombre'] ?? ''),
                'descripcion' => '',
                'foto' => (string) ($item['foto'] ?? ''),
                'foto_url' => $this->urlFotoPublica((string) ($item['foto'] ?? '')),
                'score' => round($score, 4),
                'origen' => 'dhash',
                'motivo' => null,
                'es_mismo_producto' => false,
            ];
        }

        usort($candidatos, static fn ($a, $b) => $b['score'] <=> $a['score']);
        $candidatos = array_slice($candidatos, 0, max(1, $topK));

        return [
            'ok' => true,
            'motor' => 'dhash',
            'mensaje' => $candidatos === []
                ? 'No hubo coincidencias por encima del umbral.'
                : 'Coincidencias aproximadas por forma/color (sin visión).',
            'indice_cantidad' => $indiceCantidad,
            'resultados' => $candidatos,
        ];
    }

    /**
     * Si el 1° del índice visual supera el mínimo y deja atrás al 2°, se puede omitir Gemini rank.
     *
     * @param  list<array<string,mixed>>  $conFoto
     * @return array<string,mixed>|null
     */
    private function atajoIndiceVisual(array $conFoto): ?array
    {
        if ($conFoto === []) {
            return null;
        }
        $min = (float) config('combinacion_busqueda_foto.vision_atajo_min', 0.72);
        $margen = (float) config('combinacion_busqueda_foto.vision_atajo_margen', 0.12);
        $porVisual = $conFoto;
        usort($porVisual, static fn ($a, $b) => ((float) ($b['score_visual'] ?? 0)) <=> ((float) ($a['score_visual'] ?? 0)));
        $primero = $porVisual[0];
        $score1 = (float) ($primero['score_visual'] ?? 0);
        if ($score1 < $min) {
            return null;
        }
        $score2 = isset($porVisual[1]) ? (float) ($porVisual[1]['score_visual'] ?? 0) : 0.0;
        if (($score1 - $score2) < $margen) {
            return null;
        }

        return $primero;
    }

    /**
     * Candidatos por texto + índice visual, combinados en un solo orden.
     * Si la combinación tiene foto de góndola confirmada, esa es la imagen que se compara.
     *
     * @param  array<string,mixed>  $atributos
     * @return list<array<string,mixed>>
     */
    private function poolCandidatos(array $atributos): array
    {
        $porId = [];
        foreach (CombinacionFotoCandidatosCatalogoSupport::buscar($atributos) as $row) {
            $row['score_visual'] = 0.0;
            $row['es_referencia'] = false;
            $porId[(int) $row['combinacion_id']] = $row;
        }

        $universo = CombinacionFotoUniversoSupport::modo() === CombinacionFotoUniversoSupport::TODAS
            ? null
            : CombinacionFotoUniversoSupport::idsCombinacion();
        $visual = CombinacionFotoIndiceVisualSupport::buscar($atributos, $universo, PHP_INT_MAX);
        $poolVisual = (int) config('combinacion_busqueda_foto.indice_visual_pool', 16);

        foreach ($visual as $pos => $hit) {
            $cid = $hit['combinacion_id'];
            $item = $hit['item'];
            if (! isset($porId[$cid])) {
                if ($pos >= $poolVisual) {
                    continue;
                }
                $porId[$cid] = [
                    'combinacion_id' => $cid,
                    'articulo_id' => (int) ($item['articulo_id'] ?? 0),
                    'sku' => (string) ($item['sku'] ?? ''),
                    'codigo' => (string) ($item['codigo'] ?? ''),
                    'nombre' => (string) ($item['nombre'] ?? ''),
                    'descripcion' => (string) ($item['descripcion'] ?? ''),
                    'foto' => (string) ($item['foto'] ?? ''),
                    'path' => null,
                    'score_txt' => 0,
                    'tiene_foto' => false,
                    'es_referencia' => false,
                ];
            }
            $porId[$cid]['score_visual'] = $hit['score_visual'];

            if (($item['origen'] ?? '') === 'referencia') {
                $token = (string) ($item['token'] ?? '');
                $ruta = CombinacionFotoIndiceVisualSupport::rutaReferencia($cid, $token);
                if ($token !== '' && is_file($ruta)) {
                    $porId[$cid]['path'] = $ruta;
                    $porId[$cid]['tiene_foto'] = true;
                    $porId[$cid]['es_referencia'] = true;
                    $porId[$cid]['referencia_url'] = route('combinacion_busqueda_foto_referencia', ['combinacion' => $cid, 'token' => $token]);
                }
            } elseif (empty($porId[$cid]['path']) && ($item['foto'] ?? '') !== '') {
                $porId[$cid]['path'] = ArticuloCombinacionFotoSupport::rutaDesdeNombreEnDisco((string) $item['foto']);
                $porId[$cid]['tiene_foto'] = true;
            }
        }

        $hayIndiceVisual = $visual !== [];
        foreach ($porId as &$row) {
            // score_txt suele ir de 0 a ~40; el visual de 0 a 1.
            $row['score_combinado'] = $hayIndiceVisual
                ? ((float) $row['score_visual'] * 40.0) + min(20.0, (float) $row['score_txt'] * 0.5)
                : (float) $row['score_txt'];
        }
        unset($row);

        $pool = array_values($porId);
        usort($pool, static function ($a, $b) {
            if ($a['score_combinado'] !== $b['score_combinado']) {
                return $b['score_combinado'] <=> $a['score_combinado'];
            }

            return ((int) $b['tiene_foto']) <=> ((int) $a['tiene_foto']);
        });

        return $pool;
    }

    private function directorioTemporal(): string
    {
        return storage_path('app/stock/busqueda_foto_tmp');
    }

    private function asegurarDirectorioEscribible(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear '.$dir);
        }
        @chmod($dir, 0775);
        // Apache (www-data) tiene que poder escribir aunque el proceso lo haya creado el usuario de consola.
        if (function_exists('posix_getgrnam')) {
            $grp = @posix_getgrnam('www-data');
            if (is_array($grp) && isset($grp['gid'])) {
                @chgrp($dir, (int) $grp['gid']);
            }
        }
        if (! is_writable($dir)) {
            throw new \RuntimeException('Sin permiso de escritura en '.$dir);
        }
    }

    /**
     * Guarda la foto consultada 24 h para que el empleado pueda confirmarla con "Es este".
     *
     * @param  array<string,mixed>  $atributos
     */
    private function guardarConsultaTemporal(string $bin, array $atributos): ?string
    {
        try {
            $dir = $this->directorioTemporal();
            $this->asegurarDirectorioEscribible($dir);
            foreach (glob($dir.'/*') ?: [] as $viejo) {
                if (@filemtime($viejo) < time() - 86400) {
                    @unlink($viejo);
                }
            }
            $jpeg = CombinacionFotoVisionSupport::jpegNormalizado($bin);
            if ($jpeg === null) {
                return null;
            }
            $token = bin2hex(random_bytes(12));
            if (@file_put_contents($dir.'/'.$token.'.jpg', $jpeg) === false
                || @file_put_contents($dir.'/'.$token.'.json', json_encode($atributos, JSON_UNESCAPED_UNICODE)) === false) {
                throw new \RuntimeException('file_put_contents falló en '.$dir);
            }

            return $token;
        } catch (Throwable $e) {
            Log::warning('combinacion_busqueda_foto.tmp_error', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * "Es este": la foto de góndola pasa a ser referencia visual de la combinación.
     *
     * @return array{ok:bool,mensaje:string}
     */
    public function confirmarReferencia(string $token, int $combinacionId, ?int $usuarioId): array
    {
        if (! preg_match('/^[a-f0-9]{24}$/', $token)) {
            return ['ok' => false, 'mensaje' => 'La consulta no es válida. Volvé a buscar la foto.'];
        }
        $tmpJpg = $this->directorioTemporal().'/'.$token.'.jpg';
        $tmpJson = $this->directorioTemporal().'/'.$token.'.json';
        if (! is_file($tmpJpg)) {
            return ['ok' => false, 'mensaje' => 'La foto de la consulta ya no está disponible. Volvé a buscarla.'];
        }

        $combo = Combinacion::query()->with('articulos:id,sku,descripcion')->find($combinacionId);
        if ($combo === null) {
            return ['ok' => false, 'mensaje' => 'La combinación no existe.'];
        }

        $atributos = json_decode((string) @file_get_contents($tmpJson), true);
        if (! is_array($atributos) || $atributos === []) {
            return ['ok' => false, 'mensaje' => 'Faltan los datos de la consulta. Volvé a buscar la foto.'];
        }

        $destino = CombinacionFotoIndiceVisualSupport::rutaReferencia($combinacionId, $token);
        $this->asegurarDirectorioEscribible(dirname($destino));
        if (! @rename($tmpJpg, $destino)) {
            return ['ok' => false, 'mensaje' => 'No se pudo guardar la foto de referencia.'];
        }
        @unlink($tmpJson);

        $max = (int) config('combinacion_busqueda_foto.referencias_max_por_combinacion', 5);
        CombinacionFotoIndiceVisualSupport::actualizar(function (array $indice) use ($combo, $token, $atributos, $usuarioId, $max) {
            $indice['items']['r'.$token] = [
                'combinacion_id' => (int) $combo->id,
                'articulo_id' => (int) $combo->articulo_id,
                'sku' => (string) ($combo->articulos->sku ?? ''),
                'codigo' => (string) ($combo->codigo ?? ''),
                'nombre' => (string) ($combo->nombre ?? ''),
                'descripcion' => (string) ($combo->articulos->descripcion ?? ''),
                'origen' => 'referencia',
                'token' => $token,
                'usuario_id' => $usuarioId,
                'creado_en' => now()->toDateTimeString(),
                'atributos' => $atributos,
            ];

            $refs = [];
            foreach ($indice['items'] as $key => $item) {
                if (($item['origen'] ?? '') === 'referencia' && (int) ($item['combinacion_id'] ?? 0) === (int) $combo->id) {
                    $refs[$key] = (string) ($item['creado_en'] ?? '');
                }
            }
            asort($refs);
            foreach (array_slice(array_keys($refs), 0, max(0, count($refs) - $max)) as $sobrante) {
                @unlink(CombinacionFotoIndiceVisualSupport::rutaReferencia((int) $combo->id, (string) $indice['items'][$sobrante]['token']));
                unset($indice['items'][$sobrante]);
            }

            return $indice;
        });

        return [
            'ok' => true,
            'mensaje' => 'Listo: la foto queda como referencia de '.($combo->articulos->sku ?? '').'-'.$combo->codigo.'.',
        ];
    }

    public function rutaReferencia(int $combinacionId, string $token): ?string
    {
        if (! preg_match('/^[a-f0-9]{24}$/', $token)) {
            return null;
        }
        $ruta = CombinacionFotoIndiceVisualSupport::rutaReferencia($combinacionId, $token);

        return is_file($ruta) ? $ruta : null;
    }

    /**
     * @return array{habilitado:bool,cantidad:int,generado_en:?string,path:string,vision:array<string,mixed>,indice_visual:array<string,mixed>,universo:string}
     */
    public function estado(): array
    {
        $indice = CombinacionFotoIndiceSupport::leer();

        return [
            'habilitado' => CombinacionFotoIndiceSupport::habilitado(),
            'cantidad' => (int) ($indice['cantidad'] ?? 0),
            'generado_en' => $indice['generado_en'] ?? null,
            'path' => CombinacionFotoIndiceSupport::pathAbsoluto(),
            'vision' => CombinacionFotoVisionSupport::estado(),
            'indice_visual' => CombinacionFotoIndiceVisualSupport::resumen(),
            'universo' => CombinacionFotoUniversoSupport::etiqueta(),
        ];
    }

    private function urlFotoPublica(string $foto): ?string
    {
        $foto = ArticuloCombinacionFotoSupport::nombreArchivoValido($foto);
        if ($foto === null) {
            return null;
        }
        $foto = ltrim(str_replace(['\\', '..'], ['/', ''], $foto), '/');
        if ($foto === '') {
            return null;
        }
        $public = public_path('storage/imagenes/fotos_articulos/'.$foto);
        if (! is_file($public)) {
            $storage = storage_path('app/public/imagenes/fotos_articulos/'.$foto);
            if (! is_file($storage)) {
                return null;
            }
        }

        return asset('storage/imagenes/fotos_articulos/'.$foto);
    }
}
