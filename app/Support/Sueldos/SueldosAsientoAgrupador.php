<?php

namespace App\Support\Sueldos;

use App\Models\Contable\Centrocosto;
use App\Models\Contable\Cuentacontable;
use App\Models\Sueldos\Concepto_Sueldos;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Models\Sueldos\Liquidacion_Detalle_Sueldos;
use App\Models\Sueldos\Liquidacion_Recibo_Sueldos;
use App\Models\Sueldos\Liquidacion_Sueldos;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Sueldos\ConceptoAjusteRedondeoSupport;

/**
 * Detalle de la corrida → líneas por cuenta + centro de costo + D/H.
 * Solo conceptos con override de imputación (AS Anita). No usa fallback
 * por tipo: eso duplicaría los haberes que ya van dentro de 3501/3502/…
 * Tampoco postea retenciones/aportes de recibo (1510, 1530, …) si en la
 * misma corrida ya hay un AS informativo (3523, 3524, …) cuya fórmula los
 * consolida con im()/im_rango() — ese doble Haber desbalanceaba el cierre.
 * Si no hay AS consolidadores (p. ej. ajuste sin pack 35xx), postea por
 * cuentas automáticas / rubro / tipo los conceptos imputables; si no, el
 * Debe queda vacío y solo el neto al Haber (incidente ajustes 11/2026).
 * Con pack AS presente (3501/3522/…), el fallback queda apagado: postear
 * 230/997/520 por automática duplicaba el Debe y desbalanceaba el cierre.
 * Si falta el AS 3522 —o difiere del neto de recibos—, el haber a pagar es
 * el neto de los recibos (el neto manda).
 * En Anita la línea de cargas resta las provisiones (3534/3536/3560). En una
 * corrida SAC sola esa resta puede superar el debe de 3502: el neto negativo
 * se imputa al haber de la misma cuenta, igual que el neto de la línea Anita.
 * Descartar el negativo desbalanceaba el asiento del SAC.
 */
final class SueldosAsientoAgrupador
{
    /** Bases/totales/auxiliares: no postear por fallback (van dentro de AS 3501 / brutos). */
    private const CODIGOS_BASE_NO_POSTEAR = [230, 997, 999, 1000, 1501, 1502];

    /**
     * @return array{
     *   empresa_id: int,
     *   total_debe: float,
     *   total_haber: float,
     *   haber_a_pagar: float,
     *   total_neto_cabecera: float,
     *   total_bruto_cabecera: float,
     *   total_contribuciones_recibos: float,
     *   lineas: list<array<string, mixed>>,
     *   informe_conceptos: list<array<string, mixed>>,
     *   errores: list<string>,
     *   advertencias: list<string>,
     *   conceptos_usados: int,
     *   renglones_omitidos: int
     * }
     */
    public static function armar(Liquidacion_Sueldos $liq): array
    {
        $empresaId = (int) $liq->empresa_id;
        $detalles = Liquidacion_Detalle_Sueldos::query()
            ->where('liquidacion_id', $liq->id)
            ->whereNotNull('concepto_id')
            ->where('importe', '!=', 0)
            ->with(['concepto:id,codigo,descripcion,tipo,formula'])
            ->get();

        $empleadoIds = $detalles->pluck('empleado_id')->unique()->filter()->values()->all();
        $ccPorEmpleado = $empleadoIds === []
            ? collect()
            : Empleado_Sueldos::query()->whereIn('id', $empleadoIds)->pluck('centrocosto_id', 'id');

        // codigo recibo → codigo AS informativo que ya lo consolida (p. ej. 1510 → 3523).
        $cubiertosPorAs = self::codigosCubiertosPorAsInformativos($empresaId, $detalles);
        $hayPackAs = self::hayPackAsEnCorrida($empresaId, $detalles);

        $acum = [];
        $restas = [];
        $errores = [];
        $conceptosUsados = [];
        $informe = [];
        $omitidos = 0;

        foreach ($detalles as $detalle) {
            $concepto = $detalle->concepto;
            if ($concepto === null) {
                $omitidos++;
                continue;
            }

            $importe = round((float) $detalle->importe, 2);
            if (abs($importe) < 0.01) {
                continue;
            }

            $cid = (int) $concepto->id;
            if ((string) $detalle->columna === 'neto' || (string) $concepto->tipo === 'neto') {
                $omitidos++;
                self::acumularInforme($informe, $concepto, $importe, 'omitido', false, 0, 0, 'Neto: va por sueldos.a_pagar, no se imputa.');
                continue;
            }

            $codigoConcepto = (int) $concepto->codigo;
            $resuelto = SueldosAsientoMapeoSupport::resolver($empresaId, $concepto);
            $origen = (string) ($resuelto['origen'] ?? '');
            $debeId = (int) ($resuelto['cuenta_debe_id'] ?? 0);
            $haberId = (int) ($resuelto['cuenta_haber_id'] ?? 0);
            $asQueCubre = (int) ($cubiertosPorAs[$codigoConcepto] ?? 0);
            // Si un AS (p. ej. 3518) ya suma el concepto vía im()/im_rango(), no lo
            // postees otra vez… salvo línea propia del asiento Anita nro 1
            // (observación "Anita ASIENTO…"): caso 301 ART → Haber 114030002.
            // No aplica a overrides locales (p. ej. vacaciones sobre 1510/1520).
            if ($asQueCubre > 0 && (string) $concepto->tipo !== 'informativo') {
                $obsMapa = (string) ($resuelto['observacion'] ?? '');
                $tieneLineaAnitaAsiento = $origen === 'concepto'
                    && ($debeId > 0 || $haberId > 0)
                    && str_starts_with($obsMapa, 'Anita ASIENTO');
                if (! $tieneLineaAnitaAsiento) {
                    $omitidos++;
                    self::acumularInforme(
                        $informe,
                        $concepto,
                        $importe,
                        'cubierto_as',
                        false,
                        0,
                        0,
                        'Incluido en AS '.$asQueCubre.': no se postea para no duplicar el Haber/Debe.'
                    );
                    continue;
                }
            }

            $usaFallback = false;

            if ($origen !== 'concepto') {
                if (self::permiteFallbackImputacion($concepto, $origen, $debeId, $haberId, $cubiertosPorAs, $hayPackAs)) {
                    $usaFallback = true;
                } else {
                    $omitidos++;
                    self::acumularInforme(
                        $informe,
                        $concepto,
                        $importe,
                        $origen !== '' ? $origen : 'sin_as',
                        false,
                        $debeId,
                        $haberId,
                        self::motivoOmitido($concepto, $origen)
                    );
                    continue;
                }
            }

            if ($debeId <= 0 && $haberId <= 0) {
                $errores[] = 'Concepto AS '.$concepto->codigo.' ('.$concepto->descripcion.') sin cuenta debe/haber.';
                self::acumularInforme($informe, $concepto, $importe, $origen !== '' ? $origen : 'concepto', false, 0, 0, 'Override sin cuenta.');
                continue;
            }

            $ccId = (int) ($ccPorEmpleado[$detalle->empleado_id] ?? 0);
            $obs = $concepto->codigo.' '.$concepto->descripcion;
            $abs = abs($importe);
            $invertido = $importe < 0;
            if ($debeId > 0) {
                self::sumar($acum, $debeId, $ccId, $invertido ? 'H' : 'D', $abs, $obs);
            }
            if ($haberId > 0) {
                self::sumar($acum, $haberId, $ccId, $invertido ? 'D' : 'H', $abs, $obs);
            }

            $restaCodigo = trim((string) ($resuelto['resta_codigo'] ?? ''));
            if ($restaCodigo !== '') {
                $restas[] = [
                    'codigo' => $restaCodigo,
                    'cc_id' => $ccId,
                    'importe' => $importe,
                ];
            }

            $conceptosUsados[$cid] = true;
            self::acumularInforme(
                $informe,
                $concepto,
                $importe,
                $usaFallback ? $origen : 'concepto',
                true,
                $debeId,
                $haberId,
                $usaFallback
                    ? 'Sin AS 35xx en la corrida: imputación por '.$origen.'.'
                    : 'Override AS.'
            );
        }

        $restasAlHaber = 0.0;
        $advertenciasResta = null;
        foreach ($restas as $resta) {
            $cuentaId = self::cuentaIdPorCodigo($empresaId, $resta['codigo']);
            if ($cuentaId === null) {
                $errores[] = 'No existe la cuenta '.$resta['codigo'].' para restar cargas (empresa '.$empresaId.').';
                continue;
            }
            $ccId = (int) $resta['cc_id'];
            $claveD = self::clave($cuentaId, $ccId, 'D');
            $claveH = self::clave($cuentaId, $ccId, 'H');
            $debe = isset($acum[$claveD]) ? round((float) $acum[$claveD]['importe'], 2) : 0.0;
            $haber = isset($acum[$claveH]) ? round((float) $acum[$claveH]['importe'], 2) : 0.0;
            $obs = (string) ($acum[$claveD]['observacion'] ?? $acum[$claveH]['observacion'] ?? 'Cargas sociales');
            if ($debe < 0.01 && $haber < 0.01) {
                $errores[] = 'Resta '.$resta['codigo'].' sin línea de cargas en el centro de costo '
                    .($ccId > 0 ? $ccId : 'sin CC').'.';
                continue;
            }
            // Neto de la línea Anita: +cargas − provisión. Si queda negativo, va al haber.
            $neto = round($debe - $haber - (float) $resta['importe'], 2);
            unset($acum[$claveD], $acum[$claveH]);
            if ($neto >= 0.01) {
                self::sumar($acum, $cuentaId, $ccId, 'D', $neto, $obs);
            } elseif ($neto <= -0.01) {
                self::sumar($acum, $cuentaId, $ccId, 'H', abs($neto), $obs);
                $restasAlHaber = round($restasAlHaber + abs($neto) - $haber, 2);
            }
        }
        if ($restasAlHaber >= 0.01) {
            $advertenciasResta = 'La provisión superó las cargas de esta corrida en $ '
                .number_format($restasAlHaber, 2, ',', '.')
                .': el neto se imputó al haber de la cuenta de cargas, como en el asiento Anita.';
        }

        $recibos = Liquidacion_Recibo_Sueldos::query()
            ->where('liquidacion_id', $liq->id)
            ->get(['empleado_id', 'neto_a_pagar', 'total_bruto', 'total_contribuciones']);

        $faltanCc = $recibos->pluck('empleado_id')->unique()->filter()
            ->diff($ccPorEmpleado->keys());
        if ($faltanCc->isNotEmpty()) {
            $extra = Empleado_Sueldos::query()->whereIn('id', $faltanCc->all())->pluck('centrocosto_id', 'id');
            $ccPorEmpleado = $ccPorEmpleado->union($extra);
        }

        $netoPorCc = [];
        $totalBrutoRecibos = 0.0;
        $totalContribRecibos = 0.0;
        foreach ($recibos as $recibo) {
            $ccRecibo = (int) ($ccPorEmpleado[$recibo->empleado_id] ?? 0);
            $netoPorCc[$ccRecibo] = ($netoPorCc[$ccRecibo] ?? 0.0) + (float) $recibo->neto_a_pagar;
            $totalBrutoRecibos += (float) $recibo->total_bruto;
            $totalContribRecibos += (float) $recibo->total_contribuciones;
        }

        $aPagarId = (int) (CuentaAutomaticaResolver::resolverId(
            $empresaId,
            CuentaAutomaticaClaves::SUELDOS_A_PAGAR
        ) ?? 0);

        $haberAPagarExistente = 0.0;
        foreach ($acum as $fila) {
            if ($aPagarId > 0 && (int) $fila['cuenta_id'] === $aPagarId && $fila['dh'] === 'H') {
                $haberAPagarExistente += round((float) $fila['importe'], 2);
            }
        }
        $haberAPagarExistente = round($haberAPagarExistente, 2);
        $netoCab = round((float) ($liq->total_neto ?? 0), 2);
        $advertencias = [];
        if (! empty($advertenciasResta)) {
            $advertencias[] = $advertenciasResta;
        }
        $tolNeto = SueldosAsientoCalidadCierreSupport::toleranciaCabecera();

        if ($netoCab >= 0.01 && $aPagarId <= 0) {
            $errores[] = 'Falta la cuenta automática sueldos.a_pagar para cerrar el neto.';
        } elseif ($netoCab >= 0.01 && (
            $haberAPagarExistente < 0.01
            || abs($haberAPagarExistente - $netoCab) >= $tolNeto
        )) {
            // El neto de recibos manda: si falta 3522 o difiere (p. ej. 3009 resta
            // im(520) sin haberlo sumado), reemplazamos el Haber a pagar.
            if ($haberAPagarExistente >= 0.01) {
                self::quitarCuentaDh($acum, $aPagarId, 'H');
                self::quitarCuentaDh($acum, $aPagarId, 'D');
            }
            foreach ($netoPorCc as $ccId => $impNeto) {
                $impNeto = round((float) $impNeto, 2);
                if ($impNeto >= 0.01) {
                    self::sumar($acum, $aPagarId, (int) $ccId, 'H', $impNeto, 'Sueldos a pagar (neto de recibos)');
                } elseif ($impNeto <= -0.01) {
                    self::sumar($acum, $aPagarId, (int) $ccId, 'D', abs($impNeto), 'Sueldos a pagar (neto de recibos)');
                }
            }
            if ($haberAPagarExistente < 0.01) {
                $advertencias[] = 'No vino el AS 3522: se imputó el neto de los recibos en sueldos a pagar.';
            } else {
                $advertencias[] = 'AS 3522 ('.number_format($haberAPagarExistente, 2, ',', '.')
                    .') difiere del neto de recibos ('.number_format($netoCab, 2, ',', '.')
                    .'): se imputó el neto en sueldos a pagar.';
            }
        }

        // Centavos por CC al sumar AS unilaterales redondeados por legajo.
        // El neto (3522 / a_pagar) no se toca: el ajuste va a REDONDEO (concepto 3000).
        self::absorberRedondeoPorCentro($acum, $empresaId, $advertencias);

        $cuentaIds = [];
        $ccIds = [];
        foreach ($acum as $fila) {
            if (round((float) $fila['importe'], 2) < 0.01) {
                continue;
            }
            $cuentaIds[] = (int) $fila['cuenta_id'];
            if ((int) $fila['cc_id'] > 0) {
                $ccIds[] = (int) $fila['cc_id'];
            }
        }
        foreach ($informe as $filaInf) {
            foreach (['cuenta_debe_id', 'cuenta_haber_id'] as $campoCuenta) {
                $idInf = (int) ($filaInf[$campoCuenta] ?? 0);
                if ($idInf > 0) {
                    $cuentaIds[] = $idInf;
                }
            }
        }

        $cuentas = $cuentaIds === []
            ? collect()
            : Cuentacontable::query()
                ->whereIn('id', array_values(array_unique($cuentaIds)))
                ->get(['id', 'codigo', 'nombre', 'empresa_id'])
                ->keyBy('id');
        $centros = $ccIds === []
            ? collect()
            : Centrocosto::query()
                ->whereIn('id', array_values(array_unique($ccIds)))
                ->get(['id', 'codigo', 'nombre'])
                ->keyBy('id');

        $lineas = [];
        $totalDebe = 0.0;
        $totalHaber = 0.0;
        $haberAPagar = 0.0;
        foreach ($acum as $fila) {
            $importe = round((float) $fila['importe'], 2);
            if ($importe < 0.01) {
                continue;
            }
            $cuenta = $cuentas[$fila['cuenta_id']] ?? null;
            if ($cuenta === null) {
                $errores[] = 'Cuenta id '.$fila['cuenta_id'].' no encontrada.';
                continue;
            }
            if ((int) $cuenta->empresa_id !== $empresaId) {
                $errores[] = 'La cuenta '.$cuenta->codigo.' no pertenece a la empresa de la corrida.';
                continue;
            }
            $cc = ((int) $fila['cc_id'] > 0) ? ($centros[$fila['cc_id']] ?? null) : null;
            $esDebe = $fila['dh'] === 'D';
            if ($esDebe) {
                $totalDebe += $importe;
            } else {
                $totalHaber += $importe;
                if ($aPagarId > 0 && (int) $fila['cuenta_id'] === $aPagarId) {
                    $haberAPagar += $importe;
                }
            }
            $lineas[] = [
                'cuentacontable_id' => (int) $fila['cuenta_id'],
                'cuenta_codigo' => (string) $cuenta->codigo,
                'cuenta_nombre' => (string) $cuenta->nombre,
                'centrocosto_id' => (int) $fila['cc_id'] > 0 ? (int) $fila['cc_id'] : null,
                'centrocosto_codigo' => $cc ? (string) $cc->codigo : '',
                'centrocosto_nombre' => $cc ? (string) $cc->nombre : '',
                'dh' => $fila['dh'],
                'debe' => $esDebe ? $importe : 0.0,
                'haber' => $esDebe ? 0.0 : $importe,
                'observacion' => $fila['observacion'],
            ];
        }

        usort($lineas, function (array $a, array $b): int {
            $cmp = strcmp((string) $a['cuenta_codigo'], (string) $b['cuenta_codigo']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = ((int) ($a['centrocosto_id'] ?? 0)) <=> ((int) ($b['centrocosto_id'] ?? 0));
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp((string) $a['dh'], (string) $b['dh']);
        });

        $informeConceptos = self::hidratarInforme($informe, $cuentas);
        usort($informeConceptos, fn (array $a, array $b) => ((int) $a['codigo']) <=> ((int) $b['codigo']));

        $modo = SueldosAsientoModoSupport::resolver($empresaId);
        $grupos = self::gruposDesdeLineas($lineas, $modo);

        return [
            'empresa_id' => $empresaId,
            'modo' => $modo,
            'total_debe' => round($totalDebe, 2),
            'total_haber' => round($totalHaber, 2),
            'haber_a_pagar' => round($haberAPagar, 2),
            'total_neto_cabecera' => $netoCab,
            'total_bruto_cabecera' => round((float) ($liq->total_bruto ?? $totalBrutoRecibos), 2),
            'total_contribuciones_recibos' => round($totalContribRecibos, 2),
            'lineas' => $lineas,
            'grupos' => $grupos,
            'informe_conceptos' => $informeConceptos,
            'errores' => $errores,
            'advertencias' => $advertencias,
            'conceptos_usados' => count($conceptosUsados),
            'renglones_omitidos' => $omitidos,
        ];
    }

    /**
     * ERP: un grupo con las líneas tal cual (CC en todas).
     * Anita: un grupo por CC de origen; dentro, las cuentas 2xx pasan a CC 0.
     *
     * @param  list<array<string, mixed>>  $lineas
     * @return list<array{centrocosto_id: int|null, etiqueta: string, lineas: list<array<string, mixed>>, total_debe: float, total_haber: float}>
     */
    private static function gruposDesdeLineas(array $lineas, string $modo): array
    {
        if (SueldosAsientoModoSupport::normalizar($modo) !== SueldosAsientoModoSupport::ANITA) {
            return [self::paqueteGrupo($lineas, null, 'Un asiento (modo ERP)')];
        }

        $buckets = [];
        $etiquetas = [];
        foreach ($lineas as $linea) {
            $cc = (int) ($linea['centrocosto_id'] ?? 0);
            $buckets[$cc][] = $linea;
            if (! isset($etiquetas[$cc])) {
                $cod = trim((string) ($linea['centrocosto_codigo'] ?? ''));
                $nom = trim((string) ($linea['centrocosto_nombre'] ?? ''));
                $etiquetas[$cc] = $cc > 0
                    ? trim($cod.' '.$nom)
                    : 'Sin centro de costo';
            }
        }
        ksort($buckets);

        $grupos = [];
        foreach ($buckets as $cc => $filas) {
            $lsOut = [];
            foreach ($filas as $linea) {
                if (SueldosAsientoModoSupport::esCuentaPasivo((string) ($linea['cuenta_codigo'] ?? ''))) {
                    $linea['centrocosto_id'] = null;
                    $linea['centrocosto_codigo'] = '';
                    $linea['centrocosto_nombre'] = '';
                }
                $lsOut[] = $linea;
            }
            $grupos[] = self::paqueteGrupo(
                $lsOut,
                $cc > 0 ? $cc : null,
                $etiquetas[$cc] ?? 'Centro de costo'
            );
        }

        return $grupos;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return array{centrocosto_id: int|null, etiqueta: string, lineas: list<array<string, mixed>>, total_debe: float, total_haber: float}
     */
    private static function paqueteGrupo(array $lineas, ?int $ccId, string $etiqueta): array
    {
        $debe = 0.0;
        $haber = 0.0;
        foreach ($lineas as $linea) {
            $debe += (float) ($linea['debe'] ?? 0);
            $haber += (float) ($linea['haber'] ?? 0);
        }

        return [
            'centrocosto_id' => $ccId,
            'etiqueta' => $etiqueta,
            'lineas' => $lineas,
            'total_debe' => round($debe, 2),
            'total_haber' => round($haber, 2),
        ];
    }

    /**
     * Absorbe desbalances de centavos por centro de costo en la cuenta REDONDEO
     * (AS del concepto 3000). Solo actúa bajo la tolerancia de cabecera ($1) y
     * nunca toca sueldos a pagar.
     *
     * @param  array<string, array{cuenta_id: int, cc_id: int, dh: string, importe: float, observacion: string}>  $acum
     * @param  list<string>  $advertencias
     */
    private static function absorberRedondeoPorCentro(array &$acum, int $empresaId, array &$advertencias): void
    {
        $tolDiario = SueldosAsientoCuadreSupport::tolerancia();
        // Misma cota que SueldosAsientoCalidadCierreSupport::toleranciaCabecera().
        $tolMax = 1.00;
        $redondeoId = self::cuentaRedondeoId($empresaId);
        if ($redondeoId === null) {
            return;
        }

        $porCc = [];
        foreach ($acum as $fila) {
            $importe = round((float) $fila['importe'], 2);
            if ($importe < 0.01) {
                continue;
            }
            $cc = (int) $fila['cc_id'];
            if ($fila['dh'] === 'D') {
                $porCc[$cc]['d'] = ($porCc[$cc]['d'] ?? 0.0) + $importe;
            } else {
                $porCc[$cc]['h'] = ($porCc[$cc]['h'] ?? 0.0) + $importe;
            }
        }

        $absorbido = 0.0;
        foreach ($porCc as $ccId => $totales) {
            $diff = round((float) ($totales['d'] ?? 0) - (float) ($totales['h'] ?? 0), 2);
            if (abs($diff) < $tolDiario || abs($diff) >= $tolMax) {
                continue;
            }

            if ($diff > 0) {
                // Debe de más: bajar el gasto de redondeo si alcanza; si no, haber en REDONDEO.
                $claveD = self::clave($redondeoId, (int) $ccId, 'D');
                $disponible = isset($acum[$claveD]) ? round((float) $acum[$claveD]['importe'], 2) : 0.0;
                if ($disponible + 0.001 >= $diff) {
                    $acum[$claveD]['importe'] = round($disponible - $diff, 2);
                } else {
                    self::sumar(
                        $acum,
                        $redondeoId,
                        (int) $ccId,
                        'H',
                        $diff,
                        '3000 Ajuste redondeo diario'
                    );
                }
            } else {
                self::sumar(
                    $acum,
                    $redondeoId,
                    (int) $ccId,
                    'D',
                    abs($diff),
                    '3000 Ajuste redondeo diario'
                );
            }
            $absorbido = round($absorbido + abs($diff), 2);
        }

        if ($absorbido >= 0.01) {
            $advertencias[] = 'Se absorbió $ '.number_format($absorbido, 2, ',', '.')
                .' de redondeo diario en la cuenta REDONDEO para balancear el asiento por centro de costo.';
        }
    }

    private static function cuentaRedondeoId(int $empresaId): ?int
    {
        foreach (ConceptoAjusteRedondeoSupport::conceptosIdentificados() as $concepto) {
            $resuelto = SueldosAsientoMapeoSupport::resolver($empresaId, $concepto);
            $id = (int) ($resuelto['cuenta_debe_id'] ?? 0);
            if ($id > 0) {
                return $id;
            }
        }

        return self::cuentaIdPorCodigo($empresaId, '521060017');
    }

    /**
     * @param  array<string, array{cuenta_id: int, cc_id: int, dh: string, importe: float, observacion: string}>  $acum
     */
    private static function sumar(array &$acum, int $cuentaId, int $ccId, string $dh, float $importe, string $obs): void
    {
        $clave = self::clave($cuentaId, $ccId, $dh);
        if (! isset($acum[$clave])) {
            $acum[$clave] = [
                'cuenta_id' => $cuentaId,
                'cc_id' => $ccId,
                'dh' => $dh,
                'importe' => 0.0,
                'observacion' => $obs,
            ];
        }
        $acum[$clave]['importe'] = round($acum[$clave]['importe'] + $importe, 2);
    }

    private static function clave(int $cuentaId, int $ccId, string $dh): string
    {
        return $cuentaId.'|'.$ccId.'|'.$dh;
    }

    /**
     * @param  array<int, array<string, mixed>>  $informe
     */
    private static function acumularInforme(
        array &$informe,
        $concepto,
        float $importe,
        string $origen,
        bool $enAsiento,
        int $debeId,
        int $haberId,
        string $motivo
    ): void {
        $cid = (int) $concepto->id;
        if (! isset($informe[$cid])) {
            $informe[$cid] = [
                'concepto_id' => $cid,
                'codigo' => (int) $concepto->codigo,
                'descripcion' => (string) $concepto->descripcion,
                'tipo' => (string) $concepto->tipo,
                'importe' => 0.0,
                'origen' => $origen,
                'en_asiento' => $enAsiento,
                'cuenta_debe_id' => $debeId,
                'cuenta_haber_id' => $haberId,
                'motivo' => $motivo,
            ];
        }
        $informe[$cid]['importe'] = round((float) $informe[$cid]['importe'] + $importe, 2);
        if ($enAsiento) {
            $informe[$cid]['en_asiento'] = true;
            $informe[$cid]['origen'] = 'concepto';
        }
    }

    private static function motivoOmitido($concepto, string $origen): string
    {
        $tipo = (string) ($concepto->tipo ?? '');
        $codigo = (int) ($concepto->codigo ?? 0);
        if ($tipo === 'informativo') {
            return 'Informativo sin override AS: no entra al asiento.';
        }
        if (in_array($codigo, self::CODIGOS_BASE_NO_POSTEAR, true)) {
            return 'Base/total '.$codigo.': no se postea (va dentro de AS / brutos).';
        }
        if (SueldosAsientoMapeoSupport::esTipoImputable($tipo)) {
            return 'Sin override AS: se asume incluido en 35xx (no se postea para no duplicar).';
        }

        return $origen !== '' ? 'Origen '.$origen.': no se postea.' : 'Sin mapeo AS.';
    }

    /**
     * Corridas sin pack AS (ajuste, etc.): postear por automática/rubro/tipo
     * si el concepto es imputable y no está consolidado por un 35xx presente.
     * Con pack AS en la corrida, nunca fallback: 230/997/520 duplicaban el Debe.
     *
     * @param  array<int, int>  $cubiertosPorAs
     */
    private static function permiteFallbackImputacion(
        $concepto,
        string $origen,
        int $debeId,
        int $haberId,
        array $cubiertosPorAs,
        bool $hayPackAs = false
    ): bool {
        if ($hayPackAs) {
            return false;
        }
        if (! in_array($origen, ['automatica', 'rubro', 'tipo'], true)) {
            return false;
        }
        if ($debeId <= 0 && $haberId <= 0) {
            return false;
        }
        $codigo = (int) ($concepto->codigo ?? 0);
        if ($codigo <= 0 || isset($cubiertosPorAs[$codigo])) {
            return false;
        }
        if (in_array($codigo, self::CODIGOS_BASE_NO_POSTEAR, true)) {
            return false;
        }
        $tipo = (string) ($concepto->tipo ?? '');

        return SueldosAsientoMapeoSupport::esTipoImputable($tipo);
    }

    /**
     * ¿Hay al menos un AS informativo con override de concepto en la corrida?
     *
     * @param  \Illuminate\Support\Collection<int, Liquidacion_Detalle_Sueldos>  $detalles
     */
    private static function hayPackAsEnCorrida(int $empresaId, $detalles): bool
    {
        foreach ($detalles as $detalle) {
            $concepto = $detalle->concepto;
            if ($concepto === null || (string) $concepto->tipo !== 'informativo') {
                continue;
            }
            if (abs(round((float) $detalle->importe, 2)) < 0.01) {
                continue;
            }
            $codigo = (int) $concepto->codigo;
            if ($codigo < 3500 || $codigo > 3799) {
                continue;
            }
            $resuelto = SueldosAsientoMapeoSupport::resolver($empresaId, $concepto);
            if ((string) ($resuelto['origen'] ?? '') === 'concepto') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array{cuenta_id: int, cc_id: int, dh: string, importe: float, observacion: string}>  $acum
     */
    private static function quitarCuentaDh(array &$acum, int $cuentaId, string $dh): void
    {
        if ($cuentaId <= 0) {
            return;
        }
        foreach (array_keys($acum) as $clave) {
            $fila = $acum[$clave];
            if ((int) $fila['cuenta_id'] === $cuentaId && (string) $fila['dh'] === $dh) {
                unset($acum[$clave]);
            }
        }
    }

    /**
     * AS informativos (3501, 3523, …) con override en la corrida: códigos de recibo
     * que su fórmula ya suma vía im()/im_rango(). Esos no deben postearse aparte.
     *
     * @param  \Illuminate\Support\Collection<int, Liquidacion_Detalle_Sueldos>  $detalles
     * @return array<int, int> codigo_recibo => codigo_as
     */
    private static function codigosCubiertosPorAsInformativos(int $empresaId, $detalles): array
    {
        $codigosEnCorrida = [];
        foreach ($detalles as $detalle) {
            $c = $detalle->concepto;
            if ($c === null) {
                continue;
            }
            $imp = abs(round((float) $detalle->importe, 2));
            if ($imp < 0.01) {
                continue;
            }
            $codigosEnCorrida[(int) $c->codigo] = true;
        }

        $cubiertos = [];
        foreach ($detalles as $detalle) {
            $concepto = $detalle->concepto;
            if ($concepto === null || (string) $concepto->tipo !== 'informativo') {
                continue;
            }
            if (abs(round((float) $detalle->importe, 2)) < 0.01) {
                continue;
            }
            $resuelto = SueldosAsientoMapeoSupport::resolver($empresaId, $concepto);
            if ((string) ($resuelto['origen'] ?? '') !== 'concepto') {
                continue;
            }
            $codigoAs = (int) $concepto->codigo;
            foreach (self::codigosReferenciadosEnFormula((string) ($concepto->formula ?? '')) as $ref) {
                if ($ref === $codigoAs || ! isset($codigosEnCorrida[$ref])) {
                    continue;
                }
                // El primer AS que lo menciona manda (p. ej. 3523 sobre 1510).
                if (! isset($cubiertos[$ref])) {
                    $cubiertos[$ref] = $codigoAs;
                }
            }
        }

        return $cubiertos;
    }

    /**
     * @return list<int>
     */
    private static function codigosReferenciadosEnFormula(string $formula): array
    {
        if ($formula === '') {
            return [];
        }
        $out = [];
        if (preg_match_all('/\bim\s*\(\s*(\d+)\s*\)/i', $formula, $m)) {
            foreach ($m[1] as $cod) {
                $out[] = (int) $cod;
            }
        }
        if (preg_match_all('/\bim_rango\s*\(\s*(\d+)\s*,\s*(\d+)\s*\)/i', $formula, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $a = (int) $hit[1];
                $b = (int) $hit[2];
                if ($a > $b) {
                    [$a, $b] = [$b, $a];
                }
                // Rangos Anita de haberes/cargas son chicos; tope de seguridad.
                if (($b - $a) > 500) {
                    continue;
                }
                for ($n = $a; $n <= $b; $n++) {
                    $out[] = $n;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  array<int, array<string, mixed>>  $informe
     * @param  \Illuminate\Support\Collection<int, Cuentacontable>  $cuentas
     * @return list<array<string, mixed>>
     */
    private static function hidratarInforme(array $informe, $cuentas): array
    {
        $out = [];
        foreach ($informe as $fila) {
            $debe = $cuentas[(int) ($fila['cuenta_debe_id'] ?? 0)] ?? null;
            $haber = $cuentas[(int) ($fila['cuenta_haber_id'] ?? 0)] ?? null;
            $out[] = [
                'concepto_id' => (int) $fila['concepto_id'],
                'codigo' => (int) $fila['codigo'],
                'descripcion' => (string) $fila['descripcion'],
                'tipo' => (string) $fila['tipo'],
                'tipo_label' => ConceptoTipo::etiquetaTipo((string) $fila['tipo']),
                'importe' => round((float) $fila['importe'], 2),
                'origen' => (string) $fila['origen'],
                'origen_label' => $fila['en_asiento']
                    ? 'AS (concepto)'
                    : (($fila['origen'] ?? '') === 'omitido' ? 'Omitido' : 'No se postea'),
                'en_asiento' => (bool) $fila['en_asiento'],
                'cuenta_debe_codigo' => $debe ? (string) $debe->codigo : '',
                'cuenta_debe_nombre' => $debe ? (string) $debe->nombre : '',
                'cuenta_haber_codigo' => $haber ? (string) $haber->codigo : '',
                'cuenta_haber_nombre' => $haber ? (string) $haber->nombre : '',
                'motivo' => (string) $fila['motivo'],
            ];
        }

        return $out;
    }

    private static function cuentaIdPorCodigo(int $empresaId, string $codigo): ?int
    {
        $id = Cuentacontable::query()
            ->where('empresa_id', $empresaId)
            ->where('codigo', $codigo)
            ->value('id');

        $n = (int) $id;

        return $n > 0 ? $n : null;
    }
}
