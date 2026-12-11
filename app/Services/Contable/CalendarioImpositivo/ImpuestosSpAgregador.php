<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Models\Contable\Calendario_Impositivo_Impuesto_Concepto;
use App\Models\Solicitudpago\Sector_Solicitudpago;
use App\Models\Solicitudpago\Solicitudpago;
use App\Support\Contable\CalendarioImpositivoImpuestosSupport as Imp;
use App\Support\Solicitudpago\SolicitudpagoEstados;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Agrega solicitudes de pago por concepto → línea del tablero Impuestos.
 */
final class ImpuestosSpAgregador
{
    /** Conceptos que no van al tablero (ni a Sin clasificar). */
    private const EXCLUIR_PATRONES = [
        'SELLOS',
        'PLAN DE PAGO',
        'PLANES DE PAGO',
        'PLAN IIBB',
        'SICORE',
        'SUSS',
        'RETENCIONES',
        'PERCEPCIONES',
        'IMPUESTO ESPECIFICO',
        'IMPUESTO ESPECÍFICO',
        'VIALIDAD',
        'ALQUILER',
        'CONVENIO MULTILATERAL',
        'IVA A PAGAR',
        'OTROS PAGOS',
        'AGIP',
        'GANANCIAS',
        'BIENES PERSONALES',
    ];

    /** Líneas que se toman por concepto aunque la SP esté en otro sector. */
    private const LINEAS_CUALQUIER_SECTOR = [
        'estructuras_publicitarias',
    ];

    private ?Collection $mapa = null;

    private ?int $sectorImpuestosId = null;

    /**
     * @param  list<int>  $periodosMes  YYYYMM
     * @return array{
     *   por_linea: array<string, array<int, float>>,
     *   sin_clasificar: array<int, float>,
     *   conceptos_sin_mapear: list<string>
     * }
     */
    public function agregar(int $empresaId, array $periodosMes, ?string $nivel = null): array
    {
        $periodosMes = array_values(array_filter(array_map('intval', $periodosMes)));
        $porLinea = [];
        $sinClasificar = [];
        $sinMapear = [];
        foreach ($periodosMes as $p) {
            $sinClasificar[$p] = 0.0;
        }

        if ($empresaId <= 0 || $periodosMes === []) {
            return [
                'por_linea' => $porLinea,
                'sin_clasificar' => $sinClasificar,
                'conceptos_sin_mapear' => [],
            ];
        }

        $desde = Carbon::createFromFormat('Ym', (string) min($periodosMes))->startOfMonth()->toDateString();
        $hasta = Carbon::createFromFormat('Ym', (string) max($periodosMes))->endOfMonth()->toDateString();
        $periodosSet = array_fill_keys($periodosMes, true);

        $sectorId = $this->sectorImpuestosId();
        $patronesOtroSector = $this->patronesCualquierSector();

        $sps = Solicitudpago::query()
            ->with(['conceptos:id,codigo,nombre'])
            ->where('empresa_id', $empresaId)
            ->whereBetween('fecha', [$desde, $hasta])
            ->where(function ($q) use ($sectorId, $patronesOtroSector) {
                $q->where('sector_solicitudpago_id', $sectorId);
                if ($patronesOtroSector === []) {
                    return;
                }
                $q->orWhereHas('conceptos', function ($c) use ($patronesOtroSector) {
                    $c->where(function ($w) use ($patronesOtroSector) {
                        foreach ($patronesOtroSector as $patron) {
                            $w->orWhere('nombre', 'like', '%'.addcslashes($patron, '%_\\').'%');
                        }
                    });
                });
            })
            ->get();

        foreach ($sps as $sp) {
            if (! $this->estadoEvaluable($sp)) {
                continue;
            }
            $fecha = $sp->fecha ? Carbon::parse($sp->fecha) : null;
            if (! $fecha) {
                continue;
            }
            $periodo = (int) $fecha->format('Ym');
            if (! isset($periodosSet[$periodo])) {
                continue;
            }

            $concepto = trim((string) ($sp->conceptos?->nombre ?? $sp->detalle ?? ''));
            if ($this->excluidoDelTablero($concepto)) {
                continue;
            }
            $resuelto = $this->resolverLinea($concepto);
            $monto = abs((float) $sp->monto);

            if ($resuelto === null) {
                $sinClasificar[$periodo] = ($sinClasificar[$periodo] ?? 0) + $monto;
                if ($concepto !== '' && ! in_array($concepto, $sinMapear, true)) {
                    $sinMapear[] = $concepto;
                }
                continue;
            }

            if ($nivel !== null && $resuelto['nivel'] !== $nivel) {
                continue;
            }

            $linea = $resuelto['linea'];
            if (! isset($porLinea[$linea])) {
                $porLinea[$linea] = [];
                foreach ($periodosMes as $p) {
                    $porLinea[$linea][$p] = 0.0;
                }
            }
            $porLinea[$linea][$periodo] = ($porLinea[$linea][$periodo] ?? 0) + $monto;
        }

        if ($nivel === null || $nivel === 'municipal') {
            // Asegurar claves vacías para líneas municipales conocidas
            foreach (array_keys(Imp::LINEAS_LABEL) as $linea) {
                if (str_starts_with($linea, 'sin_')) {
                    continue;
                }
                if (! isset($porLinea[$linea]) && in_array($linea, [
                    'seguridad_higiene', 'tasa_servicios_generales', 'donacion', 'publicidad',
                    'estructuras_publicitarias', 'maquinas_entretenimiento', 'motores',
                    'patentes_municipales', 'shows', 'canon_municipal_bingo',
                ], true) && ($nivel === 'municipal' || $nivel === null)) {
                    // no forzar en provincial-only
                }
            }
        }

        return [
            'por_linea' => $porLinea,
            'sin_clasificar' => $sinClasificar,
            'conceptos_sin_mapear' => $sinMapear,
        ];
    }

    /**
     * Aplica ajuste REBISCO: el neto Debe − Haber de 521120-003 sale de S e H y pasa a Publicidad.
     * El neto cancela provisiones y reversiones del mismo mes.
     *
     * @param  array<string, array<int, float>>  $porLinea
     * @param  array<int, float>  $publicidadMayor  YYYYMM => Debe − Haber
     * @return array<string, array<int, float>>
     */
    public function aplicarAjustePublicidadRebisco(array $porLinea, array $publicidadMayor): array
    {
        if ($publicidadMayor === []) {
            return $porLinea;
        }

        if (! isset($porLinea['seguridad_higiene'])) {
            $porLinea['seguridad_higiene'] = [];
        }
        if (! isset($porLinea['publicidad'])) {
            $porLinea['publicidad'] = [];
        }

        foreach ($publicidadMayor as $periodo => $neto) {
            $neto = (float) $neto;
            if (abs($neto) < 0.005) {
                continue;
            }
            $porLinea['seguridad_higiene'][$periodo] = ($porLinea['seguridad_higiene'][$periodo] ?? 0) - $neto;
            $porLinea['publicidad'][$periodo] = ($porLinea['publicidad'][$periodo] ?? 0) + $neto;
        }

        return $porLinea;
    }

    /** @return list<string> */
    private function patronesCualquierSector(): array
    {
        $lineas = array_fill_keys(self::LINEAS_CUALQUIER_SECTOR, true);
        $out = [];
        foreach ($this->mapa() as $row) {
            if (! isset($lineas[(string) $row->linea])) {
                continue;
            }
            $patron = trim((string) $row->concepto_patron);
            if ($patron !== '' && ! in_array($patron, $out, true)) {
                $out[] = $patron;
            }
        }

        return $out;
    }

    public function excluidoDelTablero(string $concepto): bool
    {
        $up = mb_strtoupper(trim($concepto));
        if ($up === '') {
            return true;
        }
        foreach (self::EXCLUIR_PATRONES as $patron) {
            if (str_contains($up, $patron)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{linea: string, nivel: string}|null */
    public function resolverLinea(string $concepto): ?array
    {
        $conceptoUp = mb_strtoupper(trim($concepto));
        if ($conceptoUp === '') {
            return null;
        }

        foreach ($this->mapa() as $row) {
            $patron = mb_strtoupper(trim((string) $row->concepto_patron));
            if ($patron !== '' && str_contains($conceptoUp, $patron)) {
                return [
                    'linea' => (string) $row->linea,
                    'nivel' => (string) $row->nivel,
                ];
            }
        }

        return null;
    }

    public function estadoEvaluable(Solicitudpago $sp): bool
    {
        $estado = strtoupper(trim((string) $sp->estado));
        if (in_array($estado, [SolicitudpagoEstados::SUSPENDIDA, SolicitudpagoEstados::RECHAZADA], true)) {
            return false;
        }
        if (str_contains($estado, 'ANULAD')) {
            return false;
        }

        return true;
    }

    /** @return Collection<int, Calendario_Impositivo_Impuesto_Concepto> */
    private function mapa(): Collection
    {
        if ($this->mapa === null) {
            $this->mapa = Calendario_Impositivo_Impuesto_Concepto::query()
                ->where('activo', true)
                ->orderBy('orden')
                ->get();
        }

        return $this->mapa;
    }

    private function sectorImpuestosId(): int
    {
        if ($this->sectorImpuestosId === null) {
            $this->sectorImpuestosId = (int) (Sector_Solicitudpago::query()
                ->where('nombre', 'Impuestos')
                ->value('id') ?? 0);
        }

        return $this->sectorImpuestosId;
    }
}
