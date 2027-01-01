<?php

namespace App\Support\Ventas\FacturacionLocal;

use App\Models\Stock\Articulo;
use App\Models\Stock\Combinacion;
use App\Models\Ventas\CambioDevolucionMarketplaceLinea;
use InvalidArgumentException;

/**
 * Completa la combinación de una línea de cambio marketplace cuando el artículo
 * de local la pide y el formulario guardó solo talle.
 *
 * Si el artículo tiene una sola combinación activa en local, se usa esa.
 * Con varias combinaciones hay que elegirla: no se hereda la del par devuelto.
 */
final class CambioDevolucionMarketplaceCombinacionSupport
{
    /**
     * @param  array<string, mixed>  $linea
     * @return array<string, mixed>
     */
    public static function aplicarAArray(array $linea, int $numeroLinea = 0): array
    {
        $articuloId = (int) ($linea['articulo_id'] ?? 0);
        if ($articuloId <= 0) {
            return $linea;
        }

        $resuelto = self::resolver(
            $articuloId,
            (int) ($linea['combinacion_id'] ?? 0),
            trim((string) ($linea['combinacion_codigo'] ?? '')),
            (int) ($linea['talle_id'] ?? 0),
            (int) ($linea['color_id'] ?? 0),
        );
        if (! $resuelto['ok']) {
            $prefijo = $numeroLinea > 0 ? 'Línea '.$numeroLinea.': ' : '';
            throw new InvalidArgumentException($prefijo.$resuelto['error']);
        }

        $linea['combinacion_id'] = $resuelto['combinacion_id'];
        $linea['talle_id'] = $resuelto['talle_id'];
        $linea['color_id'] = $resuelto['color_id'];

        return $linea;
    }

    /**
     * @return array{ok:bool,error?:string,combinacion_id:?int,talle_id:?int,color_id:?int}
     */
    public static function aplicarAModelo(CambioDevolucionMarketplaceLinea $linea, bool $persistir = false): array
    {
        $resuelto = self::resolver(
            (int) $linea->articulo_id,
            (int) ($linea->combinacion_id ?? 0),
            '',
            (int) ($linea->talle_id ?? 0),
            (int) ($linea->color_id ?? 0),
        );
        if (! $resuelto['ok']) {
            return $resuelto;
        }

        $nuevoId = $resuelto['combinacion_id'];
        if ($persistir && (int) ($linea->combinacion_id ?? 0) !== (int) ($nuevoId ?? 0)) {
            $linea->combinacion_id = $nuevoId;
            $linea->save();
        } else {
            $linea->combinacion_id = $nuevoId;
        }

        return $resuelto;
    }

    /**
     * @return array{ok:bool,error?:string,combinacion_id:?int,talle_id:?int,color_id:?int,modo:string}
     */
    public static function resolver(
        int $articuloId,
        int $combinacionId = 0,
        string $combinacionCodigo = '',
        int $talleId = 0,
        int $colorId = 0,
    ): array {
        $articulo = Articulo::query()->find($articuloId);
        $modo = FacturacionLocalVarianteArticuloSupport::modo($articulo ?? $articuloId);

        if ($modo !== FacturacionLocalVarianteArticuloSupport::MODO_COMBINACION) {
            $validacion = FacturacionLocalVarianteArticuloSupport::validarLinea(
                $articulo ?? $articuloId,
                $talleId > 0 ? $talleId : null,
                $colorId > 0 ? $colorId : null,
                null,
            );
            if (! $validacion['ok']) {
                return [
                    'ok' => false,
                    'error' => (string) ($validacion['error'] ?? 'La variante del artículo no es válida.'),
                    'combinacion_id' => null,
                    'talle_id' => $validacion['talle_id'] ?? null,
                    'color_id' => $validacion['color_id'] ?? null,
                    'modo' => $modo,
                ];
            }

            return [
                'ok' => true,
                'combinacion_id' => $validacion['combinacion_id'],
                'talle_id' => $validacion['talle_id'],
                'color_id' => $validacion['color_id'],
                'modo' => $modo,
            ];
        }

        if ($combinacionId <= 0 && $combinacionCodigo !== '') {
            $combinacionId = self::idPorCodigo($articuloId, $combinacionCodigo);
        }
        if ($combinacionId <= 0) {
            $unicas = FacturacionLocalVarianteArticuloSupport::queryCombinacionesActivas($articuloId)
                ->limit(2)
                ->get(['id']);
            if ($unicas->count() === 1) {
                $combinacionId = (int) $unicas->first()->id;
            }
        }

        $validacion = FacturacionLocalVarianteArticuloSupport::validarLinea(
            $articulo ?? $articuloId,
            $talleId > 0 ? $talleId : null,
            $colorId > 0 ? $colorId : null,
            $combinacionId > 0 ? $combinacionId : null,
        );
        if (! $validacion['ok']) {
            $error = (string) ($validacion['error'] ?? 'Seleccione una combinación activa.');
            if ($error === 'Seleccione una combinación activa.') {
                $sku = trim((string) ($articulo?->sku ?? ''));
                $error = 'Elegí la combinación del artículo'.($sku !== '' ? ' '.$sku : '').'.';
            }

            return [
                'ok' => false,
                'error' => $error,
                'combinacion_id' => null,
                'talle_id' => $talleId > 0 ? $talleId : null,
                'color_id' => $colorId > 0 ? $colorId : null,
                'modo' => $modo,
            ];
        }

        return [
            'ok' => true,
            'combinacion_id' => $validacion['combinacion_id'],
            'talle_id' => $validacion['talle_id'],
            'color_id' => $validacion['color_id'],
            'modo' => $modo,
        ];
    }

    private static function idPorCodigo(int $articuloId, string $codigo): int
    {
        $codigo = trim($codigo);
        if ($articuloId <= 0 || $codigo === '') {
            return 0;
        }

        $q = Combinacion::query()->where('articulo_id', $articuloId);
        FacturacionLocalVarianteArticuloSupport::scopeCombinacionesActivas($q);
        $q->where(function ($w) use ($codigo) {
            $w->where('codigo', $codigo);
            if (ctype_digit($codigo)) {
                $w->orWhere('id', (int) $codigo);
            }
        });

        return (int) ($q->value('id') ?? 0);
    }
}
