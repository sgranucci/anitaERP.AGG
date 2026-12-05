<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoGrillaConfigSupport;
use Illuminate\Support\Facades\Cache;

final class CompensacionListadoPreferenciasUsuario
{
    private const CACHE_GRILLA = 'caja-compensacion-listado-grilla-estandar-v1';

    public static function persistirGrillaEstandar(array $layout): void
    {
        Cache::forever(generaKey(self::CACHE_GRILLA), $layout);
    }

    public static function grillaEstandar(): array
    {
        $catalogo = CompensacionListadoColumnas::catalogoActivo();
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            CompensacionListadoColumnas::RECURSO,
            $catalogo
        );
        $cached = cache()->get(generaKey(self::CACHE_GRILLA));

        return is_array($cached) && $cached !== []
            ? ListadoGrillaConfigSupport::normalizar($cached, $catalogo, $etiquetas)
            : ListadoGrillaConfigSupport::layoutDefault($catalogo, $etiquetas);
    }

    public static function normalizarLayout(mixed $desdeRequest): array
    {
        $catalogo = CompensacionListadoColumnas::catalogoActivo();
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            CompensacionListadoColumnas::RECURSO,
            $catalogo
        );

        return ListadoGrillaConfigSupport::normalizar($desdeRequest, $catalogo, $etiquetas);
    }
}
