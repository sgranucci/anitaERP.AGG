<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Support\Contable\CalendarioImpositivoPeriodoSupport as Periodo;
use Illuminate\Support\Collection;

final class CalendarioImpositivoPresencialidadService
{
    public function __construct(
        private readonly CalendarioImpositivoConfigService $config,
        private readonly CalendarioImpositivoKpiService $kpi,
    ) {}

    public function esMesPrueba(string $periodoFallos): bool
    {
        // Consecuencias recién cuando el mes de fallos es >= aplica_desde
        // (ej. aplica 2027-01 → dic-2026 es prueba; ene-2027 ya define feb).
        $aplica = $this->normalizarPeriodoYm($this->config->presencialidadAplicaDesde());

        return $this->ordenYm($periodoFallos) < $this->ordenYm($aplica);
    }

    public function periodoSiguiente(string $periodo): string
    {
        $d = Periodo::primerDia($periodo)->copy()->addMonth();

        return $d->format('m-Y');
    }

    /**
     * @return array{
     *   etiqueta: string,
     *   clase: string,
     *   dias_fijos: ?int,
     *   semanas: list<int>
     * }
     */
    public function esquemaParaFallos(int $fallos): array
    {
        $rangos = $this->config->presencialidadRangos();
        $base = $rangos['base'];
        $medio = $rangos['medio'];
        $alto = $rangos['alto'];

        if ($fallos >= $alto['desde'] && ($alto['hasta'] === null || $fallos <= $alto['hasta'])) {
            return [
                'etiqueta' => '4 días presenciales todas las semanas',
                'clase' => 'bad',
                'dias_fijos' => 4,
                'semanas' => [4, 4, 4, 4, 4],
            ];
        }
        if ($fallos >= $medio['desde'] && $fallos <= $medio['hasta']) {
            return [
                'etiqueta' => '3 días presenciales todas las semanas',
                'clase' => 'warn',
                'dias_fijos' => 3,
                'semanas' => [3, 3, 3, 3, 3],
            ];
        }
        if ($fallos >= $base['desde'] && $fallos <= $base['hasta']) {
            return [
                'etiqueta' => '3x2 alternado (base)',
                'clase' => 'ok',
                'dias_fijos' => null,
                'semanas' => [3, 2, 3, 2, 3],
            ];
        }

        // Fuera de rangos configurados: aplicar alto si supera medio, sino base.
        if ($fallos > $medio['hasta']) {
            return [
                'etiqueta' => '4 días presenciales todas las semanas',
                'clase' => 'bad',
                'dias_fijos' => 4,
                'semanas' => [4, 4, 4, 4, 4],
            ];
        }

        return [
            'etiqueta' => '3x2 alternado (base)',
            'clase' => 'ok',
            'dias_fijos' => null,
            'semanas' => [3, 2, 3, 2, 3],
        ];
    }

    /**
     * @return Collection<int, array{
     *   colaboradora: mixed,
     *   fallos: int,
     *   demoras: int,
     *   abiertas: int,
     *   pendientes_aprobar: int,
     *   esquema: array
     * }>
     */
    public function resumenPeriodo(string $periodo): Collection
    {
        $out = collect();
        foreach ($this->kpi->colaboradoras() as $col) {
            $uid = (int) $col->usuario_id;
            $tareas = $this->kpi->tareasParaKpi($periodo, $uid)
                ->filter(fn ($t) => ! $t->estaAnulada());
            $fallos = $tareas->filter(fn ($t) => $this->kpi->esFallo($t))->count();
            $demoras = $tareas->filter(fn ($t) => $this->kpi->esDemora($t))->count();
            $abiertas = $tareas->filter(fn ($t) => $this->kpi->estaAbiertaVencida($t))->count();
            $pend = $tareas->filter(fn ($t) => $t->demora_estado === \App\Models\Contable\Calendario_Impositivo_Tarea::DEMORA_PENDIENTE)->count();
            $out->push([
                'colaboradora' => $col,
                'fallos' => $fallos,
                'demoras' => $demoras,
                'abiertas' => $abiertas,
                'pendientes_aprobar' => $pend,
                'esquema' => $this->esquemaParaFallos($fallos),
            ]);
        }

        return $out;
    }

    /** Normaliza `2027-01` o `01-2027` a `YYYY-MM`. */
    private function normalizarPeriodoYm(string $v): string
    {
        $v = trim($v);
        if (preg_match('/^(\d{4})-(\d{2})$/', $v, $m)) {
            return $m[1].'-'.$m[2];
        }
        if (preg_match('/^(\d{2})-(\d{4})$/', $v, $m)) {
            return $m[2].'-'.$m[1];
        }

        return '2027-01';
    }

    private function ordenYm(string $periodoMmYyyyOrYm): string
    {
        // Acepta MM-YYYY (módulo) o YYYY-MM (config aplica_desde)
        if (preg_match('/^(\d{4})-(\d{2})$/', $periodoMmYyyyOrYm, $m)) {
            return $m[1].$m[2];
        }

        return Periodo::orden($periodoMmYyyyOrYm);
    }
}
