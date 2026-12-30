<?php

namespace Tests\Unit\Support\Mail;

use App\Support\Mail\MailSmtpErrorSupport;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;

class MailSmtpErrorSupportTest extends TestCase
{
    public function test_incluye_dialogo_smtp_y_tacha_auth(): void
    {
        $e = new TransportException('Connection to "smtp.ejemplo:587" has been closed unexpectedly.');
        $e->appendDebug(implode("\n", [
            '[2026-12-21T21:00:08.100000] < 220 smtp.ejemplo ESMTP',
            '[2026-12-21T21:00:08.110000] > EHLO localhost',
            '[2026-12-21T21:00:08.120000] < 250-smtp.ejemplo',
            '[2026-12-21T21:00:08.130000] > AUTH LOGIN',
            '[2026-12-21T21:00:08.140000] < 334 VXNlcm5hbWU6',
            '[2026-12-21T21:00:08.150000] > c2lzdGVtYUBlbGJpZXJ6by5hcg==',
            '[2026-12-21T21:00:08.160000] < 334 UGFzc3dvcmQ6',
            '[2026-12-21T21:00:08.170000] > c2VjcmV0bw==',
            '[2026-12-21T21:00:08.180000] < 535 auth failed',
        ]));

        $detalle = MailSmtpErrorSupport::detalle($e);

        $this->assertStringContainsString('has been closed unexpectedly', $detalle);
        $this->assertStringContainsString('> EHLO localhost', $detalle);
        $this->assertStringContainsString('> AUTH LOGIN', $detalle);
        $this->assertStringContainsString('< 535 auth failed', $detalle);
        $this->assertStringNotContainsString('c2lzdGVtYUBlbGJpZXJ6by5hcg==', $detalle);
        $this->assertStringNotContainsString('c2VjcmV0bw==', $detalle);
        $this->assertStringContainsString('> ***', $detalle);
    }

    public function test_recorre_la_causa_previa(): void
    {
        $smtp = new TransportException('Unable to connect');
        $smtp->appendDebug('[2026-12-21T21:00:05.000000] < 421 try later');
        $e = new RuntimeException('Fallo de envío', 0, $smtp);

        $detalle = MailSmtpErrorSupport::detalle($e);

        $this->assertStringContainsString('Fallo de envío', $detalle);
        $this->assertStringContainsString('Unable to connect', $detalle);
        $this->assertStringContainsString('< 421 try later', $detalle);
    }
}
