<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Support\Contable\CalendarioImpositivoImpuestosSupport as Imp;
use Carbon\Carbon;

final class ImpuestosDashboardService
{
    public function __construct(
        private readonly ImpuestosMayorReader $mayor,
        private readonly ImpuestosSpAgregador $sp,
        private readonly ImpuestosCargaAnualService $cargaAnual,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function armar(string $nivel, string $empresa, int $anio, ?Carbon $hoy = null): array
    {
        $nivel = in_array($nivel, ['nacional', 'provincial', 'municipal'], true) ? $nivel : 'nacional';
        $empresa = Imp::normalizarEmpresa($empresa);
        $hoy = $hoy ?? Carbon::today();
        $periodos = Imp::periodosMes($anio, $hoy);
        $mesesCerrados = count($periodos);

        $base = [
            'nivel' => $nivel,
            'empresa' => $empresa,
            'anio' => $anio,
            'meses_cerrados' => $mesesCerrados,
            'periodos' => $periodos,
            'meses_corto' => Imp::MESES_CORTO,
            'empresas' => Imp::empresasOpciones(),
        ];

        return match ($nivel) {
            'provincial' => array_merge($base, $this->provincial($empresa, $periodos, $anio)),
            'municipal' => array_merge($base, $this->municipal($empresa, $periodos, $anio)),
            default => array_merge($base, $this->nacional($empresa, $periodos, $anio)),
        };
    }

    /**
     * @param  list<int>  $periodos
     * @return array<string, mixed>
     */
    private function nacional(string $empresa, array $periodos, int $anio): array
    {
        $dj = $this->cargaAnual->payloadDashboard($empresa, $anio);
        $series = $this->mayorSeriesEmpresas($empresa, $periodos, [
            Imp::CUENTA_ESPECIFICO,
            Imp::CUENTA_IVA_SAF,
            Imp::CUENTA_DEBITOS_CREDITOS,
        ]);

        $espPag = $this->serieMensual($periodos, function (int $p) use ($series) {
            return (float) ($series[Imp::CUENTA_ESPECIFICO][$p]['debe'] ?? 0);
        });
        $espCar = $this->serieMensual($periodos, function (int $p) use ($series) {
            $d = (float) ($series[Imp::CUENTA_ESPECIFICO][$p]['debe'] ?? 0);
            $h = (float) ($series[Imp::CUENTA_ESPECIFICO][$p]['haber'] ?? 0);

            return $d - $h;
        });

        $ivaSaf = $this->serieMensual($periodos, function (int $p) use ($series) {
            return (float) ($series[Imp::CUENTA_IVA_SAF][$p]['saldo_ejercicio'] ?? 0);
        });
        $ivaSaldo = $this->ivaSaldoFinal($empresa, $periodos);

        $dycMes = $this->serieMensual($periodos, function (int $p) use ($series) {
            return (float) ($series[Imp::CUENTA_DEBITOS_CREDITOS][$p]['debe'] ?? 0);
        });
        $ultimo = $periodos !== [] ? $periodos[array_key_last($periodos)] : null;
        $dycDisp = $ultimo
            ? (float) ($series[Imp::CUENTA_DEBITOS_CREDITOS][$ultimo]['saldo_ejercicio'] ?? 0)
            : 0.0;

        $espT = array_sum($espPag);
        $carT = array_sum($espCar);
        $ivaAPagar = array_sum(array_filter($ivaSaldo, fn ($v) => $v > 0));
        $idx = $periodos !== [] ? count($periodos) - 1 : null;
        $ivaSafUlt = $idx !== null ? (float) ($ivaSaf[$idx] ?? 0) : 0.0;

        $quebT = array_sum(array_column($dj['ganancias']['quebrantos'], 'remanente'));
        $bpDet = (float) $dj['bp']['impuesto_determinado'];

        return [
            'dj' => $dj,
            'tiles' => [
                [
                    'label' => 'Carga nacional '.$anio,
                    'valor' => $espT + $bpDet + $ivaAPagar,
                    'detalle' => 'Específico + BP + IVA a pagar',
                ],
                [
                    'label' => 'Saldo a favor IVA',
                    'valor' => $ivaSafUlt > 0 ? -$ivaSafUlt : 0.0,
                    'detalle' => 'Saldo al cierre de 114010-004',
                    'neg' => true,
                ],
                [
                    'label' => 'Débitos y créditos computable',
                    'valor' => $dycDisp,
                    'detalle' => 'Saldo cuenta 214010-005',
                    'neg' => true,
                ],
                [
                    'label' => 'Quebranto acumulado',
                    'valor' => $quebT,
                    'detalle' => 'Al 31/12/'.($anio - 1),
                ],
            ],
            'especifico' => [
                'pagado' => $espPag,
                'a_cargo' => $espCar,
                'total_pagado' => $espT,
                'total_a_cargo' => $carT,
                'pct_a_cargo' => $espT > 0 ? ($carT / $espT) * 100 : 0.0,
            ],
            'iva' => [
                'saldo_final' => $ivaSaldo,
                'a_pagar_anio' => $ivaAPagar,
                'saf_ultimo' => $ivaSafUlt,
            ],
            'dyc' => [
                'mensual' => $dycMes,
                'total' => array_sum($dycMes),
                'disponible' => $dycDisp,
                'promedio' => count($dycMes) > 0 ? array_sum($dycMes) / count($dycMes) : 0.0,
            ],
        ];
    }

    /**
     * @param  list<int>  $periodos
     * @return array<string, mixed>
     */
    private function provincial(string $empresa, array $periodos, int $anio): array
    {
        $series = $this->mayorSeriesEmpresas($empresa, $periodos, [
            Imp::CUENTA_IIBB_DEVENGADO,
            Imp::CUENTA_IIBB_PAGAR_BA,
            Imp::CUENTA_SAF_CABA_BSA,
            Imp::CUENTA_SAF_CABA_KSA_RSA,
        ]);
        $ventas = $this->ventasEmpresas($empresa, $periodos);

        $iibb = $this->serieMensual($periodos, function (int $p) use ($series) {
            return (float) ($series[Imp::CUENTA_IIBB_DEVENGADO][$p]['debe'] ?? 0);
        });
        // A pagar BA = Haber del mes de 214010-016 (provisión de la DJ), sin asiento de apertura.
        // El neto descuenta el pago del mes anterior y deja el saldo chico.
        $pagarBA = $this->serieMensual($periodos, function (int $p) use ($series) {
            return (float) ($series[Imp::CUENTA_IIBB_PAGAR_BA][$p]['haber_sin_apertura'] ?? 0);
        });

        $safCaba = $this->serieMensual($periodos, function (int $p) use ($series, $empresa) {
            if ($empresa === Imp::EMPRESA_BIYEMAS) {
                return abs((float) ($series[Imp::CUENTA_SAF_CABA_BSA][$p]['saldo_ejercicio'] ?? 0));
            }
            if ($empresa === Imp::EMPRESA_CONSOLIDADO) {
                return abs((float) ($series[Imp::CUENTA_SAF_CABA_BSA][$p]['saldo_ejercicio'] ?? 0))
                    + abs((float) ($series[Imp::CUENTA_SAF_CABA_KSA_RSA][$p]['saldo_ejercicio'] ?? 0));
            }

            return abs((float) ($series[Imp::CUENTA_SAF_CABA_KSA_RSA][$p]['saldo_ejercicio'] ?? 0));
        });

        $pagosCuenta = [];
        foreach ($periodos as $i => $p) {
            $pagosCuenta[] = (float) $iibb[$i] - (float) $pagarBA[$i];
        }

        $sp = $this->spEmpresas($empresa, $periodos, 'provincial');
        $inmob = $this->lineaSerie($sp, 'inmobiliario', $periodos);
        $patentes = $this->lineaSerie($sp, 'patentes', $periodos);
        $lic = $this->lineaSerie($sp, 'licencia_cfa', $periodos);
        $canonMaq = $this->lineaSerie($sp, 'canon_ent_maq', $periodos);
        $canonBingo = $this->lineaSerie($sp, 'canon_ent_bingo', $periodos);

        $I = array_sum($iibb);
        $V = array_sum($ventas);
        $P = array_sum($pagarBA);
        $canones = array_sum($lic) + array_sum($canonMaq) + array_sum($canonBingo);
        $idxUlt = count($periodos) > 0 ? count($periodos) - 1 : null;

        return [
            'tiles' => [
                [
                    'label' => 'Ingresos Brutos devengado '.$anio,
                    'valor' => $I,
                    'detalle' => 'Cuenta 521120-007',
                ],
                [
                    'label' => 'Alícuota efectiva',
                    'valor_txt' => $V > 0 ? number_format(($I / $V) * 100, 2, ',', '').' %' : '—',
                    'detalle' => 'IIBB / ventas (cuentas 41)',
                ],
                [
                    'label' => 'Saldo a favor CABA',
                    'valor' => $idxUlt !== null ? (float) $safCaba[$idxUlt] : 0.0,
                    'detalle' => 'Cuentas 214010-023 / 024',
                    'neg' => true,
                ],
                [
                    'label' => 'Cánones lotería y entidades '.$anio,
                    'valor' => $canones,
                    'detalle' => 'Inmobiliario: $ '.number_format(array_sum($inmob), 0, ',', '.').' · Patentes: $ '.number_format(array_sum($patentes), 0, ',', '.'),
                ],
            ],
            'iibb' => [
                'ventas' => $ventas,
                'devengado' => $iibb,
                'pagos_cuenta' => $pagosCuenta,
                'a_pagar_ba' => $pagarBA,
                'total_devengado' => $I,
                'total_ventas' => $V,
                'total_pagar' => $P,
                'alicuota' => $V > 0 ? ($I / $V) * 100 : 0.0,
            ],
            'saf_caba' => $safCaba,
            'inmobiliario' => $inmob,
            'patentes' => $patentes,
            'canones' => [
                'licencia_cfa' => $lic,
                'canon_ent_maq' => $canonMaq,
                'canon_ent_bingo' => $canonBingo,
            ],
            'sin_clasificar' => $sp['sin_clasificar'] ?? [],
            'conceptos_sin_mapear' => $sp['conceptos_sin_mapear'] ?? [],
        ];
    }

    /**
     * @param  list<int>  $periodos
     * @return array<string, mixed>
     */
    private function municipal(string $empresa, array $periodos, int $anio): array
    {
        $ventas = $this->ventasEmpresas($empresa, $periodos);
        $sp = $this->spEmpresas($empresa, $periodos, 'municipal');

        // Ajuste REBISCO publicidad
        if ($empresa === Imp::EMPRESA_REBISCO || $empresa === Imp::EMPRESA_CONSOLIDADO) {
            $pubMayor = $this->publicidadRebiscoSeries($empresa, $periodos);
            $sp['por_linea'] = $this->sp->aplicarAjustePublicidadRebisco($sp['por_linea'] ?? [], $pubMayor);
        }

        $lineasOrden = [
            'seguridad_higiene',
            'tasa_servicios_generales',
            'donacion',
            'publicidad',
            'estructuras_publicitarias',
            'maquinas_entretenimiento',
            'motores',
            'patentes_municipales',
            'shows',
            'canon_municipal_bingo',
        ];

        $rows = [];
        foreach ($lineasOrden as $linea) {
            $serie = $this->lineaSerie($sp, $linea, $periodos);
            if (abs(array_sum($serie)) < 0.005) {
                continue;
            }
            $rows[] = [
                'linea' => $linea,
                'label' => Imp::labelLinea($linea),
                'valores' => $serie,
                'total' => array_sum($serie),
            ];
        }

        $sinClas = [];
        foreach ($periodos as $i => $p) {
            $sinClas[] = (float) (($sp['sin_clasificar'][$p] ?? 0));
        }
        if (abs(array_sum($sinClas)) >= 0.005) {
            $rows[] = [
                'linea' => 'sin_clasificar',
                'label' => Imp::labelLinea('sin_clasificar'),
                'valores' => $sinClas,
                'total' => array_sum($sinClas),
            ];
        }

        $totMes = [];
        foreach ($periodos as $i => $_) {
            $totMes[$i] = 0.0;
            foreach ($rows as $r) {
                $totMes[$i] += (float) ($r['valores'][$i] ?? 0);
            }
        }
        $T = array_sum($totMes);
        $seh = $this->lineaSerie($sp, 'seguridad_higiene', $periodos);
        $SH = array_sum($seh);
        $V = array_sum($ventas);
        $don = array_sum($this->lineaSerie($sp, 'donacion', $periodos));
        $can = array_sum($this->lineaSerie($sp, 'canon_municipal_bingo', $periodos));

        return [
            'municipio' => Imp::municipioLabel($empresa),
            'tiles' => [
                [
                    'label' => 'Carga municipal '.$anio,
                    'valor' => $T,
                    'detalle' => Imp::municipioLabel($empresa),
                ],
                [
                    'label' => 'Seguridad e Higiene',
                    'valor' => $SH,
                    'detalle' => ($T > 0 ? number_format(($SH / $T) * 100, 2, ',', '').' %' : '—')
                        .' de la carga · '
                        .($V > 0 ? number_format(($SH / $V) * 100, 2, ',', '').' %' : '—')
                        .' de las ventas',
                ],
                [
                    'label' => 'Donación',
                    'valor' => $don,
                    'detalle' => $don > 0 ? 'Municipalidad de Avellaneda' : 'No aplica',
                ],
                [
                    'label' => 'Canon municipal bingo',
                    'valor' => $can,
                    'detalle' => 'Semanal Avellaneda / quincenal Varela',
                ],
            ],
            'rows' => $rows,
            'totales_mes' => $totMes,
            'total' => $T,
            'seguridad_higiene' => $seh,
            'ventas' => $ventas,
            'conceptos_sin_mapear' => $sp['conceptos_sin_mapear'] ?? [],
        ];
    }

    /**
     * @param  list<int>  $periodos
     * @param  list<int>  $cuentas
     * @return array<int, array<int, array{debe: float, haber: float, haber_sin_apertura: float, saldo_periodo: float, saldo_ejercicio: float}>>
     */
    private function mayorSeriesEmpresas(string $empresa, array $periodos, array $cuentas): array
    {
        $ids = Imp::empresaIds($empresa);
        $acc = [];
        foreach ($cuentas as $c) {
            $acc[$c] = [];
            foreach ($periodos as $p) {
                $acc[$c][$p] = [
                    'debe' => 0.0,
                    'haber' => 0.0,
                    'haber_sin_apertura' => 0.0,
                    'saldo_periodo' => 0.0,
                    'saldo_ejercicio' => 0.0,
                ];
            }
        }

        foreach ($ids as $empresaId) {
            $part = $this->mayor->seriesPorCuenta($empresaId, $cuentas, $periodos);
            foreach ($cuentas as $c) {
                foreach ($periodos as $p) {
                    $acc[$c][$p]['debe'] += (float) ($part[$c][$p]['debe'] ?? 0);
                    $acc[$c][$p]['haber'] += (float) ($part[$c][$p]['haber'] ?? 0);
                    $acc[$c][$p]['haber_sin_apertura'] += (float) ($part[$c][$p]['haber_sin_apertura'] ?? 0);
                    $acc[$c][$p]['saldo_periodo'] += (float) ($part[$c][$p]['saldo_periodo'] ?? 0);
                    $acc[$c][$p]['saldo_ejercicio'] += (float) ($part[$c][$p]['saldo_ejercicio'] ?? 0);
                }
            }
        }

        return $acc;
    }

    /**
     * @param  list<int>  $periodos
     * @return list<float>
     */
    private function ventasEmpresas(string $empresa, array $periodos): array
    {
        $ids = Imp::empresaIds($empresa);
        $sum = array_fill_keys($periodos, 0.0);
        foreach ($ids as $empresaId) {
            $v = $this->mayor->ventasMensuales($empresaId, $periodos);
            foreach ($periodos as $p) {
                $sum[$p] += (float) ($v[$p] ?? 0);
            }
        }

        return array_values(array_map(fn ($p) => (float) $sum[$p], $periodos));
    }

    /**
     * @param  list<int>  $periodos
     * @return array{por_linea: array<string, array<int, float>>, sin_clasificar: array<int, float>, conceptos_sin_mapear: list<string>}
     */
    private function spEmpresas(string $empresa, array $periodos, string $nivel): array
    {
        $ids = Imp::empresaIds($empresa);
        $porLinea = [];
        $sinClasificar = array_fill_keys($periodos, 0.0);
        $sinMapear = [];

        foreach ($ids as $empresaId) {
            $part = $this->sp->agregar($empresaId, $periodos, $nivel);
            foreach ($part['por_linea'] as $linea => $serie) {
                if (! isset($porLinea[$linea])) {
                    $porLinea[$linea] = array_fill_keys($periodos, 0.0);
                }
                foreach ($periodos as $p) {
                    $porLinea[$linea][$p] += (float) ($serie[$p] ?? 0);
                }
            }
            foreach ($periodos as $p) {
                $sinClasificar[$p] += (float) ($part['sin_clasificar'][$p] ?? 0);
            }
            foreach ($part['conceptos_sin_mapear'] as $c) {
                if (! in_array($c, $sinMapear, true)) {
                    $sinMapear[] = $c;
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
     * @param  list<int>  $periodos
     * @return array<int, float> YYYYMM => Debe − Haber de 521120-003
     */
    private function publicidadRebiscoSeries(string $empresa, array $periodos): array
    {
        $out = array_fill_keys($periodos, 0.0);
        $ids = $empresa === Imp::EMPRESA_CONSOLIDADO
            ? [Imp::EMPRESA_IDS[Imp::EMPRESA_REBISCO]]
            : Imp::empresaIds($empresa);

        foreach ($ids as $empresaId) {
            if ($empresaId !== Imp::EMPRESA_IDS[Imp::EMPRESA_REBISCO]) {
                continue;
            }
            $part = $this->mayor->seriesPorCuenta($empresaId, [Imp::CUENTA_PUBLICIDAD_RSA], $periodos);
            foreach ($periodos as $p) {
                $debe = (float) ($part[Imp::CUENTA_PUBLICIDAD_RSA][$p]['debe'] ?? 0);
                $haber = (float) ($part[Imp::CUENTA_PUBLICIDAD_RSA][$p]['haber'] ?? 0);
                $out[$p] += $debe - $haber;
            }
        }

        return $out;
    }

    /**
     * @param  array{por_linea?: array<string, array<int, float>>}  $sp
     * @param  list<int>  $periodos
     * @return list<float>
     */
    private function lineaSerie(array $sp, string $linea, array $periodos): array
    {
        $src = $sp['por_linea'][$linea] ?? [];
        $out = [];
        foreach ($periodos as $p) {
            $out[] = (float) ($src[$p] ?? 0);
        }

        return $out;
    }

    /**
     * Saldo final de IVA por mes, empresa por empresa (el consolidado suma posiciones, no stocks).
     *
     * @param  list<int>  $periodos
     * @return list<float>
     */
    private function ivaSaldoFinal(string $empresa, array $periodos): array
    {
        $sum = array_fill_keys($periodos, 0.0);
        foreach (Imp::empresaIds($empresa) as $empresaId) {
            $series = $this->mayor->seriesPorCuenta($empresaId, [
                Imp::CUENTA_IVA_SAF,
                Imp::CUENTA_IVA_DJ,
            ], $periodos);
            foreach ($periodos as $p) {
                $saf = (float) ($series[Imp::CUENTA_IVA_SAF][$p]['saldo_ejercicio'] ?? 0);
                $pagar = (float) ($series[Imp::CUENTA_IVA_DJ][$p]['haber_sin_apertura'] ?? 0);
                $sum[$p] += Imp::saldoFinalIva($saf, $pagar);
            }
        }

        $out = [];
        foreach ($periodos as $p) {
            $out[] = (float) $sum[$p];
        }

        return $out;
    }

    /**
     * @param  list<int>  $periodos
     * @param  callable(int): float  $fn
     * @return list<float>
     */
    private function serieMensual(array $periodos, callable $fn): array
    {
        $out = [];
        foreach ($periodos as $p) {
            $out[] = (float) $fn($p);
        }

        return $out;
    }
}
