<?php

namespace App\Support\Stock;

class RecepcionProveedorEstados
{
    public const BORRADOR = 'BORRADOR';

    public const CONFIRMADA = 'CONFIRMADA';

    public const ANULADA = 'ANULADA';

    /** Filtro de listado: todas las recepciones. */
    public const FILTRO_TODOS = 'todos';

    /** @return list<string> */
    public static function todos(): array
    {
        return [self::BORRADOR, self::CONFIRMADA, self::ANULADA];
    }

    public static function etiqueta(?string $estado): string
    {
        return match (strtoupper(trim((string) $estado))) {
            self::BORRADOR => 'Borrador',
            self::CONFIRMADA => 'Confirmada',
            self::ANULADA => 'Anulada',
            default => trim((string) $estado) !== '' ? (string) $estado : '—',
        };
    }

    /**
     * Chips del filtro externo del index (más «Todos»).
     *
     * @return array<string, string> codigo => etiqueta
     */
    public static function opcionesFiltroListado(): array
    {
        return [
            self::BORRADOR => self::etiqueta(self::BORRADOR),
            self::CONFIRMADA => self::etiqueta(self::CONFIRMADA),
            self::ANULADA => self::etiqueta(self::ANULADA),
        ];
    }

    public static function esFiltroListadoValido(string $codigo): bool
    {
        return $codigo === self::FILTRO_TODOS || isset(self::opcionesFiltroListado()[$codigo]);
    }

    public static function filtroBotonClases(string $codigo, bool $activo): string
    {
        [$lleno, $outline] = match ($codigo) {
            self::BORRADOR => ['btn-secondary', 'btn-outline-secondary'],
            self::CONFIRMADA => ['btn-success', 'btn-outline-success'],
            self::ANULADA => ['btn-dark', 'btn-outline-dark'],
            default => ['btn-primary', 'btn-outline-primary'],
        };

        return $activo ? $lleno : $outline;
    }
}
