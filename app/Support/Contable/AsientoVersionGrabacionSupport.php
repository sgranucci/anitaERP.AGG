<?php

declare(strict_types=1);

namespace App\Support\Contable;

use App\Models\Contable\Asiento;
use App\Models\Contable\Asiento_Movimiento;
use InvalidArgumentException;

/**
 * Evita que un grabado pise cambios hechos después de abrir el asiento.
 * La pantalla manda la versión que mostró; si en la base ya es otra, se rechaza.
 */
final class AsientoVersionGrabacionSupport
{
    public const CAMPO = 'asiento_version';

    public const MENSAJE = 'El asiento cambió desde que se abrió. Vuelva a abrirlo para ver la versión actual antes de grabar.';

    public static function actual(int $asientoId): string
    {
        $asiento = Asiento::query()->whereKey($asientoId)->first(['id', 'updated_at']);
        if ($asiento === null) {
            return '';
        }

        $lineas = Asiento_Movimiento::query()
            ->where('asiento_id', $asientoId)
            ->orderBy('id')
            ->get(['id', 'updated_at', 'cuentacontable_id', 'centrocosto_id', 'monto']);

        $partes = [
            (string) $asiento->id,
            (string) ($asiento->updated_at ?? ''),
        ];
        foreach ($lineas as $linea) {
            $partes[] = implode(':', [
                (int) $linea->id,
                (string) ($linea->updated_at ?? ''),
                (int) $linea->cuentacontable_id,
                (int) ($linea->centrocosto_id ?? 0),
                number_format((float) $linea->monto, 4, '.', ''),
            ]);
        }

        return hash('sha256', implode('|', $partes));
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function assertVigente(int $asientoId, mixed $versionRecibida): void
    {
        $recibida = trim((string) $versionRecibida);
        $actual = self::actual($asientoId);
        if ($recibida === '' || $actual === '' || ! hash_equals($actual, $recibida)) {
            throw new InvalidArgumentException(self::MENSAJE);
        }
    }
}
