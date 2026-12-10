<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Models\Contable\Calendario_Impositivo_Tarea;
use App\Models\Contable\Calendario_Impositivo_Tarea_Historial;
use Illuminate\Support\Collection;

final class CalendarioImpositivoHistorialService
{
    public function registrar(
        ?Calendario_Impositivo_Tarea $tarea,
        string $periodo,
        int $usuarioId,
        string $cambio,
        string $motivo,
        ?string $valorAntes = null,
        ?string $valorDespues = null,
    ): void {
        Calendario_Impositivo_Tarea_Historial::query()->create([
            'tarea_id' => $tarea?->id,
            'periodo' => $periodo,
            'usuario_id' => $usuarioId,
            'cambio' => $cambio,
            'valor_antes' => $valorAntes,
            'valor_despues' => $valorDespues,
            'motivo' => $motivo,
        ]);
    }

    /** @return Collection<int, Calendario_Impositivo_Tarea_Historial> */
    public function delPeriodo(string $periodo): Collection
    {
        return Calendario_Impositivo_Tarea_Historial::query()
            ->with(['usuario:id,usuario,nombre', 'tarea:id,nombre,usuario_id'])
            ->where('periodo', $periodo)
            ->orderByDesc('id')
            ->limit(200)
            ->get();
    }
}
