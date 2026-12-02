<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroDiario;

/**
 * Clasifica un asiento en módulo de libro diario (V/C/T/OTROS)
 * según anita_sistema o FKs nativas de subsistema ERP.
 */
final class LibroDiarioModuloSupport
{
    public const VENTAS = 'V';

    public const COMPRAS = 'C';

    public const TESORERIA = 'T';

    public const OTROS = 'OTROS';

    /**
     * @return array<string, string> codigo => etiqueta
     */
    public static function etiquetas(): array
    {
        return [
            self::VENTAS => 'Ventas',
            self::COMPRAS => 'Compras',
            self::TESORERIA => 'Tesorería',
            self::OTROS => 'Manual / otros',
        ];
    }

    /**
     * @param  object|array<string, mixed>  $asiento
     */
    public static function resolver(object|array $asiento): string
    {
        $get = static function (string $key) use ($asiento): mixed {
            if (is_array($asiento)) {
                return $asiento[$key] ?? null;
            }

            return $asiento->{$key} ?? null;
        };

        $sistema = strtoupper(trim((string) ($get('anita_sistema') ?? '')));
        if (in_array($sistema, [self::VENTAS, self::COMPRAS, self::TESORERIA], true)) {
            return $sistema;
        }

        if (self::tieneFk($get, ['venta_id', 'cobranza_id', 'jornada_gastronomia_id', 'rendicion_estacionamiento_caja_id'])) {
            return self::VENTAS;
        }

        if (self::tieneFk($get, ['comprobante_proveedor_id', 'recepcionproveedor_id', 'compra_id'])) {
            return self::COMPRAS;
        }

        if (self::tieneFk($get, ['caja_movimiento_id', 'remesa_id', 'pagoproveedor_id', 'solicitudpago_id'])) {
            return self::TESORERIA;
        }

        return self::OTROS;
    }

    /**
     * @param  callable(string): mixed  $get
     * @param  list<string>  $fks
     */
    private static function tieneFk(callable $get, array $fks): bool
    {
        foreach ($fks as $fk) {
            if ((int) ($get($fk) ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }
}
