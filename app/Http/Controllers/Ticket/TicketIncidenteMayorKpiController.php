<?php

namespace App\Http\Controllers\Ticket;

use App\Http\Controllers\Controller;
use App\Support\Ticket\TicketIncidenteMayorKpiSupport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class TicketIncidenteMayorKpiController extends Controller
{
    /**
     * JSON para Dashboard KPI / consumo interno (sesión web).
     */
    public function web(Request $request): JsonResponse
    {
        if (! can('listar-ticket', false) && ! can('listar-administracion-ticket', false)) {
            return response()->json(['ok' => false, 'error' => 'Sin permiso para tickets.'], 403);
        }

        return response()->json($this->payload($request));
    }

    /**
     * JSON para Dashboard KPI externo.
     * Auth: Bearer TICKET_IM_KPI_TOKEN (recomendado) o Sanctum PAT.
     */
    public function api(Request $request): JsonResponse
    {
        if (! $this->autorizadoApi($request)) {
            return response()->json([
                'ok' => false,
                'error' => 'No autorizado. Usá Bearer TICKET_IM_KPI_TOKEN o un Sanctum PAT.',
            ], 401);
        }

        return response()->json($this->payload($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $soloAbiertos = ! $request->boolean('incluir_cerrados');
        if ($request->has('solo_abiertos')) {
            $soloAbiertos = $request->boolean('solo_abiertos');
        }

        return TicketIncidenteMayorKpiSupport::resumen([
            'solo_abiertos' => $soloAbiertos,
            'areadestino_id' => $request->filled('areadestino_id')
                ? (int) $request->input('areadestino_id')
                : null,
            'limit' => $request->filled('limit') ? (int) $request->input('limit') : null,
        ]);
    }

    private function autorizadoApi(Request $request): bool
    {
        $tokenEsperado = trim((string) config('ticket.incidente_mayor_kpi_token', ''));
        $bearer = $this->bearerToken($request);
        $queryToken = trim((string) $request->query('token', ''));

        if ($tokenEsperado !== '') {
            if ($bearer !== null && hash_equals($tokenEsperado, $bearer)) {
                return true;
            }
            if ($queryToken !== '' && hash_equals($tokenEsperado, $queryToken)) {
                return true;
            }
        }

        // Sanctum PAT (o sesión stateful first-party).
        $user = $request->user() ?? Auth::guard('sanctum')->user();
        if ($user === null && $bearer !== null && class_exists(PersonalAccessToken::class)) {
            $accessToken = PersonalAccessToken::findToken($bearer);
            $user = $accessToken?->tokenable;
            if ($user) {
                Auth::setUser($user);
            }
        }

        if ($user === null) {
            // Si no hay token de KPI configurado, rechazar sin usuario.
            return false;
        }

        return can('listar-ticket', false) || can('listar-administracion-ticket', false);
    }

    private function bearerToken(Request $request): ?string
    {
        $header = (string) $request->header('Authorization', '');
        if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $header, $m)) {
            return trim($m[1]);
        }

        return null;
    }
}
