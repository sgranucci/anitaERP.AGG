<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Exchange corta la sesión SMTP a los ~10 minutos. El worker de cola reusa
 * el transporte: si queda idle, el siguiente correo falla con 421.
 * Cerrar después de cada envío abre una sesión nueva en el próximo mail.
 */
class CerrarSmtpTrasEnvio
{
    public function handle(MessageSent $event): void
    {
        try {
            $transport = Mail::mailer()->getSymfonyTransport();
            if (is_object($transport) && method_exists($transport, 'stop')) {
                $transport->stop();
            }
        } catch (Throwable) {
            // El mail ya salió; el cierre de sesión no debe revertir el envío.
        }
    }
}
