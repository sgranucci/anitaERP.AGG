<?php

namespace App\Support\Navegacion;

use Illuminate\Http\Request;

/**
 * URL de la pantalla que abrió un ABM (alta/edición de precio, etc.).
 * Solo acepta una ruta interna del mismo host, nunca el propio ABM de listas o monedas.
 */
final class RetornoLlamadorSupport
{
    public static function desdeRequest(Request $request): string
    {
        $explicito = $request->isMethod('GET')
            ? trim((string) $request->query('retorno', ''))
            : trim((string) $request->input('retorno', ''));

        if ($explicito === '' && $request->isMethod('GET')) {
            $explicito = trim((string) $request->headers->get('referer', ''));
        }

        return self::sanitizar($explicito, $request);
    }

    public static function desdeReferer(Request $request): string
    {
        return self::sanitizar((string) $request->headers->get('referer', ''), $request);
    }

    public static function sanitizar(string $candidata, ?Request $request = null): string
    {
        $candidata = trim($candidata);
        if ($candidata === '' || strlen($candidata) > 2000) {
            return '';
        }

        $lower = strtolower($candidata);
        if (str_starts_with($lower, 'javascript:')
            || str_starts_with($lower, 'data:')
            || str_starts_with($lower, 'vbscript:')) {
            return '';
        }

        $request = $request ?? request();
        if (str_starts_with($candidata, '/') && ! str_starts_with($candidata, '//')) {
            $path = $candidata;
        } else {
            $parts = parse_url($candidata);
            if (! is_array($parts) || empty($parts['host'])) {
                return '';
            }
            if (strcasecmp((string) $parts['host'], (string) $request->getHost()) !== 0) {
                return '';
            }
            $path = (string) ($parts['path'] ?? '/');
            if (! empty($parts['query'])) {
                $path .= '?'.$parts['query'];
            }
        }

        $soloPath = strtok($path, '?') ?: $path;
        if (self::esAbmDeListaOMoneda($soloPath)) {
            return '';
        }

        return $path;
    }

    public static function etiqueta(string $url): string
    {
        if (str_contains($url, '/stock/precio')) {
            return 'Volver al precio';
        }

        return 'Volver';
    }

    private static function esAbmDeListaOMoneda(string $path): bool
    {
        return (bool) preg_match('#/(stock/listaprecio|configuracion/moneda)(/|$)#', $path);
    }
}
