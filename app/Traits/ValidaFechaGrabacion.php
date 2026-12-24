<?php

namespace App\Traits;

use App\Support\FechaGrabacionSupport;

/**
 * Al crear, o al cambiar la fecha, rechaza un año imposible (0026 en lugar de 2026).
 * Una fila vieja con esa fecha se puede seguir tocando si no se cambia la fecha:
 * la corrección entra cuando se graba el año completo.
 */
trait ValidaFechaGrabacion
{
    public static function bootValidaFechaGrabacion(): void
    {
        static::saving(function ($modelo): void {
            foreach ($modelo->fechasGrabacionValidar() as $campo => $etiqueta) {
                if ($modelo->exists && ! $modelo->isDirty($campo)) {
                    continue;
                }

                FechaGrabacionSupport::assertGrabable($modelo->getAttribute($campo), $etiqueta);
            }
        });
    }

    /**
     * @return array<string, string> campo => etiqueta
     */
    abstract public function fechasGrabacionValidar(): array;
}
