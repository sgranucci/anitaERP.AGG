<?php

namespace Tests\Unit\Support\Ticket;

use App\Support\Ticket\TicketIncidenteMayorKpiSupport;
use Tests\TestCase;

class TicketIncidenteMayorKpiSupportTest extends TestCase
{
    public function test_resumen_tiene_contrato_esperado(): void
    {
        $payload = TicketIncidenteMayorKpiSupport::resumen([
            'solo_abiertos' => true,
            'limit' => 10,
        ]);

        $this->assertTrue($payload['ok']);
        $this->assertArrayHasKey('generado_at', $payload);
        $this->assertArrayHasKey('resumen', $payload);
        $this->assertArrayHasKey('tickets', $payload);
        $this->assertArrayHasKey('abiertos', $payload['resumen']);
        $this->assertArrayHasKey('con_aviso_vencido', $payload['resumen']);
        $this->assertArrayHasKey('sin_avance', $payload['resumen']);
        $this->assertArrayHasKey('total_historico', $payload['resumen']);
        $this->assertIsArray($payload['tickets']);
    }
}
