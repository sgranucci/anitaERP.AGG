<?php

namespace Tests\Unit\Support\Ticket;

use App\Models\Ticket\Ticket;
use App\Support\Ticket\TicketIncidenteMayorSupport;
use Tests\TestCase;

class TicketIncidenteMayorSupportTest extends TestCase
{
    public function test_normaliza_flag_desde_request(): void
    {
        $this->assertSame(1, TicketIncidenteMayorSupport::normalizarFlagDesdeRequest(['es_incidente_mayor' => '1'])['es_incidente_mayor']);
        $this->assertSame(0, TicketIncidenteMayorSupport::normalizarFlagDesdeRequest(['es_incidente_mayor' => '0'])['es_incidente_mayor']);
        $this->assertSame(0, TicketIncidenteMayorSupport::normalizarFlagDesdeRequest([])['es_incidente_mayor']);
        $this->assertSame(1, TicketIncidenteMayorSupport::normalizarFlagDesdeRequest(['es_incidente_mayor' => true])['es_incidente_mayor']);
    }

    public function test_detecta_cambio_de_flag(): void
    {
        $ticket = new Ticket;
        $ticket->es_incidente_mayor = false;

        $this->assertSame(
            'declaracion',
            TicketIncidenteMayorSupport::cambioFlag($ticket, ['es_incidente_mayor' => 1])
        );

        $ticket->es_incidente_mayor = true;
        $this->assertSame(
            'fin',
            TicketIncidenteMayorSupport::cambioFlag($ticket, ['es_incidente_mayor' => 0])
        );

        $this->assertNull(
            TicketIncidenteMayorSupport::cambioFlag($ticket, ['es_incidente_mayor' => 1])
        );
    }

    public function test_aplicar_marca_setea_auditoria_al_declarar(): void
    {
        $ticket = new Ticket;
        $ticket->es_incidente_mayor = false;

        $data = TicketIncidenteMayorSupport::aplicarMarcaAlGuardar(
            $ticket,
            ['es_incidente_mayor' => 1],
            99
        );

        $this->assertSame(1, $data['es_incidente_mayor']);
        $this->assertSame(99, $data['im_marcado_por_usuario_id']);
        $this->assertArrayHasKey('im_marcado_at', $data);
        $this->assertNotNull($data['im_marcado_at']);
    }
}
