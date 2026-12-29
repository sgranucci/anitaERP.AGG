<?php

declare(strict_types=1);

namespace App\Support\Ayuda;

use App\Support\AyudaManuales;
use App\Support\Seguridad\BuscadorDiccionarioSupport;
use App\Support\Seguridad\BuscadorParecidoSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use ReflectionNamedType;
use Throwable;

/**
 * Buscador de texto completo sobre los manuales del Centro de ayuda.
 *
 * La unidad de resultado es la sección. El índice sale de AyudaManuales::catalogo():
 * un manual nuevo en el catálogo se busca sin tocar esta clase. Se rehace solo cuando
 * cambia un archivo de docs/ o vence la hora (hay manuales que salen de la base).
 */
final class ManualBusquedaSupport
{
    public const LARGO_MAXIMO = 120;

    private const VERSION_INDICE = 3;

    private const CACHE_SEGUNDOS = 3600;

    private const LARGO_EXTRACTO = 260;

    private const SEPARADOR_CELDA = ' · ';

    /** Repeticiones que vale una palabra según dónde está. */
    private const PESO_TITULO = 6;

    private const PESO_MANUAL = 3;

    /** Claves de sección que no son texto para el lector. */
    private const CLAVES_OMITIDAS = ['titulo', 'captura_id', 'capturas_extra', 'herramientas_clave', 'clave', 'icono'];

    /** VACIAS y TERMINACIONES también las usa el buscador de adentro de cada manual (manual-buscador.js). */
    public const VACIAS = [
        'a', 'al', 'ante', 'como', 'con', 'cual', 'cuando', 'de', 'del', 'desde', 'donde', 'e', 'el', 'en', 'es',
        'esta', 'este', 'esto', 'hace', 'hacer', 'hago', 'la', 'las', 'le', 'lo', 'los', 'me', 'mi', 'o', 'para',
        'pero', 'por', 'puedo', 'que', 'quiero', 'se', 'ser', 'si', 'sin', 'son', 'su', 'sus', 'un', 'una', 'unas',
        'unos', 'y',
    ];

    /** Terminaciones, de la más larga a la más corta => largo mínimo de la raíz que queda. */
    public const TERMINACIONES = [
        'aciones' => 3, 'amientos' => 3, 'imientos' => 3, 'amiento' => 3, 'imiento' => 3,
        'iciones' => 3, 'acion' => 3, 'icion' => 3, 'iendo' => 3, 'ando' => 4,
        'ados' => 4, 'adas' => 4, 'idos' => 4, 'idas' => 4, 'ado' => 4, 'ada' => 4, 'ido' => 4, 'ida' => 4,
        'ar' => 3, 'er' => 4, 'ir' => 4, 'as' => 3, 'os' => 3, 'es' => 3, 'an' => 4,
        'a' => 3, 'o' => 3, 'e' => 3, 's' => 3,
    ];

    /**
     * @return array{
     *   consulta: string,
     *   corregida: ?string,
     *   parcial: bool,
     *   total: int,
     *   resultados: list<array{titulo: string, manual: string, icono: string, url: string, extracto: string}>
     * }
     */
    public static function buscar(string $consulta, int $limite = 10, int $desde = 0): array
    {
        $consulta = trim(mb_substr($consulta, 0, self::LARGO_MAXIMO));
        $salida = ['consulta' => $consulta, 'corregida' => null, 'parcial' => false, 'total' => 0, 'resultados' => []];

        $frases = self::frases($consulta);
        $palabras = self::palabrasConsulta($consulta);
        if ($palabras === []) {
            return $salida;
        }

        $indice = self::indice();
        $catalogo = self::catalogoPermitido();
        $secciones = array_filter(
            $indice['secciones'],
            static fn (array $s): bool => isset($catalogo[$s['manual']])
        );
        if ($secciones === []) {
            return $salida;
        }

        // Cada palabra de la consulta se convierte en una o más raíces que existen en los manuales.
        $grupos = [];
        $correcciones = [];
        foreach ($palabras as $palabra) {
            [$raices, $correccion] = self::raicesParaPalabra($palabra, $indice['vocabulario']);
            $grupos[] = $raices;
            if ($correccion !== null) {
                $correcciones[$palabra] = $correccion;
            }
        }
        if ($correcciones !== []) {
            $salida['corregida'] = self::consultaCorregida($consulta, $correcciones);
        }

        $puntajes = self::puntuar($secciones, $grupos, $frases);
        $completos = array_filter($puntajes, static fn (array $p): bool => $p['completo']);
        if ($completos !== []) {
            $puntajes = $completos;
        } elseif ($puntajes !== []) {
            $salida['parcial'] = true;
        }
        uasort($puntajes, static fn (array $a, array $b): int => $b['puntaje'] <=> $a['puntaje']);

        $raices = array_fill_keys(array_merge([], ...$grupos), true);
        $salida['total'] = count($puntajes);
        foreach (array_slice(array_keys($puntajes), $desde, $limite) as $id) {
            $seccion = $secciones[$id];
            $ficha = $catalogo[$seccion['manual']];
            $bloque = self::mejorBloque($seccion['bloques'], $raices, $frases);
            $salida['resultados'][] = [
                'titulo' => $seccion['titulo'],
                'manual' => (string) $ficha['modulo'],
                'icono' => (string) $ficha['icono'],
                'url' => $ficha['url'].self::ancla($seccion, $bloque, $secciones),
                'extracto' => self::extracto($bloque, $raices),
            ];
        }

        return $salida;
    }

    /**
     * Texto escapado, con las palabras buscadas en <mark>.
     *
     * @param  array<string, true>  $raices
     */
    private static function extracto(string $texto, array $raices): string
    {
        if (mb_strlen($texto) > self::LARGO_EXTRACTO) {
            $inicio = 0;
            if (preg_match_all('/[\p{L}\p{N}]+/u', $texto, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$palabra, $byte]) {
                    if (isset($raices[self::raiz(BuscadorDiccionarioSupport::normalizar($palabra))])) {
                        $inicio = max(0, mb_strlen(substr($texto, 0, $byte)) - 70);
                        break;
                    }
                }
            }
            if ($inicio > 0) {
                $espacio = mb_strpos($texto, ' ', $inicio);
                $inicio = $espacio === false ? $inicio : $espacio + 1;
            }
            $recorte = mb_substr($texto, $inicio, self::LARGO_EXTRACTO);
            if ($inicio + mb_strlen($recorte) < mb_strlen($texto)) {
                $corte = mb_strrpos($recorte, ' ');
                $recorte = ($corte ? mb_substr($recorte, 0, $corte) : $recorte).'…';
            }
            $texto = ($inicio > 0 ? '…' : '').$recorte;
        }

        $html = '';
        foreach (preg_split('/([\p{L}\p{N}]+)/u', $texto, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $parte) {
            $marcar = $i % 2 === 1 && isset($raices[self::raiz(BuscadorDiccionarioSupport::normalizar($parte))]);
            $html .= $marcar ? '<mark>'.e($parte).'</mark>' : e($parte);
        }

        return $html;
    }

    /**
     * BM25 por sección. Suma si las palabras aparecen seguidas y si están en el título.
     *
     * @param  array<int, array<string, mixed>>  $secciones
     * @param  list<list<string>>  $grupos
     * @param  list<string>  $frases
     * @return array<int, array{puntaje: float, completo: bool}>
     */
    private static function puntuar(array $secciones, array $grupos, array $frases): array
    {
        $total = count($secciones);
        $promedio = max(1.0, array_sum(array_column($secciones, 'largo')) / $total);

        $apariciones = [];
        $documentos = array_fill(0, count($grupos), 0);
        foreach ($secciones as $id => $seccion) {
            foreach ($frases as $frase) {
                if (! str_contains($seccion['plano'], ' '.$frase.' ')) {
                    continue 2;
                }
            }
            foreach ($grupos as $g => $raices) {
                $tf = 0;
                foreach ($raices as $raiz) {
                    $tf += $seccion['raices'][$raiz] ?? 0;
                }
                if ($tf > 0) {
                    $apariciones[$id][$g] = $tf;
                    $documentos[$g]++;
                }
            }
        }

        $idf = array_map(
            static fn (int $df): float => log(1 + ($total - $df + 0.5) / ($df + 0.5)),
            $documentos
        );
        $pares = [];
        for ($g = 0; $g < count($grupos) - 1; $g++) {
            $pares[] = [$grupos[$g], $grupos[$g + 1]];
        }

        $puntajes = [];
        foreach ($apariciones as $id => $tfs) {
            $seccion = $secciones[$id];
            $puntaje = 0.0;
            $enTitulo = 0;
            foreach ($tfs as $g => $tf) {
                $norma = 1.2 * (0.35 + 0.65 * $seccion['largo'] / $promedio);
                $puntaje += $idf[$g] * ($tf * 2.2) / ($tf + $norma);
                foreach ($grupos[$g] as $raiz) {
                    if (str_contains($seccion['titulo_raices'], ' '.$raiz.' ')) {
                        $enTitulo++;
                        break;
                    }
                }
            }
            foreach ($pares as [$a, $b]) {
                foreach ($a as $x) {
                    foreach ($b as $y) {
                        if (str_contains($seccion['secuencia'], ' '.$x.' '.$y.' ')) {
                            $puntaje *= 1.15;
                            break 2;
                        }
                    }
                }
            }
            $cobertura = count($tfs) / count($grupos);
            $puntaje *= $cobertura ** 2 * (1 + 0.5 * $enTitulo / count($grupos));
            $puntajes[$id] = ['puntaje' => $puntaje, 'completo' => count($tfs) === count($grupos)];
        }

        return $puntajes;
    }

    /**
     * Raíces del vocabulario para una palabra: exacta, por comienzo («concil») o por parecido («chuque»).
     *
     * @param  array<string, array{0: string, 1: int}>  $vocabulario  raíz => [palabra más usada, veces]
     * @return array{0: list<string>, 1: ?string}  raíces y palabra corregida
     */
    private static function raicesParaPalabra(string $palabra, array $vocabulario): array
    {
        $raiz = self::raiz($palabra);
        $propias = $vocabulario[$raiz][1] ?? 0;
        if ($propias > 0 && (strlen($palabra) < 4 || ctype_digit($palabra))) {
            return [[$raiz], null];
        }

        if (strlen($palabra) >= 3) {
            $porComienzo = $propias > 0 ? [$raiz => $propias] : [];
            foreach ($vocabulario as $candidata => [, $veces]) {
                $candidata = (string) $candidata;
                // Una palabra que ya existe solo se completa con otra mucho más usada: «cheq» (e-cheq) → cheque.
                if (str_starts_with($candidata, $palabra) && $veces > $propias * 5) {
                    $porComienzo[$candidata] = $veces;
                }
            }
            if ($porComienzo !== []) {
                arsort($porComienzo);

                return [array_map('strval', array_slice(array_keys($porComienzo), 0, 8)), null];
            }
        }

        if (strlen($palabra) >= 4 && ! ctype_digit($palabra)) {
            $mejor = null;
            $mejorOrden = [99, 0];
            foreach ($vocabulario as $candidata => [$forma, $veces]) {
                if (strlen($forma) < 4 || ctype_digit($forma)) {
                    continue;
                }
                $distancia = self::distancia($palabra, $forma);
                if ($distancia <= (strlen($palabra) >= 7 ? 2 : 1) && [$distancia, -$veces] < $mejorOrden) {
                    $mejor = [(string) $candidata, $forma];
                    $mejorOrden = [$distancia, -$veces];
                }
            }
            if ($mejor !== null) {
                return [[$mejor[0]], $mejor[1]];
            }
        }

        return [[$raiz], null];
    }

    private static function distancia(string $a, string $b): int
    {
        if (abs(strlen($a) - strlen($b)) > 2 || $a[0] !== $b[0]) {
            return 99;
        }

        // El parecido del buscador general reconoce letras cambiadas de lugar pero exige el mismo comienzo.
        return min(levenshtein($a, $b), BuscadorParecidoSupport::distancia($a, $b));
    }

    /**
     * @param  array<string, string>  $correcciones
     */
    private static function consultaCorregida(string $consulta, array $correcciones): string
    {
        return (string) preg_replace_callback(
            '/[\p{L}\p{N}]+/u',
            static fn (array $m): string => $correcciones[BuscadorDiccionarioSupport::normalizar($m[0])] ?? $m[0],
            $consulta
        );
    }

    /**
     * El bloque (párrafo, renglón de tabla, ítem) con más palabras distintas de la consulta.
     *
     * @param  list<string>  $bloques
     * @param  array<string, true>  $raices
     * @param  list<string>  $frases
     */
    private static function mejorBloque(array $bloques, array $raices, array $frases): string
    {
        $mejor = $bloques[0] ?? '';
        $mejorPuntaje = 0;
        foreach ($bloques as $bloque) {
            $plano = BuscadorDiccionarioSupport::normalizar($bloque);
            $presentes = [];
            foreach (explode(' ', $plano) as $palabra) {
                $raiz = self::raiz($palabra);
                if (isset($raices[$raiz])) {
                    $presentes[$raiz] = true;
                }
            }
            $puntaje = count($presentes) * 10;
            foreach ($frases as $frase) {
                $puntaje += str_contains(' '.$plano.' ', ' '.$frase.' ') ? 100 : 0;
            }
            // A igual cantidad de palabras gana el texto con contexto sobre una celda suelta.
            $puntaje += $puntaje > 0 && mb_strlen($bloque) >= 60 ? 1 : 0;
            if ($puntaje > $mejorPuntaje) {
                $mejor = $bloque;
                $mejorPuntaje = $puntaje;
            }
        }

        return $mejor;
    }

    /**
     * #cap-N y, si el texto es único en ese manual, el fragmento que el navegador resalta al abrir.
     *
     * @param  array<string, mixed>  $seccion
     * @param  array<int, array<string, mixed>>  $secciones
     */
    private static function ancla(array $seccion, string $bloque, array $secciones): string
    {
        if ($seccion['ancla'] === null) {
            return '';
        }

        $ancla = '#cap-'.$seccion['ancla'];
        $celda = '';
        foreach (explode(self::SEPARADOR_CELDA, $bloque) as $parte) {
            if (str_word_count(BuscadorDiccionarioSupport::normalizar($parte)) >= 4) {
                $celda = $parte;
                break;
            }
        }
        if ($celda === '') {
            return $ancla;
        }

        $inicio = implode(' ', array_slice(explode(' ', $celda), 0, 8));
        $plano = BuscadorDiccionarioSupport::normalizar($inicio);
        $veces = 0;
        foreach ($secciones as $otra) {
            if ($otra['manual'] === $seccion['manual']) {
                $veces += substr_count($otra['plano'], ' '.$plano.' ');
            }
        }

        return $veces === 1
            ? $ancla.':~:text='.str_replace('-', '%2D', rawurlencode($inicio))
            : $ancla;
    }

    /**
     * @return list<string>  frases entre comillas, normalizadas
     */
    private static function frases(string $consulta): array
    {
        preg_match_all('/["“”«]([^"“”«»]+)["“”»]/u', $consulta, $m);

        return array_values(array_filter(array_map(
            static fn (string $f): string => BuscadorDiccionarioSupport::normalizar($f),
            $m[1]
        )));
    }

    /**
     * @return list<string>
     */
    private static function palabrasConsulta(string $consulta): array
    {
        $todas = array_values(array_unique(array_filter(
            explode(' ', BuscadorDiccionarioSupport::normalizar($consulta)),
            static fn (string $p): bool => $p !== ''
        )));
        $utiles = array_values(array_diff($todas, self::VACIAS));

        return array_slice($utiles, 0, 12);
    }

    /**
     * Manuales del catálogo que este usuario puede abrir.
     *
     * @return array<string, array<string, mixed>>  clave de manual => ficha del catálogo
     */
    private static function catalogoPermitido(): array
    {
        $permitidos = [];
        foreach (AyudaManuales::catalogo() as $ficha) {
            if (empty($ficha['disponible'])) {
                continue;
            }
            $permisos = $ficha['permisos'] ?? [];
            if ($permisos !== [] && ! array_filter($permisos, static fn (string $p): bool => (bool) can($p, false))) {
                continue;
            }
            $permitidos[self::claveManual($ficha)] = $ficha;
        }

        return $permitidos;
    }

    /**
     * Ruta sin dominio ni carpeta de instalación (/anitaERP/public): así la reconoce el router
     * y el índice se comparte entre el acceso interno y el externo.
     *
     * @param  array<string, mixed>  $ficha
     */
    private static function claveManual(array $ficha): string
    {
        $raiz = rtrim(url('/'), '/');
        $url = (string) $ficha['url'];

        return str_starts_with($url, $raiz) ? substr($url, strlen($raiz)) : $url;
    }

    /**
     * @return array{secciones: array<int, array<string, mixed>>, vocabulario: array<string, array{0: string, 1: int}>}
     */
    private static function indice(): array
    {
        return Cache::remember(
            'ayuda.manuales.busqueda.'.self::firma(),
            self::CACHE_SEGUNDOS,
            static fn (): array => self::construirIndice()
        );
    }

    private static function firma(): string
    {
        $archivos = array_merge(
            glob(base_path('docs/manual-*/*.php')) ?: [],
            glob(base_path('docs/guia*/*.{php,html}'), GLOB_BRACE) ?: [],
            [app_path('Support/AyudaManuales.php')]
        );
        $partes = [self::VERSION_INDICE, (string) config('app.empresa')];
        foreach ($archivos as $archivo) {
            $partes[] = $archivo.':'.@filemtime($archivo);
        }

        return md5(implode('|', $partes));
    }

    /**
     * @return array{secciones: array<int, array<string, mixed>>, vocabulario: array<string, array{0: string, 1: int}>}
     */
    private static function construirIndice(): array
    {
        $secciones = [];
        $formas = [];
        foreach (AyudaManuales::catalogo() as $ficha) {
            if (empty($ficha['disponible'])) {
                continue;
            }
            try {
                $contenido = self::seccionesDelManual(self::claveManual($ficha));
            } catch (Throwable $e) {
                // Un manual roto no deja sin buscador a los demás.
                report($e);

                continue;
            }

            // El manual entero también es un resultado: su nombre y su resumen, sin ancla.
            array_unshift($contenido, [
                'titulo' => (string) $ficha['modulo'],
                'bloques' => [self::limpiar((string) $ficha['bajada'])],
                'ancla' => null,
            ]);
            $manualRaices = self::secuenciaRaices(BuscadorDiccionarioSupport::normalizar((string) $ficha['modulo']));
            foreach ($contenido as $seccion) {
                $secciones[] = self::indexarSeccion($seccion, self::claveManual($ficha), $manualRaices, $formas);
            }
        }

        $vocabulario = [];
        foreach ($formas as $raiz => $palabras) {
            arsort($palabras);
            $vocabulario[$raiz] = [(string) array_key_first($palabras), array_sum($palabras)];
        }

        return ['secciones' => $secciones, 'vocabulario' => $vocabulario];
    }

    /**
     * @param  array{titulo: string, bloques: list<string>, ancla: ?int}  $seccion
     * @param  list<string>  $manualRaices
     * @param  array<string, array<string, int>>  $formas
     * @return array<string, mixed>
     */
    private static function indexarSeccion(array $seccion, string $manual, array $manualRaices, array &$formas): array
    {
        $titulo = BuscadorDiccionarioSupport::normalizar($seccion['titulo']);
        // «|» corta la secuencia: el final de un párrafo y el comienzo del otro no son palabras seguidas.
        $cuerpo = array_map(
            static fn (string $b): string => BuscadorDiccionarioSupport::normalizar($b),
            $seccion['bloques']
        );
        $plano = ' '.implode(' | ', array_merge([$titulo], $cuerpo)).' ';

        foreach (explode(' ', $plano) as $palabra) {
            if ($palabra !== '' && $palabra !== '|' && ! in_array($palabra, self::VACIAS, true)) {
                $raiz = self::raiz($palabra);
                $formas[$raiz][$palabra] = ($formas[$raiz][$palabra] ?? 0) + 1;
            }
        }

        $tituloRaices = self::secuenciaRaices($titulo);
        $secuencia = $tituloRaices;
        foreach ($cuerpo as $bloque) {
            $secuencia[] = '|';
            array_push($secuencia, ...self::secuenciaRaices($bloque));
        }

        $veces = array_count_values($secuencia);
        unset($veces['|']);
        $largo = array_sum($veces);
        foreach ($tituloRaices as $raiz) {
            $veces[$raiz] += self::PESO_TITULO;
        }
        foreach (array_unique($manualRaices) as $raiz) {
            $veces[$raiz] = ($veces[$raiz] ?? 0) + self::PESO_MANUAL;
        }

        return [
            'manual' => $manual,
            'titulo' => $seccion['titulo'],
            'ancla' => $seccion['ancla'],
            'bloques' => $seccion['bloques'],
            'plano' => $plano,
            'titulo_raices' => ' '.implode(' ', $tituloRaices).' ',
            'secuencia' => ' '.implode(' ', $secuencia).' ',
            'raices' => $veces,
            'largo' => $largo,
        ];
    }

    /**
     * Las secciones tal como las recibe la pantalla: el controlador de la ruta declara el servicio del manual.
     *
     * @return list<array{titulo: string, bloques: list<string>, ancla: ?int}>
     */
    private static function seccionesDelManual(string $rutaManual): array
    {
        $ruta = Route::getRoutes()->match(Request::create($rutaManual, 'GET'));
        if ($ruta->getName() === 'guia_paso_a_paso') {
            return self::seccionesDeGuia((string) $ruta->parameter('slug'));
        }

        $constructor = (new ReflectionClass($ruta->getControllerClass()))->getConstructor();
        $servicio = null;
        foreach ($constructor?->getParameters() ?? [] as $parametro) {
            $tipo = $parametro->getType();
            if ($tipo instanceof ReflectionNamedType && ! $tipo->isBuiltin() && method_exists($tipo->getName(), 'meta')) {
                $servicio = app($tipo->getName());
                break;
            }
        }
        if ($servicio === null) {
            return [];
        }

        $secciones = [];
        foreach ($servicio->meta()['secciones'] ?? [] as $i => $seccion) {
            $bloques = [];
            self::juntarTexto($seccion, $bloques);
            $secciones[] = [
                'titulo' => self::limpiar((string) ($seccion['titulo'] ?? '')),
                'bloques' => $bloques,
                'ancla' => (int) $i,
            ];
        }

        return $secciones;
    }

    /**
     * Párrafos, ítems, notas, renglones de tabla y herramientas, en el orden del manual.
     *
     * @param  array<int|string, mixed>  $nodo
     * @param  list<string>  $bloques
     */
    private static function juntarTexto(array $nodo, array &$bloques): void
    {
        foreach ($nodo as $clave => $valor) {
            if (is_string($clave) && in_array($clave, self::CLAVES_OMITIDAS, true)) {
                continue;
            }
            if (is_scalar($valor)) {
                $bloques[] = self::limpiar((string) $valor);

                continue;
            }
            if (! is_array($valor)) {
                continue;
            }

            $escalares = array_filter($valor, 'is_scalar');
            $esRenglon = $escalares !== [] && count($escalares) === count($valor)
                && is_int($clave);
            if ($esRenglon || $clave === 'headers') {
                $bloques[] = self::limpiar(implode(
                    self::SEPARADOR_CELDA,
                    array_filter(array_map('strval', $escalares), static fn (string $t): bool => trim($t) !== '')
                ));

                continue;
            }
            self::juntarTexto($valor, $bloques);
        }

        $bloques = array_values(array_filter($bloques, static fn (string $b): bool => $b !== ''));
    }

    /**
     * Las guías son HTML con los pasos en `const STEPS = […]` (cada uno con su captura en base64).
     *
     * @return list<array{titulo: string, bloques: list<string>, ancla: ?int}>
     */
    private static function seccionesDeGuia(string $slug): array
    {
        $archivo = GuiaPasoAPasoCatalogo::rutaArchivo($slug);
        if ($archivo === null) {
            return [];
        }

        $secciones = [];
        foreach (file($archivo) ?: [] as $linea) {
            if (! str_starts_with(ltrim($linea), 'const STEPS')) {
                continue;
            }
            $json = rtrim(trim(substr($linea, (int) strpos($linea, '['))), ';');
            foreach ((array) json_decode($json, true) as $i => $paso) {
                $secciones[] = [
                    'titulo' => 'Paso '.($i + 1).'. '.self::limpiar((string) ($paso['title'] ?? '')),
                    'bloques' => array_values(array_filter([self::limpiar((string) ($paso['text'] ?? ''))])),
                    'ancla' => null,
                ];
            }
            break;
        }

        return $secciones;
    }

    private static function limpiar(string $texto): string
    {
        $texto = html_entity_decode(strip_tags($texto), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    /**
     * @return list<string>
     */
    private static function secuenciaRaices(string $plano): array
    {
        $raices = [];
        foreach (explode(' ', $plano) as $palabra) {
            if ($palabra !== '' && ! in_array($palabra, self::VACIAS, true)) {
                $raices[] = self::raiz($palabra);
            }
        }

        return $raices;
    }

    /**
     * anular, anulación, anulado y anula comparten «anul». Recibe la palabra ya normalizada.
     */
    private static function raiz(string $palabra): string
    {
        if (ctype_digit($palabra)) {
            return $palabra;
        }
        foreach (self::TERMINACIONES as $terminacion => $minimo) {
            if (strlen($palabra) - strlen($terminacion) >= $minimo && str_ends_with($palabra, $terminacion)) {
                return substr($palabra, 0, -strlen($terminacion));
            }
        }

        return $palabra;
    }
}
