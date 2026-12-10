<?php

declare(strict_types=1);

namespace App\Mail\Ventas;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class VentaCtamovAuditoriaDiariaMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $informe
     */
    public function __construct(
        public array $informe,
    ) {
    }

    public function build(): self
    {
        $desde = (string) ($this->informe['desde'] ?? '');
        $hasta = (string) ($this->informe['hasta'] ?? '');
        $aGrabar = (int) ($this->informe['ctamov_a_grabar'] ?? 0);
        $revisar = (int) ($this->informe['ctamov_revisar'] ?? 0);
        $soloErp = (int) ($this->informe['solo_erp'] ?? 0);

        $estado = ($aGrabar > 0 || $revisar > 0 || $soloErp > 0) ? 'ALERTA' : 'OK';

        $asunto = sprintf(
            '[%s] Ctamov Anita — %s — %s → %s',
            config('app.name', 'anitaERP'),
            $estado,
            $desde,
            $hasta,
        );

        return $this->subject($asunto)
            ->view('mails.ventas.venta_ctamov_auditoria_diaria');
    }
}
