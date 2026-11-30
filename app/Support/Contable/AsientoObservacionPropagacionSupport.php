<?php

namespace App\Support\Contable;

/**
 * El mayor muestra el detalle de cada línea (asiento_movimientos.observacion) y sólo cae a la
 * observación de cabecera cuando la línea está vacía. Si el usuario cambia la cabecera, las líneas
 * que "seguían" a la cabecera (vacías o iguales a la observación anterior) deben seguir el cambio;
 * los detalles personalizados no se tocan.
 */
final class AsientoObservacionPropagacionSupport
{
    /**
     * @param  list<mixed>|array<int, mixed>  $observacionesLineas  Detalles de línea tal como llegan del formulario.
     * @return array<int, string> Detalles a grabar (misma cantidad y orden de índices).
     */
    public static function propagarALineas(
        ?string $observacionAnterior,
        ?string $observacionNueva,
        array $observacionesLineas,
        int $cantidadLineas,
    ): array {
        $anterior = self::normalizar($observacionAnterior);
        $nueva = trim((string) $observacionNueva);

        $resultado = [];
        for ($i = 0; $i < $cantidadLineas; $i++) {
            $resultado[$i] = (string) ($observacionesLineas[$i] ?? '');
        }

        if (self::normalizar($nueva) === $anterior) {
            return $resultado;
        }

        foreach ($resultado as $i => $detalle) {
            $detalleNorm = self::normalizar($detalle);
            if ($detalleNorm === '' || ($anterior !== '' && $detalleNorm === $anterior)) {
                $resultado[$i] = $nueva;
            }
        }

        return $resultado;
    }

    private static function normalizar(?string $texto): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $texto) ?? ''));
    }
}
