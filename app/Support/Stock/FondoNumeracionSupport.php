<?php

namespace App\Support\Stock;

use App\ApiAnita;
use App\Models\Stock\Fondo;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Código Anita de fondo (fon_fondo). El alta no puede grabar 0:
 * en Informix 0/NULL ya es WISH y el unique rechaza el insert.
 */
final class FondoNumeracionSupport
{
    /**
     * Reserva el próximo código y lo entrega al callback con el lock tomado
     * hasta que termina el alta (ERP + Anita).
     *
     * @template T
     * @param  callable(int): T  $callback
     * @return T
     */
    public static function conProximoCodigo(callable $callback): mixed
    {
        $lock = Cache::lock('fondo:proximo-codigo', 30);
        $lock->block(10);

        try {
            return $callback(self::calcularProximoCodigo());
        } finally {
            $lock->release();
        }
    }

    public static function proximoCodigo(): int
    {
        return self::conProximoCodigo(static fn (int $codigo): int => $codigo);
    }

    public static function maxCodigoErp(): int
    {
        return max(0, (int) Fondo::query()->max('codigo'));
    }

    public static function maxCodigoAnita(): int
    {
        $api = new ApiAnita();
        $raw = $api->apiCall([
            'acc' => 'list',
            'tabla' => 'fondo',
            'campos' => 'max(fon_fondo) as max_codigo',
        ]);
        $err = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($err !== null) {
            throw new RuntimeException('No se pudo leer el último código de fondo en Anita: '.$err);
        }

        $fila = ApiAnita::primeraFilaLista(is_string($raw) ? $raw : null);
        if ($fila === null) {
            return 0;
        }

        $max = $fila->max_codigo ?? $fila->MAX_CODIGO ?? 0;

        return max(0, (int) $max);
    }

    public static function existeEnErp(int $codigo): bool
    {
        return $codigo > 0 && Fondo::query()->where('codigo', $codigo)->exists();
    }

    public static function existeEnAnita(int $codigo): bool
    {
        if ($codigo < 1) {
            return false;
        }

        $api = new ApiAnita();
        $raw = $api->apiCall([
            'acc' => 'list',
            'tabla' => 'fondo',
            'campos' => 'fon_fondo',
            'whereArmado' => ' WHERE fon_fondo = '.$codigo.' ',
        ]);
        $err = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($err !== null) {
            throw new RuntimeException('No se pudo consultar el fondo '.$codigo.' en Anita: '.$err);
        }

        return ApiAnita::primeraFilaLista(is_string($raw) ? $raw : null) !== null;
    }

    private static function calcularProximoCodigo(): int
    {
        $codigo = max(self::maxCodigoErp(), self::maxCodigoAnita()) + 1;
        if ($codigo < 1) {
            $codigo = 1;
        }

        while (self::existeEnErp($codigo) || self::existeEnAnita($codigo)) {
            $codigo++;
        }

        return $codigo;
    }
}
