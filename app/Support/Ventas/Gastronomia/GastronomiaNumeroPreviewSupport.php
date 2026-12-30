<?php

namespace App\Support\Ventas\Gastronomia;

use App\Models\Ventas\Tipotransaccion;
use App\Support\Ventas\VentaNumeracionEmpresaSupport;
use Throwable;

/**
 * Descarta un próximo número que el POS arrastró de otra serie (p. ej. CAEA → CAE).
 * Al descartarlo, la emisión vuelve a consultar el último número en ARCA.
 */
final class GastronomiaNumeroPreviewSupport
{
    /** Cuántos comprobantes atrás de la serie CAEA se consideran un número arrastrado. */
    private const VENTANA_CAEA = 500;

    public static function correspondeDescartar(
        int $sugerido,
        int $puntoventaCaeId,
        int $puntoventaCaeaId,
        int $tipotransaccionId,
        string $letra,
    ): bool {
        try {
            $codigo = (string) (Tipotransaccion::query()->whereKey($tipotransaccionId)->value('codigo') ?? '');
            if ($codigo === '') {
                return false;
            }

            $ultimoCae = VentaNumeracionEmpresaSupport::maxNumerocomprobanteErpDesdeTipotransaccion($puntoventaCaeId, $codigo, $letra);
            if ($sugerido === $ultimoCae + 1) {
                return false;
            }
            if ($sugerido <= $ultimoCae) {
                return true;
            }

            $ultimoCaea = $puntoventaCaeaId > 0 && $puntoventaCaeaId !== $puntoventaCaeId
                ? VentaNumeracionEmpresaSupport::maxNumerocomprobanteErpDesdeTipotransaccion($puntoventaCaeaId, $codigo, $letra)
                : 0;

            return self::esDeOtraSerie($sugerido, $ultimoCae, $ultimoCaea);
        } catch (Throwable) {
            return false;
        }
    }

    public static function esDeOtraSerie(int $sugerido, int $ultimoCae, int $ultimoCaea): bool
    {
        if ($sugerido === $ultimoCae + 1) {
            return false;
        }
        if ($sugerido <= $ultimoCae) {
            return true;
        }

        return $ultimoCaea > 0
            && $sugerido <= $ultimoCaea + 1
            && $sugerido > $ultimoCaea - self::VENTANA_CAEA;
    }
}
