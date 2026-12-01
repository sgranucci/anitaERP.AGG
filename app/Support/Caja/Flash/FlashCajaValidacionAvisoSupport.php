<?php

namespace App\Support\Caja\Flash;

/**
 * Aviso al validar el flash diario (tilde verde).
 * Tipo gestionado en Configuración → Avisos por módulo (destinatarios editables).
 */
final class FlashCajaValidacionAvisoSupport
{
    public const MODULO = 'caja';

    public const CODIGO = 'flash_validacion';

    /**
     * Seed AGG: Florencia Avila y Erika Diaz (Op-contaduria).
     *
     * @var list<string>
     */
    public const LOGINS_AGG_DEFAULT = ['favila', 'ediaz'];
}
