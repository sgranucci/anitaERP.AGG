<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Models\Contable\Calendario_Impositivo_Dj_Bienes_Personales;
use App\Models\Contable\Calendario_Impositivo_Dj_Compensacion;
use App\Models\Contable\Calendario_Impositivo_Dj_Ganancias;
use App\Models\Contable\Calendario_Impositivo_Dj_Quebranto;
use App\Support\Contable\CalendarioImpositivoAccessSupport as Access;
use App\Support\Contable\CalendarioImpositivoImpuestosSupport as Imp;
use Illuminate\Support\Facades\DB;

final class ImpuestosCargaAnualService
{
    public function obtener(int $empresaId, int $periodoFiscal): array
    {
        $gan = Calendario_Impositivo_Dj_Ganancias::query()
            ->with(['compensaciones', 'quebrantos', 'usuario:id,usuario,nombre'])
            ->where('empresa_id', $empresaId)
            ->where('periodo_fiscal', $periodoFiscal)
            ->first();

        $bp = Calendario_Impositivo_Dj_Bienes_Personales::query()
            ->with('usuario:id,usuario,nombre')
            ->where('empresa_id', $empresaId)
            ->where('periodo_fiscal', $periodoFiscal)
            ->first();

        return [
            'ganancias' => $gan,
            'bienes_personales' => $bp,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function guardar(int $empresaId, int $periodoFiscal, array $data): Calendario_Impositivo_Dj_Ganancias
    {
        return DB::transaction(function () use ($empresaId, $periodoFiscal, $data) {
            $usuarioId = Access::usuarioId() ?: null;

            $gan = Calendario_Impositivo_Dj_Ganancias::query()->updateOrCreate(
                ['empresa_id' => $empresaId, 'periodo_fiscal' => $periodoFiscal],
                [
                    'resultado_impositivo' => (float) ($data['resultado_impositivo'] ?? 0),
                    'impuesto_determinado' => (float) ($data['impuesto_determinado'] ?? 0),
                    'retenciones_percepciones' => (float) ($data['retenciones_percepciones'] ?? 0),
                    'anticipos' => (float) ($data['anticipos'] ?? 0),
                    'saldo_favor_anterior' => (float) ($data['saldo_favor_anterior'] ?? 0),
                    'saldo_favor_dj' => (float) ($data['saldo_favor_dj'] ?? 0),
                    'usuario_id' => $usuarioId,
                ]
            );

            $gan->compensaciones()->delete();
            foreach ($data['compensaciones'] ?? [] as $row) {
                $destino = trim((string) ($row['impuesto_destino'] ?? ''));
                $importe = (float) ($row['importe'] ?? 0);
                if ($destino === '' && abs($importe) < 0.005) {
                    continue;
                }
                Calendario_Impositivo_Dj_Compensacion::query()->create([
                    'dj_ganancias_id' => $gan->id,
                    'impuesto_destino' => $destino !== '' ? $destino : 'Sin destino',
                    'importe' => $importe,
                    'fecha' => $row['fecha'] ?? null,
                ]);
            }

            $gan->quebrantos()->delete();
            foreach ($data['quebrantos'] ?? [] as $row) {
                $anio = (int) ($row['anio_origen'] ?? 0);
                if ($anio <= 0) {
                    continue;
                }
                $tipo = (string) ($row['tipo'] ?? Calendario_Impositivo_Dj_Quebranto::TIPO_QUEBRANTO);
                if (! in_array($tipo, [
                    Calendario_Impositivo_Dj_Quebranto::TIPO_QUEBRANTO,
                    Calendario_Impositivo_Dj_Quebranto::TIPO_GANANCIA,
                    Calendario_Impositivo_Dj_Quebranto::TIPO_ABSORBIDO,
                ], true)) {
                    $tipo = Calendario_Impositivo_Dj_Quebranto::TIPO_QUEBRANTO;
                }
                Calendario_Impositivo_Dj_Quebranto::query()->create([
                    'dj_ganancias_id' => $gan->id,
                    'anio_origen' => $anio,
                    'tipo' => $tipo,
                    'generado' => (float) ($row['generado'] ?? 0),
                    'utilizado' => (float) ($row['utilizado'] ?? 0),
                    'remanente' => (float) ($row['remanente'] ?? 0),
                ]);
            }

            Calendario_Impositivo_Dj_Bienes_Personales::query()->updateOrCreate(
                ['empresa_id' => $empresaId, 'periodo_fiscal' => $periodoFiscal],
                [
                    'impuesto_determinado' => (float) ($data['bp_impuesto_determinado'] ?? 0),
                    'compensado_ganancias' => (float) ($data['bp_compensado_ganancias'] ?? 0),
                    'compensado_iva' => (float) ($data['bp_compensado_iva'] ?? 0),
                    'pagado_efectivo' => (float) ($data['bp_pagado_efectivo'] ?? 0),
                    'periodo_anterior' => (float) ($data['bp_periodo_anterior'] ?? 0),
                    'usuario_id' => $usuarioId,
                ]
            );

            return $gan->fresh(['compensaciones', 'quebrantos', 'usuario']);
        });
    }

    /**
     * Payload de DJ para el dashboard (una empresa o consolidado).
     *
     * @return array{ganancias: array<string, mixed>, bp: array<string, mixed>}
     */
    public function payloadDashboard(string $empresa, int $anioGestion): array
    {
        $periodoFiscal = $anioGestion - 1;
        $ids = Imp::empresaIds($empresa);

        $emptyG = [
            'resultado_impositivo' => 0.0,
            'impuesto_determinado' => 0.0,
            'retenciones_percepciones' => 0.0,
            'anticipos' => 0.0,
            'saldo_favor_anterior' => 0.0,
            'saldo_favor_dj' => 0.0,
            'compensaciones_total' => 0.0,
            'saldo_favor_disponible' => 0.0,
            'quebrantos' => [],
        ];
        $emptyBp = [
            'impuesto_determinado' => 0.0,
            'compensado_ganancias' => 0.0,
            'compensado_iva' => 0.0,
            'pagado_efectivo' => 0.0,
            'periodo_anterior' => 0.0,
        ];

        $g = $emptyG;
        $bp = $emptyBp;
        $quebPorAnio = [];

        foreach ($ids as $empresaId) {
            $dj = Calendario_Impositivo_Dj_Ganancias::query()
                ->with(['compensaciones', 'quebrantos'])
                ->where('empresa_id', $empresaId)
                ->where('periodo_fiscal', $periodoFiscal)
                ->first();
            if ($dj) {
                $comp = $dj->totalCompensaciones();
                $g['resultado_impositivo'] += (float) $dj->resultado_impositivo;
                $g['impuesto_determinado'] += (float) $dj->impuesto_determinado;
                $g['retenciones_percepciones'] += (float) $dj->retenciones_percepciones;
                $g['anticipos'] += (float) $dj->anticipos;
                $g['saldo_favor_anterior'] += (float) $dj->saldo_favor_anterior;
                $g['saldo_favor_dj'] += (float) $dj->saldo_favor_dj;
                $g['compensaciones_total'] += $comp;
                $g['saldo_favor_disponible'] += $dj->saldoFavorDisponible();
                foreach ($dj->quebrantos as $q) {
                    $y = (int) $q->anio_origen;
                    if (! isset($quebPorAnio[$y])) {
                        $quebPorAnio[$y] = [
                            'anio_origen' => $y,
                            'tipo' => (string) $q->tipo,
                            'generado' => 0.0,
                            'utilizado' => 0.0,
                            'remanente' => 0.0,
                        ];
                    }
                    if (in_array($q->tipo, [
                        Calendario_Impositivo_Dj_Quebranto::TIPO_GANANCIA,
                        Calendario_Impositivo_Dj_Quebranto::TIPO_ABSORBIDO,
                    ], true)) {
                        $quebPorAnio[$y]['tipo'] = (string) $q->tipo;
                    }
                    if ($q->tipo === Calendario_Impositivo_Dj_Quebranto::TIPO_QUEBRANTO) {
                        $quebPorAnio[$y]['generado'] += (float) $q->generado;
                    }
                    $quebPorAnio[$y]['utilizado'] += (float) $q->utilizado;
                    $quebPorAnio[$y]['remanente'] += (float) $q->remanente;
                }
            }

            $bpRow = Calendario_Impositivo_Dj_Bienes_Personales::query()
                ->where('empresa_id', $empresaId)
                ->where('periodo_fiscal', $periodoFiscal)
                ->first();
            if ($bpRow) {
                $bp['impuesto_determinado'] += (float) $bpRow->impuesto_determinado;
                $bp['compensado_ganancias'] += (float) $bpRow->compensado_ganancias;
                $bp['compensado_iva'] += (float) $bpRow->compensado_iva;
                $bp['pagado_efectivo'] += (float) $bpRow->pagado_efectivo;
                $bp['periodo_anterior'] += (float) $bpRow->periodo_anterior;
            }
        }

        ksort($quebPorAnio);
        $g['quebrantos'] = array_values($quebPorAnio);
        $g['periodo_fiscal'] = $periodoFiscal;

        return ['ganancias' => $g, 'bp' => $bp];
    }
}
