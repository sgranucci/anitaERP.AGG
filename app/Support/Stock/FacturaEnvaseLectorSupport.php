<?php

declare(strict_types=1);

namespace App\Support\Stock;

/**
 * Lee las unidades por envase que declara un renglón de factura («LEVITE POMELO 6X500», «CAJA X 48»).
 * Reglas puras sobre el texto del OCR. Ante la duda no devuelve nada: un aviso equivocado cuesta
 * más que uno que falta.
 */
final class FacturaEnvaseLectorSupport
{
    /** Los códigos de proveedor más cortos («1», «32») aparecen en cualquier renglón. */
    private const LARGO_MINIMO_CODIGO = 4;

    /** «50X50» o «33X33» es la medida de una bolsa o servilleta; un contenido arranca en 200 cc / gr. */
    private const CONTENIDO_MINIMO = 200;

    private const UNIDADES_MAXIMAS = 200;

    /**
     * Unidades por envase del renglón, o null si no las declara con claridad.
     */
    public static function unidades(string $renglon): ?int
    {
        $texto = self::normalizar($renglon);
        $halladas = [];

        // 6X500, 24X473: unidades por contenido.
        if (preg_match_all('/(?<![\d.,X])(\d{1,3})\s?X\s?(\d{3,4})(?![\d.,])/u', $texto, $m, PREG_SET_ORDER)) {
            foreach ($m as $c) {
                if ((int) $c[2] >= self::CONTENIDO_MINIMO) {
                    $halladas[] = (int) $c[1];
                }
            }
        }

        // CAJA X 48, PACK X 6, 500CC PETX12, LATAX6, 500CC X12.
        if (preg_match_all(
            '/(?:CAJAS?|CJ|PACK|PET|LATAS?|BOT|PAQ|BULTO|CC|ML)\.?\s?X\s?(\d{1,3})(?![\d.,]|\s?(?:GRS?|G|CC|ML|KGS?|K|LTS?|L|MTS?|M|CM)\b)/u',
            $texto,
            $m,
        )) {
            foreach ($m[1] as $n) {
                $halladas[] = (int) $n;
            }
        }

        $halladas = array_values(array_unique(array_filter(
            $halladas,
            static fn (int $n): bool => $n > 1 && $n <= self::UNIDADES_MAXIMAS,
        )));

        return count($halladas) === 1 ? $halladas[0] : null;
    }

    /**
     * Busca el artículo en la factura y devuelve su envase.
     *
     * Lo identifica por el código del proveedor. Si no está cargado, por el precio de la recepción
     * más una palabra de la descripción: las dos cosas juntas, ninguna alcanza sola.
     *
     * @param  list<string>  $codigosProveedor
     * @return array{unidades: int, renglon: string, por: string}|null
     */
    public static function buscar(string $textoFactura, array $codigosProveedor, string $descripcion, float $precio): ?array
    {
        $renglones = preg_split('/\R/u', $textoFactura) ?: [];
        $codigos = array_values(array_filter(
            array_map(static fn ($c): string => mb_strtoupper(trim((string) $c)), $codigosProveedor),
            static fn (string $c): bool => mb_strlen($c) >= self::LARGO_MINIMO_CODIGO,
        ));

        $porCodigo = array_filter($renglones, static fn (string $r): bool => self::contieneCodigo($r, $codigos));
        if ($porCodigo !== []) {
            return self::coincidente($porCodigo, 'codigo');
        }

        $palabras = self::palabras($descripcion);
        if ($precio <= 0 || $palabras === []) {
            return null;
        }

        return self::coincidente(array_filter(
            $renglones,
            static fn (string $r): bool => self::contienePrecioUnitario($r, $precio)
                && array_intersect($palabras, self::palabras($r)) !== [],
        ), 'precio');
    }

    /**
     * Todos los renglones del artículo tienen que declarar el mismo envase (la bonificación va aparte).
     *
     * @param  array<int, string>  $renglones
     * @return array{unidades: int, renglon: string, por: string}|null
     */
    private static function coincidente(array $renglones, string $por): ?array
    {
        $hallado = null;
        foreach ($renglones as $renglon) {
            $unidades = self::unidades($renglon);
            if ($unidades === null) {
                continue;
            }
            if ($hallado !== null && $hallado['unidades'] !== $unidades) {
                return null;
            }
            $hallado ??= [
                'unidades' => $unidades,
                'renglon' => trim((string) preg_replace('/\s+/u', ' ', $renglon)),
                'por' => $por,
            ];
        }

        return $hallado;
    }

    /**
     * @param  list<string>  $codigos
     */
    private static function contieneCodigo(string $renglon, array $codigos): bool
    {
        $texto = mb_strtoupper($renglon);
        foreach ($codigos as $codigo) {
            if (preg_match('/(?<![A-Z0-9.,])'.preg_quote($codigo, '/').'(?![A-Z0-9]|[.,]\d)/u', $texto) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function contienePrecioUnitario(string $renglon, float $precio): bool
    {
        if (! preg_match_all('/\d[\d.,]*[.,]\d{2,4}(?!\d)/u', $renglon, $m)) {
            return false;
        }
        // El último importe es el subtotal: el de otro artículo puede coincidir con este precio.
        array_pop($m[0]);
        foreach ($m[0] as $texto) {
            // El último separador es el decimal, sea coma o punto.
            $corte = max((int) strrpos($texto, ','), (int) strrpos($texto, '.'));
            $valor = (float) (preg_replace('/\D/', '', substr($texto, 0, $corte)).'.'.substr($texto, $corte + 1));
            if (abs($valor - $precio) <= max(0.02, $precio * 0.0001)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function palabras(string $texto): array
    {
        $texto = strtr(mb_strtoupper($texto), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
        preg_match_all('/[A-ZÑ]{4,}/u', $texto, $m);

        return array_values(array_unique(array_diff($m[0], ['CAJA', 'CAJAS', 'PACK', 'LATA', 'UNID', 'UNIDADES'])));
    }

    /** El OCR confunde el cero con la O: «6X5OO». */
    private static function normalizar(string $renglon): string
    {
        $texto = mb_strtoupper(str_replace(['×', '*'], 'X', $renglon));

        return (string) preg_replace_callback(
            '/(?<=\d)O+(?![A-Z])/u',
            static fn (array $m): string => str_repeat('0', strlen($m[0])),
            $texto,
        );
    }
}
