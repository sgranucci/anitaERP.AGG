<?php

namespace App\Support\Stock;

use App\Models\Stock\Combinacion;
use Illuminate\Database\Eloquent\Builder;

/**
 * Arma candidatos del catálogo a partir de atributos de visión, dentro del universo
 * configurado (CombinacionFotoUniversoSupport). Incluye combinaciones aunque falte el JPG.
 */
final class CombinacionFotoCandidatosCatalogoSupport
{
    /**
     * @param  array<string,mixed>  $atributos
     * @return list<array{
     *   combinacion_id:int,
     *   articulo_id:int,
     *   sku:string,
     *   codigo:string,
     *   nombre:string,
     *   descripcion:string,
     *   foto:string,
     *   path:?string,
     *   score_txt:int,
     *   tiene_foto:bool
     * }>
     */
    public static function buscar(array $atributos, ?int $limit = null): array
    {
        $limit = $limit ?? max(8, min(40, (int) config('combinacion_busqueda_foto.vision_candidatos_pool', 24)));
        $tipoLikes = self::likesTipo($atributos);
        $colorTokens = self::tokensColor($atributos);
        $extraTokens = self::tokensExtra($atributos);
        $queryBlob = self::textoConsulta($atributos);

        $base = static function () {
            return CombinacionFotoUniversoSupport::aplicar(
                Combinacion::query()
                    ->select(['combinacion.id', 'combinacion.articulo_id', 'combinacion.codigo', 'combinacion.nombre', 'combinacion.foto'])
                    ->join('articulo', 'articulo.id', '=', 'combinacion.articulo_id')
                    ->with(['articulos:id,sku,descripcion'])
            );
        };

        /** @var array<int,\App\Models\Stock\Combinacion> $porId */
        $porId = [];

        // 1) Tokens distintivos primero
        $tokensFuertes = [];
        foreach ($extraTokens as $tok) {
            if (mb_strlen($tok) >= 4) {
                $tokensFuertes[] = $tok;
            }
        }
        $tokensFuertes = array_slice(array_values(array_unique($tokensFuertes)), 0, 12);
        foreach ($tokensFuertes as $tok) {
            foreach ($base()->where(function (Builder $w) use ($tok) {
                $w->where('combinacion.nombre', 'like', '%'.$tok.'%')
                    ->orWhere('articulo.descripcion', 'like', '%'.$tok.'%');
            })->limit(100)->get() as $c) {
                $porId[(int) $c->id] = $c;
            }
        }

        // 2) Tipo + color
        $query = $base()->where(function (Builder $w) use ($tipoLikes, $colorTokens) {
            $tiene = false;
            foreach ($tipoLikes as $like) {
                $tiene = true;
                $w->orWhere('articulo.descripcion', 'like', $like);
            }
            foreach (array_slice($colorTokens, 0, 10) as $tok) {
                $tiene = true;
                $w->orWhere('combinacion.nombre', 'like', '%'.$tok.'%');
            }
            if (! $tiene) {
                $w->whereRaw('1 = 0');
            }
        });
        foreach ($query->limit(500)->get() as $c) {
            $porId[(int) $c->id] = $c;
        }

        $scored = [];
        foreach ($porId as $c) {
            $sku = (string) ($c->articulos->sku ?? '');
            $desc = mb_strtoupper((string) ($c->articulos->descripcion ?? ''));
            $nombre = mb_strtoupper((string) ($c->nombre ?? ''));
            $blob = $desc.' '.$nombre;
            $score = 0;

            foreach ($tipoLikes as $like) {
                $tok = trim($like, '%');
                if ($tok !== '' && str_contains($desc, $tok)) {
                    $score += 3;
                    break;
                }
            }

            foreach ($colorTokens as $tok) {
                if (str_contains($nombre, $tok)) {
                    $score += 4;
                } elseif (str_contains($blob, $tok)) {
                    $score += 1;
                }
            }

            foreach ($extraTokens as $tok) {
                if (mb_strlen($tok) < 3) {
                    continue;
                }
                if (str_contains($nombre, $tok)) {
                    $score += 6;
                } elseif (str_contains($desc, $tok)) {
                    $score += 5;
                } elseif (str_contains($blob, $tok)) {
                    $score += 1;
                }
            }

            // Señales fuertes de silueta
            if (str_contains($queryBlob, 'TEXAN') || str_contains($queryBlob, 'WESTERN') || str_contains($queryBlob, 'CAÑA ALTA') || str_contains($queryBlob, 'CANA ALTA')) {
                if (str_contains($desc, 'TEXAN') || str_contains($desc, 'BOTA ALTA') || str_contains($desc, 'BOTA LARGA') || str_contains($desc, 'RODEO')) {
                    $score += 12;
                }
                if (str_contains($desc, 'PANTUBOTA') || str_contains($desc, 'BOTINETA')) {
                    $score -= 10;
                }
            }
            if (str_contains($queryBlob, 'FLOR')) {
                if (str_contains($blob, 'FLOR')) {
                    $score += 12;
                } elseif (str_contains($blob, 'STRASS') || str_contains($blob, 'BRILL')) {
                    // strass genérico ≠ flores en tira
                    $score += 2;
                }
            } elseif (str_contains($queryBlob, 'STRASS') || str_contains($queryBlob, 'PEDRER')) {
                if (str_contains($blob, 'STRASS') || str_contains($blob, 'PEDRER') || str_contains($blob, 'BRILL')) {
                    $score += 10;
                }
            }

            $tipo = mb_strtolower((string) ($atributos['tipo'] ?? ''));
            if (str_contains($tipo, 'sand') && (
                str_contains($desc, 'TENNIS') || str_contains($desc, 'BOTA') || str_contains($desc, 'BOTIN')
                || str_contains($desc, 'ZUECO') || str_contains($desc, 'CINTO') || str_contains($desc, 'BOLSO')
            )) {
                $score -= 8;
            }
            if ((str_contains($tipo, 'bota') || str_contains($tipo, 'botin')) && str_contains($desc, 'SAND')) {
                $score -= 6;
            }

            if ($score <= 0) {
                continue;
            }

            $enDisco = ArticuloCombinacionFotoSupport::nombreEnDisco(
                (string) ($c->foto ?? ''),
                $sku,
                (string) ($c->codigo ?? '')
            );
            $path = $enDisco !== null ? ArticuloCombinacionFotoSupport::rutaDesdeNombreEnDisco($enDisco) : null;
            $fotoNombre = $enDisco ?? trim((string) ($c->foto ?? ''));

            $scored[] = [
                'combinacion_id' => (int) $c->id,
                'articulo_id' => (int) $c->articulo_id,
                'sku' => $sku,
                'codigo' => (string) ($c->codigo ?? ''),
                'nombre' => (string) ($c->nombre ?? ''),
                'descripcion' => (string) ($c->articulos->descripcion ?? ''),
                'foto' => $fotoNombre !== '' ? basename($fotoNombre) : '',
                'path' => $path,
                'score_txt' => $score,
                'tiene_foto' => $path !== null,
            ];
        }

        // Con foto primero a igual score (mejor para rankeo visión), pero no descartar sin foto
        usort($scored, static function ($a, $b) {
            if ($a['score_txt'] !== $b['score_txt']) {
                return $b['score_txt'] <=> $a['score_txt'];
            }

            return ((int) $b['tiene_foto']) <=> ((int) $a['tiene_foto']);
        });

        $out = [];
        $skuCount = [];
        foreach ($scored as $row) {
            $skuKey = $row['sku'] !== '' ? $row['sku'] : ('id:'.$row['combinacion_id']);
            $skuCount[$skuKey] = ($skuCount[$skuKey] ?? 0) + 1;
            if ($skuCount[$skuKey] > 2) {
                continue;
            }
            $out[] = $row;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param  array<string,mixed>  $atributos
     */
    private static function textoConsulta(array $atributos): string
    {
        $chunks = [
            (string) ($atributos['tipo'] ?? ''),
            (string) ($atributos['estilo'] ?? ''),
            (string) ($atributos['descripcion_corta'] ?? ''),
            (string) ($atributos['consulta_sugerida'] ?? ''),
        ];
        if (isset($atributos['detalles_distintivos']) && is_array($atributos['detalles_distintivos'])) {
            foreach ($atributos['detalles_distintivos'] as $d) {
                $chunks[] = (string) $d;
            }
        }

        return mb_strtoupper(implode(' ', $chunks));
    }

    /**
     * @param  array<string,mixed>  $atributos
     * @return list<string>
     */
    private static function likesTipo(array $atributos): array
    {
        $tipo = mb_strtolower((string) ($atributos['tipo'] ?? ''));
        $estilo = mb_strtolower((string) ($atributos['estilo'] ?? ''));
        $genero = mb_strtolower((string) ($atributos['genero'] ?? ''));
        $blob = $tipo.' '.$estilo.' '.mb_strtolower((string) ($atributos['descripcion_corta'] ?? '').' '.(string) ($atributos['consulta_sugerida'] ?? ''));

        $likes = [];
        $esTexanaAlta = str_contains($blob, 'texan') || str_contains($blob, 'western')
            || str_contains($blob, 'caña alta') || str_contains($blob, 'cana alta')
            || str_contains($blob, 'slouch') || str_contains($blob, 'bota alta') || str_contains($blob, 'bota larga');

        if ($esTexanaAlta) {
            // No meter PANTUBOTA: contamina el pool
            $likes = ['%TEXAN%', '%BOTA ALTA%', '%BOTA LARGA%', '%RODEO%', '%BOTA%'];
        } elseif (str_contains($blob, 'bota') || str_contains($blob, 'botin')) {
            $likes = ['%BOTA%', '%BOTIN%', '%TEXAN%'];
        } elseif (str_contains($blob, 'sand') || str_contains($blob, 'ojota') || str_contains($blob, 'chancla')) {
            $likes = ['%SAND%', '%OJOTA%', '%CHANCLA%', '%CATA%', '%BIRKEN%', '%RAQUEL%'];
        } elseif (str_contains($blob, 'zapa') || str_contains($blob, 'sneak') || str_contains($blob, 'tennis') || str_contains($blob, 'deport')) {
            $likes = ['%ZAPA%', '%TENNIS%', '%SPORT%', '%URBAN%'];
        }

        if (in_array($genero, ['nino', 'nina', 'niño', 'niña'], true) || str_contains($blob, 'infantil') || str_contains($blob, 'nena')) {
            $likes = array_merge($likes, ['%NENA%', '%NENE%', '%INFANT%', '%BEBE%', '%CATA%', '%LENA%']);
        }

        return array_values(array_unique($likes));
    }

    /**
     * @param  array<string,mixed>  $atributos
     * @return list<string>
     */
    private static function tokensColor(array $atributos): array
    {
        $partes = [(string) ($atributos['color_principal'] ?? '')];
        if (isset($atributos['colores_secundarios']) && is_array($atributos['colores_secundarios'])) {
            foreach ($atributos['colores_secundarios'] as $c) {
                $partes[] = (string) $c;
            }
        }
        $texto = mb_strtoupper(implode(' ', $partes));
        $mapa = [
            'NEGRO' => ['NEGRO', 'BLACK', 'NERO'],
            'BLANCO' => ['BLANCO', 'WHITE', 'OFF WHITE', 'OFFWHITE'],
            'ROSA' => ['ROSA', 'ROSADO', 'PINK', 'FUCSIA', 'FUCHSIA'],
            'BEIGE' => ['BEIGE', 'NUDE', 'VISON', 'VISÓN', 'TAUPE', 'ARENA', 'CREMA', 'ECRU', 'CRUDO', 'SUELA', 'CANELA'],
            'MARRON' => ['MARRON', 'MARRÓN', 'CUOIO', 'CHOCOLATE', 'CAFE', 'CAFÉ'],
            'GRIS' => ['GRIS', 'GRAY', 'GREY', 'CINZA'],
            'AZUL' => ['AZUL', 'BLUE', 'NAVY', 'MARINO'],
            'ROJO' => ['ROJO', 'RED', 'BORDO', 'BORDÓ'],
            'DORADO' => ['DORADO', 'ORO', 'GOLD'],
            'PLATEADO' => ['PLATEADO', 'PLATA', 'SILVER'],
        ];

        $out = [];
        foreach ($mapa as $canon => $sinons) {
            foreach ($sinons as $s) {
                if (str_contains($texto, mb_strtoupper($s))) {
                    foreach ($sinons as $add) {
                        $out[] = mb_strtoupper($add);
                    }
                    $out[] = $canon;
                    break;
                }
            }
        }

        foreach (preg_split('/[\s,\/\-]+/u', $texto) ?: [] as $tok) {
            $tok = trim($tok);
            if (mb_strlen($tok) >= 3) {
                $out[] = $tok;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  array<string,mixed>  $atributos
     * @return list<string>
     */
    private static function tokensExtra(array $atributos): array
    {
        $chunks = [
            (string) ($atributos['estilo'] ?? ''),
            (string) ($atributos['marca_visible'] ?? ''),
            (string) ($atributos['descripcion_corta'] ?? ''),
            (string) ($atributos['consulta_sugerida'] ?? ''),
        ];
        if (isset($atributos['detalles_distintivos']) && is_array($atributos['detalles_distintivos'])) {
            foreach ($atributos['detalles_distintivos'] as $d) {
                $chunks[] = (string) $d;
            }
        }

        $texto = mb_strtoupper(implode(' ', $chunks));
        $prioridad = [
            'TEXANA', 'WESTERN', 'FRUNC', 'SLOUCH', 'CAÑA', 'CANA',
            'FLATFORM', 'PLATAFORMA', 'PEDRER', 'STRASS', 'BRILL', 'FLOR',
            'ESTRELL', 'VELCRO', 'GLITTER', 'CHUNKY', 'TIRA',
            'FERLI', 'FOOTY', 'CATA', 'RAQUEL',
        ];
        $out = [];
        foreach ($prioridad as $p) {
            if (str_contains($texto, $p)) {
                $out[] = $p;
            }
        }
        if (str_contains($texto, 'ESTRELL')) {
            $out[] = 'ESTRELLA';
            $out[] = 'ESTRELLAS';
        }
        if (str_contains($texto, 'PEDRER') || str_contains($texto, 'STRASS') || str_contains($texto, 'BRILL')) {
            $out[] = 'STRASS';
            $out[] = 'PEDRERIA';
            $out[] = 'BRILL';
        }
        if (str_contains($texto, 'FLOR')) {
            $out[] = 'FLOR';
            $out[] = 'FLORAL';
            $out[] = 'FLORES';
        }
        if (str_contains($texto, 'TEXAN') || str_contains($texto, 'WESTERN')) {
            $out[] = 'TEXANA';
            $out[] = 'TEXAN';
        }
        foreach (preg_split('/[\s,.;:\/\-]+/u', $texto) ?: [] as $tok) {
            $tok = trim($tok);
            if (mb_strlen($tok) >= 4 && ! in_array($tok, ['CON', 'PARA', 'TIPO', 'COLOR', 'ESTILO', 'MUJER', 'NENA'], true)) {
                $out[] = $tok;
            }
        }

        return array_values(array_unique($out));
    }
}
