<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Subcategoria;

/**
 * Filtro hombre/mujer/niño del reporte Stock OT.
 * Usa articulo.subcategoria_id (DAMA / HOMBRE / NIÑO), no un campo suelto.
 */
final class ReporteStockOtGeneroSupport
{
    public const TODOS = 'TODOS';

    public const DAMA = 'DAMA';

    public const HOMBRE = 'HOMBRE';

    public const NINO = 'NINO';

    /** @var array<string, string> */
    private const ETIQUETAS = [
        self::TODOS => 'Todos',
        self::DAMA => 'Dama',
        self::HOMBRE => 'Hombre',
        self::NINO => 'Niño',
    ];

    /** Códigos de subcategoría Ferli. */
    private const CODIGOS = [
        self::DAMA => '88',
        self::HOMBRE => '89',
        self::NINO => '90',
    ];

    /**
     * @return array<string, string>
     */
    public static function opciones(): array
    {
        return self::ETIQUETAS;
    }

    public static function normalizar(?string $valor): string
    {
        $v = strtoupper(trim((string) $valor));
        if ($v === 'NIÑO' || $v === 'NINA' || $v === 'NIÑA') {
            $v = self::NINO;
        }
        if ($v === 'MUJER') {
            $v = self::DAMA;
        }

        return array_key_exists($v, self::ETIQUETAS) ? $v : self::TODOS;
    }

    public static function etiqueta(string $valor): string
    {
        $key = self::normalizar($valor);

        return self::ETIQUETAS[$key] ?? self::ETIQUETAS[self::TODOS];
    }

    /**
     * Id de subcategoría para el filtro, o null = todos.
     */
    public static function subcategoriaId(?string $genero): ?int
    {
        $key = self::normalizar($genero);
        if ($key === self::TODOS) {
            return null;
        }
        $codigo = self::CODIGOS[$key] ?? null;
        if ($codigo === null) {
            return null;
        }
        $id = Subcategoria::query()->where('codigo', $codigo)->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Deja solo filas cuyo artículo tiene la subcategoría del género.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    public static function filtrarFilas(array $filas, ?string $genero): array
    {
        $subId = self::subcategoriaId($genero);
        if ($subId === null || $filas === []) {
            return $filas;
        }

        $articuloIds = [];
        foreach ($filas as $fila) {
            $aid = (int) ($fila['articulo_id'] ?? 0);
            if ($aid > 0) {
                $articuloIds[$aid] = true;
            }
        }
        if ($articuloIds === []) {
            return [];
        }

        $permitidos = Articulo::query()
            ->whereIn('id', array_keys($articuloIds))
            ->where('subcategoria_id', $subId)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->flip()
            ->all();

        $out = [];
        foreach ($filas as $fila) {
            $aid = (int) ($fila['articulo_id'] ?? 0);
            if (isset($permitidos[$aid])) {
                $out[] = $fila;
            }
        }

        return $out;
    }

    /**
     * Condición SQL reusable (query de movimientos / OT en producción).
     */
    public static function aplicarQuery($query, ?string $genero)
    {
        $subId = self::subcategoriaId($genero);
        if ($subId === null) {
            return $query;
        }

        return $query->where('articulo.subcategoria_id', $subId);
    }
}
