<?php

namespace App\Support\Compras;

use RuntimeException;

/**
 * Otro proceso tiene el candado de escritura del comprobante. La cola lo usa para
 * reprogramar el job sin marcar el comprobante con error.
 */
final class ComprobanteProveedorEscrituraLockOcupadoException extends RuntimeException {}
