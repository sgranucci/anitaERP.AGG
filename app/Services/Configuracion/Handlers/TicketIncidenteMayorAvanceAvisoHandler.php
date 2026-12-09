<?php

namespace App\Services\Configuracion\Handlers;

use App\Contracts\Configuracion\ModuloAvisoHandlerInterface;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\Ticket_Incidente_Mayor_Avance;
use App\Support\Navegacion\ModoConsultaUrlSupport;

class TicketIncidenteMayorAvanceAvisoHandler implements ModuloAvisoHandlerInterface
{
    public function contextoFiltro(int $entityId): array
    {
        $avance = $this->cargarAvance($entityId);
        $ticket = $avance->tickets;

        return [
            'empresa_id' => (int) (optional(optional($ticket)->salas)->empresa_id ?? optional($ticket)->empresa_id ?? 0) ?: null,
            'centrocosto_id' => null,
        ];
    }

    public function placeholders(int $entityId): array
    {
        $avance = $this->cargarAvance($entityId);
        $ticket = $avance->tickets;
        if (! $ticket) {
            $ticket = new Ticket;
        }

        return [
            'id' => (string) ($ticket->id ?? ''),
            'numero' => (string) ($ticket->id ?? ''),
            'titulo' => (string) ($ticket->titulo ?? '—'),
            'sala' => (string) (optional($ticket->salas)->nombre ?? '—'),
            'sector' => (string) (optional($ticket->sectores)->nombre ?? '—'),
            'area' => (string) (optional($ticket->areadestinos)->nombre ?? '—'),
            'estado' => (string) ($ticket->estado_ticket ?? '—'),
            'hecho' => (string) ($avance->hecho ?? ''),
            'pendiente' => (string) ($avance->pendiente ?? '—'),
            'proximo_aviso' => $avance->proximo_aviso_at
                ? $avance->proximo_aviso_at->format('d/m/Y H:i')
                : '—',
            'fecha_avance' => $avance->created_at
                ? $avance->created_at->format('d/m/Y H:i')
                : '—',
            'registrado_por' => (string) (optional($avance->usuarios)->nombre
                ?? optional($avance->usuarios)->usuario
                ?? '—'),
        ];
    }

    public function linkConsulta(int $entityId): ?string
    {
        $avance = $this->cargarAvance($entityId);
        $ticketId = (int) ($avance->ticket_id ?? 0);
        if ($ticketId <= 0) {
            return null;
        }

        return ModoConsultaUrlSupport::urlAbsolutaConConsulta(
            'ticket/administracion_ticket/'.$ticketId.'/editar'
        );
    }

    public function generarPdf(int $entityId): ?array
    {
        return null;
    }

    private function cargarAvance(int $entityId): Ticket_Incidente_Mayor_Avance
    {
        return Ticket_Incidente_Mayor_Avance::query()
            ->with([
                'usuarios:id,nombre,usuario,email',
                'tickets.usuarios:id,nombre,usuario,email',
                'tickets.salas:id,nombre,empresa_id',
                'tickets.sectores:id,nombre',
                'tickets.areadestinos:id,nombre',
            ])
            ->findOrFail($entityId);
    }
}
