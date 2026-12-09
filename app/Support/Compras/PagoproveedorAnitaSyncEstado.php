<?php

namespace App\Support\Compras;

final class PagoproveedorAnitaSyncEstado
{
    public const PENDIENTE = 'PENDIENTE';

    public const SYNC_OK = 'SYNC_OK';

    /** Fallo al escribir Anita. El ERP ya tiene la OP. Entra al barrido. */
    public const ERROR = 'ERROR';

    /** Instalación con bridge en solo lectura: la OP queda en el ERP y no se graba Anita. */
    public const OMITIDO = 'OMITIDO';

    public static function esError(?string $estado): bool
    {
        return strtoupper(trim((string) $estado)) === self::ERROR;
    }

    public static function esPendiente(?string $estado): bool
    {
        return strtoupper(trim((string) $estado)) === self::PENDIENTE;
    }
}
