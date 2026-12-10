<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Ventas\Descuentoventa;
use Illuminate\Support\Collection;

/**
 * Resuelve un descuentoventa activo a partir del % guardado en venta_emision.
 * venta_emision no guarda descuentoventa_id: solo el porcentaje (9.09, 16.67, …).
 */
final class DescuentoventaPorcentajeSupport
{
    /** @var Collection<int, Descuentoventa>|null */
    private static ?Collection $catalogo = null;

    public static function idActivoPorPorcentaje(float $porcentaje, float $tolerancia = 0.006): ?int
    {
        if ($porcentaje <= 0.0001) {
            return null;
        }

        foreach (self::catalogoActivos() as $dto) {
            if (abs((float) $dto->porcentajedescuento - $porcentaje) < $tolerancia) {
                return (int) $dto->id;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, Descuentoventa>
     */
    private static function catalogoActivos(): Collection
    {
        if (self::$catalogo === null) {
            self::$catalogo = Descuentoventa::query()
                ->where('estado', 'ACTIVO')
                ->orderBy('id')
                ->get(['id', 'porcentajedescuento', 'estado']);
        }

        return self::$catalogo;
    }

    /** Solo para tests. */
    public static function olvidarCatalogo(): void
    {
        self::$catalogo = null;
    }
}
