<?php

namespace App\Support\Ventas;

use App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda;
use Illuminate\Support\Facades\Cache;

final class ClienteCuentacorrientePreferenciasUsuario
{
    public const MODO_CUENTA_CORRIENTE = 'cuenta_corriente';

    public const MODO_DEUDA = 'deuda';

    private const CACHE_MODO_VISTA = 'cliente-cuentacorriente-modo-vista';

    private const CACHE_MONEDA = 'cliente-cuentacorriente-moneda';

    private const CACHE_EXPRESION = 'cliente-cuentacorriente-expresion';

    private const CACHE_CHEQUES_CARTERA = 'cliente-cuentacorriente-ver-cheques-cartera';

    public static function persistirModoVista(string $modo): void
    {
        if (! self::modoValido($modo)) {
            return;
        }

        Cache::forever(generaKey(self::CACHE_MODO_VISTA), $modo);
    }

    public static function resolverModoVista(?string $modoRequest = null): string
    {
        if ($modoRequest !== null && $modoRequest !== '' && self::modoValido($modoRequest)) {
            return $modoRequest;
        }

        $cached = cache()->get(generaKey(self::CACHE_MODO_VISTA));
        if (is_string($cached) && self::modoValido($cached)) {
            return $cached;
        }

        return self::MODO_CUENTA_CORRIENTE;
    }

    public static function modoValido(string $modo): bool
    {
        return in_array($modo, [self::MODO_CUENTA_CORRIENTE, self::MODO_DEUDA], true);
    }

    public static function persistirMonedaId(?int $monedaId): void
    {
        Cache::forever(generaKey(self::CACHE_MONEDA), $monedaId);
    }

    public static function resolverMonedaId(mixed $valorRequest = null, bool $requestTieneMoneda = false): ?int
    {
        if ($requestTieneMoneda) {
            return CuentacorrienteSaldosPorMoneda::resolverMonedaId($valorRequest);
        }

        $cached = cache()->get(generaKey(self::CACHE_MONEDA));

        return CuentacorrienteSaldosPorMoneda::resolverMonedaId($cached);
    }

    public static function persistirExpresion(string $expresion): void
    {
        Cache::forever(
            generaKey(self::CACHE_EXPRESION),
            CuentacorrienteSaldosPorMoneda::resolverExpresion($expresion)
        );
    }

    public static function resolverExpresion(mixed $valorRequest = null, bool $requestTieneExpresion = false): string
    {
        if ($requestTieneExpresion) {
            return CuentacorrienteSaldosPorMoneda::resolverExpresion($valorRequest);
        }

        $cached = cache()->get(generaKey(self::CACHE_EXPRESION));

        return CuentacorrienteSaldosPorMoneda::resolverExpresion($cached);
    }

    public static function persistirVerChequesCartera(bool $ver): void
    {
        Cache::forever(generaKey(self::CACHE_CHEQUES_CARTERA), $ver ? 1 : 0);
    }

    public static function resolverVerChequesCartera(mixed $valorRequest = null, bool $requestTiene = false): bool
    {
        if ($requestTiene) {
            return self::boolDesdeValor($valorRequest);
        }

        $cached = cache()->get(generaKey(self::CACHE_CHEQUES_CARTERA));

        return self::boolDesdeValor($cached);
    }

    private static function boolDesdeValor(mixed $valor): bool
    {
        if (is_bool($valor)) {
            return $valor;
        }
        if (is_int($valor) || is_float($valor)) {
            return (int) $valor === 1;
        }

        $texto = strtolower(trim((string) $valor));

        return in_array($texto, ['1', 'true', 'on', 'yes', 'si', 'sí'], true);
    }
}
