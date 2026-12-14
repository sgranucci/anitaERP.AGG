<?php

declare(strict_types=1);

namespace App\Mail\Ops;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OpsDigestDiarioMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{fecha: string, resumen: string, slow?: string, empresa?: string}  $payload
     */
    public function __construct(
        public array $payload,
    ) {
    }

    public function build(): self
    {
        $fecha = (string) ($this->payload['fecha'] ?? '');
        $empresa = (string) ($this->payload['empresa'] ?? config('app.empresa', 'anitaERP'));
        $asunto = sprintf(
            '[%s] Ops digest %s — %s',
            config('app.name', 'anitaERP'),
            $empresa,
            $fecha,
        );

        return $this->subject($asunto)
            ->view('mails.ops.digest_diario')
            ->text('mails.ops.digest_diario_plain');
    }
}
