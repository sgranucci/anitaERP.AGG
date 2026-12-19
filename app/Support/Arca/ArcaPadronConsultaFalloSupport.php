<?php

declare(strict_types=1);

namespace App\Support\Arca;

/**
 * Clasifica fallos de consulta al padrón ARCA (constancia de inscripción).
 * Transporte y CUIT inexistente no son HTTP 500: el primero es 503, el segundo 422.
 */
final class ArcaPadronConsultaFalloSupport
{
    public static function esTransporte(string $mensaje): bool
    {
        return (bool) preg_match(
            '/could not connect to host|failed to load external entity|ssl|timed out|connection refused|error fetching http headers/i',
            $mensaje
        );
    }

    public static function esNegocio(string $mensaje): bool
    {
        return (bool) preg_match(
            '/no existe persona|cuit inv[aá]lida|idPersona|no existe.*cuit|persona inexistente/i',
            $mensaje
        );
    }

    public static function debeReportar(string $mensaje): bool
    {
        return ! self::esTransporte($mensaje) && ! self::esNegocio($mensaje);
    }

    public static function statusHttp(string $mensaje): int
    {
        if (self::esTransporte($mensaje)) {
            return 503;
        }
        if (self::esNegocio($mensaje)) {
            return 422;
        }

        return 500;
    }

    public static function mensajeUsuario(string $mensaje): string
    {
        if (self::esTransporte($mensaje)) {
            return 'Padrón ARCA no disponible por el momento. Reintentá más tarde.';
        }
        if (self::esNegocio($mensaje)) {
            return 'ARCA no tiene esa CUIT en el padrón.';
        }

        return 'Error al consultar padrón ARCA: '.$mensaje;
    }
}
