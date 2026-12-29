<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Support\Caja\InterbankingArchivoPagoAnitaReader;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportClaveSupport;

/**
 * Arma filas sábana desde pago + auxpag Anita (l-movim.c lee_auxpag), en memoria.
 */
final class PagosSabanaAnitaArmadoSupport
{
    /** @var list<string> */
    private const MEDIOS_EFECTIVO = ['EFE', 'EPY'];

    /** @var list<string> */
    private const MEDIOS_TRANSFERENCIA = [
        'ATE', 'TMB', 'TMK', 'TMR', 'GPB', 'MEP',
        'BBB', 'CO1', 'CO2', 'CO3', 'CQR', 'CTG',
    ];

    /** Códigos Anita de pago con tarjeta (antes se mezclaban con transferencia). */
    private const MEDIOS_TARJETA = ['TC1', 'TCM'];

    /** @var list<string> */
    private const INTERCOMPANY = ['ITC', 'KAN', 'REB', 'BIY'];

    /**
     * @param  list<object>  $pagos
     * @param  list<object>  $auxpags
     * @param  array<string, string>  $tesmae
     * @param  array<int, array{id: int, codigo: string, nombre: string}>  $empresasPorAnita
     * @param  array<string, array{id: int, codigo: string, nombre: string, cuit?: string}>  $proveedoresPorCodigo
     * @return list<array<string, mixed>>
     */
    public static function armarFilas(
        array $pagos,
        array $auxpags,
        array $tesmae,
        array $empresasPorAnita,
        array $proveedoresPorCodigo,
    ): array {
        $auxPorClave = [];
        foreach ($auxpags as $axp) {
            $clave = self::clavePago(
                (int) ($axp->axp_empresa ?? 0),
                (string) ($axp->axp_tipo ?? ''),
                (int) ($axp->axp_rec ?? 0),
            );
            $auxPorClave[$clave][] = $axp;
        }

        $filas = [];
        foreach ($pagos as $pago) {
            $empresaAnita = (int) ($pago->pag_empresa ?? 0);
            $tip = strtoupper(trim((string) ($pago->pag_tipo ?? '')));
            $nro = (int) ($pago->pag_rec ?? 0);
            if ($empresaAnita <= 0 || $tip === '' || $nro <= 0) {
                continue;
            }

            $clave = self::clavePago($empresaAnita, $tip, $nro);
            $lineas = $auxPorClave[$clave] ?? [];
            $desglose = self::desglosar($lineas, $tesmae);

            $codPro = InterbankingArchivoPagoAnitaReader::padProveedor($pago->pag_pro ?? '');
            $prov = $proveedoresPorCodigo[$codPro] ?? null;
            $emp = $empresasPorAnita[$empresaAnita] ?? null;

            $fechaYmd = (string) ($pago->pag_fecha ?? '');
            $fecha = strlen($fechaYmd) === 8
                ? substr($fechaYmd, 0, 4).'-'.substr($fechaYmd, 4, 2).'-'.substr($fechaYmd, 6, 2)
                : $fechaYmd;

            $totalMedios = $desglose['efectivo'] + $desglose['transferencia'] + $desglose['tarjeta'] + $desglose['ch_propios']
                + $desglose['ch_terceros'] + $desglose['doc_propios'] + $desglose['doc_terceros']
                + $desglose['varios'] + $desglose['intercompany'] + $desglose['creditos'] + $desglose['adelantos']
                + $desglose['retencion_iva'] + $desglose['retencion_gan'] + $desglose['retencion_ibr']
                + $desglose['retencion_suss'];
            $totalCab = abs((float) ($pago->pag_trec ?? 0));
            $totalPago = $totalMedios > 0.005 ? round($totalMedios, 2) : round($totalCab, 2);

            $filaBase = [
                'tipo_fila' => 'detalle',
                'origen' => 'anita',
                'pk_id' => 0,
                'pagoproveedor_id' => null,
                'caja_movimiento_id' => null,
                'solicitudpago_id' => null,
                'proveedor_id' => $prov['id'] ?? null,
                'proveedor_codigo' => $prov['codigo'] ?? ltrim($codPro, '0') ?: $codPro,
                'proveedor_nombre' => $prov['nombre'] ?? trim((string) ($pago->pag_entregado_a ?? '')),
                'proveedor_cuit' => $prov['cuit'] ?? '',
                'tip' => $tip,
                'numero_op' => (string) $nro,
                'fecha' => $fecha,
                'tipo_medio' => self::resolverTipoMedio($desglose),
                'total_pago' => $totalPago,
                'efectivo' => $desglose['efectivo'],
                'transferencia' => $desglose['transferencia'],
                'tarjeta' => $desglose['tarjeta'],
                'ch_propios' => $desglose['ch_propios'],
                'ch_terceros' => $desglose['ch_terceros'],
                'doc_propios' => $desglose['doc_propios'],
                'doc_terceros' => $desglose['doc_terceros'],
                'retencion_iva' => $desglose['retencion_iva'],
                'retencion_gan' => $desglose['retencion_gan'],
                'retencion_ibr' => $desglose['retencion_ibr'],
                'retencion_suss' => $desglose['retencion_suss'],
                'creditos' => $desglose['creditos'],
                'adelantos' => $desglose['adelantos'],
                'varios' => $desglose['varios'],
                'intercompany' => $desglose['intercompany'],
                'comprobantes' => implode(' | ', array_column($desglose['comprobantes_refs'], 'etiqueta')),
                'comprobantes_links' => [],
                'comprobantes_refs' => $desglose['comprobantes_refs'],
                'ch_prop_emi' => implode(' ', $desglose['ch_prop_emi']),
                'fecha_cheque' => (string) ($desglose['fecha_cheque'] ?? ''),
                'banco' => implode(' | ', array_values($desglose['bancos'])),
                'ch_terc_ent' => implode(' ', $desglose['ch_terc_ent']),
                'doc_prop_emit' => implode(' ', $desglose['doc_prop_emit']),
                'doc_terc_entr' => implode(' ', $desglose['doc_terc_entr']),
                'centros_costo' => '',
                'ordenes_compra' => '',
                'ordenes_compra_links' => [],
                'detalle' => trim((string) ($pago->pag_leyenda ?? '')),
                'anulado' => false,
                'anulado_ref' => '',
                'empresa_id' => $emp['id'] ?? $empresaAnita,
                'empresa' => $emp['codigo'] ?? (string) $empresaAnita,
                'empresa_nombre' => $emp['nombre'] ?? (string) $empresaAnita,
                'nombreempresa' => $emp['nombre'] ?? (string) $empresaAnita,
                'anita_empresa' => $empresaAnita,
                'anita_clave' => $clave,
            ];

            foreach (self::expandirFilaPorCuotasPropios($filaBase, $desglose['cuotas_ch_propios'] ?? []) as $fila) {
                $filas[] = $fila;
            }
        }

        usort($filas, static function (array $a, array $b): int {
            return [$a['fecha'], $a['numero_op'], $a['empresa_id']]
                <=> [$b['fecha'], $b['numero_op'], $b['empresa_id']];
        });

        return $filas;
    }

    /**
     * Una fila por cuota de cheque propio diferido (como OPG.TXT / Anita clásico).
     * Si hay 0–1 cuotas, deja la fila intacta.
     *
     * @param  array<string, mixed>  $fila
     * @param  list<array{importe: float, emi: string, fecha: string, banco: string}>  $cuotas
     * @return list<array<string, mixed>>
     */
    public static function expandirFilaPorCuotasPropios(array $fila, array $cuotas): array
    {
        if (count($cuotas) <= 1) {
            if (count($cuotas) === 1) {
                $c = $cuotas[0];
                if (($c['emi'] ?? '') !== '') {
                    $fila['ch_prop_emi'] = (string) $c['emi'];
                }
                if (($c['fecha'] ?? '') !== '') {
                    $fila['fecha_cheque'] = (string) $c['fecha'];
                }
                if (($c['banco'] ?? '') !== '') {
                    $fila['banco'] = (string) $c['banco'];
                }
            }

            return [$fila];
        }

        $chOriginal = round((float) ($fila['ch_propios'] ?? 0), 2);
        $totalOriginal = round((float) ($fila['total_pago'] ?? 0), 2);
        $otros = round($totalOriginal - $chOriginal, 2);

        $out = [];
        foreach ($cuotas as $i => $cuota) {
            $importe = round((float) ($cuota['importe'] ?? 0), 2);
            $filaCuota = $fila;
            $filaCuota['ch_propios'] = $importe;
            $filaCuota['ch_prop_emi'] = (string) ($cuota['emi'] ?? '');
            $filaCuota['fecha_cheque'] = (string) ($cuota['fecha'] ?? '');
            $filaCuota['banco'] = (string) ($cuota['banco'] ?? '');
            $filaCuota['tipo_medio'] = 'CHQ';

            if ($i === 0) {
                $filaCuota['total_pago'] = round($otros + $importe, 2);
            } else {
                foreach ([
                    'efectivo', 'transferencia', 'tarjeta', 'ch_terceros', 'doc_propios', 'doc_terceros',
                    'retencion_iva', 'retencion_gan', 'retencion_ibr', 'retencion_suss',
                    'creditos', 'adelantos', 'varios', 'intercompany',
                ] as $claveMedio) {
                    $filaCuota[$claveMedio] = 0.0;
                }
                $filaCuota['comprobantes'] = '';
                $filaCuota['comprobantes_links'] = [];
                $filaCuota['comprobantes_refs'] = [];
                $filaCuota['ch_terc_ent'] = '';
                $filaCuota['doc_prop_emit'] = '';
                $filaCuota['doc_terc_entr'] = '';
                $filaCuota['centros_costo'] = '';
                $filaCuota['ordenes_compra'] = '';
                $filaCuota['ordenes_compra_links'] = [];
                $filaCuota['total_pago'] = $importe;
            }

            $out[] = $filaCuota;
        }

        return $out;
    }

    /**
     * Fallback Anita: fecha de pago del cheque (axp_fecha_co). No usa la fecha de la OP.
     *
     * @param  array<string, mixed>  $out
     */
    private static function sumarFechaCheque(array &$out, object $axp, string $clave): void
    {
        $fechaTxt = self::fechaChequeDmyDesdeAxp($axp);
        if ($fechaTxt === '') {
            return;
        }
        $out['fechas_cheque'][$clave] = $fechaTxt;
    }

    private static function fechaChequeDmyDesdeAxp(object $axp): string
    {
        $iso = ComprobanteProveedorAnitaImportClaveSupport::fechaIsoDesdeAnita($axp->axp_fecha_co ?? '');
        if ($iso === '') {
            return '';
        }
        $partes = explode('-', $iso);

        return sprintf(
            '%02d/%02d/%04d',
            (int) ($partes[2] ?? 0),
            (int) ($partes[1] ?? 0),
            (int) ($partes[0] ?? 0),
        );
    }

    /**
     * Distingue cuotas diferidas con el mismo nro (como cpromae: nro + fecha).
     */
    private static function claveCuotaCheque(string $base, object $axp): string
    {
        $fechaTxt = self::fechaChequeDmyDesdeAxp($axp);
        if ($fechaTxt === '') {
            return $base;
        }

        return $base.'@'.$fechaTxt;
    }

    public static function clavePago(int $empresa, string $tipo, int $rec): string
    {
        return $empresa.'|'.strtoupper(trim($tipo)).'|'.$rec;
    }

    /**
     * Mismos cortes que la sábana (efectivo, varios, comprobantes, …).
     *
     * @param  list<object>  $lineas
     * @param  array<string, string>  $tesmae
     * @return array<string, mixed>
     */
    public static function desgloseMedios(array $lineas, array $tesmae): array
    {
        return self::desglosar($lineas, $tesmae);
    }

    /**
     * @param  list<object>  $lineas
     * @param  array<string, string>  $tesmae
     * @return array<string, mixed>
     */
    private static function desglosar(array $lineas, array $tesmae): array
    {
        $out = [
            'efectivo' => 0.0,
            'transferencia' => 0.0,
            'tarjeta' => 0.0,
            'ch_propios' => 0.0,
            'ch_terceros' => 0.0,
            'doc_propios' => 0.0,
            'doc_terceros' => 0.0,
            'creditos' => 0.0,
            'adelantos' => 0.0,
            'varios' => 0.0,
            'intercompany' => 0.0,
            'retencion_iva' => 0.0,
            'retencion_gan' => 0.0,
            'retencion_ibr' => 0.0,
            'retencion_suss' => 0.0,
            'comprobantes' => [],
            'comprobantes_refs' => [],
            'ch_prop_emi' => [],
            'fechas_cheque' => [],
            'cuotas_ch_propios' => [],
            'ch_terc_ent' => [],
            'doc_prop_emit' => [],
            'doc_terc_entr' => [],
            'bancos' => [],
        ];

        foreach ($lineas as $axp) {
            $tipoAp = strtoupper(trim((string) ($axp->axp_tipo_ap ?? '')));
            $monto = abs((float) ($axp->axp_monto_ap ?? 0));
            $nro = trim((string) ($axp->axp_nro ?? ''));
            $bancoCod = strtoupper(trim((string) ($axp->axp_banco ?? '')));
            $bancoNom = $tesmae[$bancoCod] ?? $bancoCod;

            if ($tipoAp === '' || $tipoAp === 'FIN') {
                continue;
            }

            if (in_array($tipoAp, ['CHP', 'CPC', 'CPA'], true)) {
                $out['ch_propios'] += $monto;
                $txt = '';
                if ($nro !== '' && $nro !== '0') {
                    $txt = $nro.($bancoNom !== '' ? '/'.mb_substr($bancoNom, 0, 4).'.' : '');
                }
                $fechaTxt = self::fechaChequeDmyDesdeAxp($axp);
                $claveCuota = self::claveCuotaCheque($txt !== '' ? $txt : 'P:'.$nro, $axp);
                if ($txt !== '') {
                    $out['ch_prop_emi'][$claveCuota] = $txt;
                }
                self::sumarFechaCheque($out, $axp, $claveCuota);
                if ($bancoNom !== '') {
                    $out['bancos'][$bancoNom] = $bancoNom;
                }
                $out['cuotas_ch_propios'][] = [
                    'importe' => round($monto, 2),
                    'emi' => $txt,
                    'fecha' => $fechaTxt,
                    'banco' => $bancoNom,
                ];
                continue;
            }

            if (in_array($tipoAp, ['CHT', 'CTC', 'CTA'], true)) {
                $out['ch_terceros'] += $monto;
                $claveCuota = self::claveCuotaCheque('T:'.$nro, $axp);
                if ($nro !== '' && $nro !== '0') {
                    $out['ch_terc_ent'][$claveCuota] = $nro;
                }
                self::sumarFechaCheque($out, $axp, $claveCuota);
                continue;
            }

            if (in_array($tipoAp, ['DOP', 'DPC'], true)) {
                $out['doc_propios'] += $monto;
                if ($nro !== '' && $nro !== '0') {
                    $out['doc_prop_emit'][$nro] = $nro;
                }
                continue;
            }

            if (in_array($tipoAp, ['DOT'], true)) {
                $out['doc_terceros'] += $monto;
                if ($nro !== '' && $nro !== '0') {
                    $out['doc_terc_entr'][$nro] = $nro;
                }
                continue;
            }

            if ($tipoAp === 'DTC') {
                $out['creditos'] += $monto;
                continue;
            }

            if ($tipoAp === 'APA') {
                $out['adelantos'] += $monto;
                continue;
            }

            if (in_array($tipoAp, self::INTERCOMPANY, true)) {
                $out['intercompany'] += $monto;
                continue;
            }

            if ($tipoAp === 'RIP' || $tipoAp === 'RIV' || $tipoAp === 'IVA' || preg_match('/^V\d+$/', $tipoAp) === 1) {
                $out['retencion_iva'] += $monto;
                continue;
            }
            if ($tipoAp === 'RGP' || $tipoAp === 'GAN' || preg_match('/^G\d+$/', $tipoAp) === 1) {
                $out['retencion_gan'] += $monto;
                continue;
            }
            if ($tipoAp === 'RTP' || $tipoAp === 'SIR' || preg_match('/^T\d+$/', $tipoAp) === 1) {
                $out['retencion_ibr'] += $monto;
                continue;
            }
            if ($tipoAp === 'RSP' || $tipoAp === 'RSU' || $tipoAp === 'SUSS' || preg_match('/^S\d+$/', $tipoAp) === 1) {
                $out['retencion_suss'] += $monto;
                continue;
            }

            if (in_array($tipoAp, self::MEDIOS_EFECTIVO, true)) {
                $out['efectivo'] += $monto;
                continue;
            }

            if (in_array($tipoAp, self::MEDIOS_TARJETA, true)) {
                $out['tarjeta'] += $monto;
                continue;
            }

            if (in_array($tipoAp, self::MEDIOS_TRANSFERENCIA, true) || $tipoAp === 'IBP') {
                $out['transferencia'] += $monto;
                if ($bancoNom !== '' && $bancoNom !== '00000000') {
                    $out['bancos'][$bancoNom] = $bancoNom;
                }
                continue;
            }

            // Factura de compra: solo con nro interno (compra del bridge / comprobante_proveedor).
            // No alcanza con que el tipo empiece con F: FMP sin interno es el fondo Mercado Pago.
            $nroInterno = (int) ($axp->axp_nro_interno ?? 0);
            if ($nroInterno > 0 && ! in_array($tipoAp, self::MEDIOS_TRANSFERENCIA, true)
                && ! in_array($tipoAp, self::MEDIOS_TARJETA, true)) {
                if ($nro !== '' && $nro !== '0') {
                    $etiqueta = trim($tipoAp.' '.$nro);
                    $out['comprobantes'][$etiqueta] = $etiqueta;
                    $out['comprobantes_refs'][$etiqueta] = [
                        'tipo' => $tipoAp,
                        'numero' => preg_replace('/\D+/', '', $nro) ?: $nro,
                        'letra' => strtoupper(trim((string) ($axp->axp_letra_comp ?? 'A'))) ?: 'A',
                        'sucursal' => (int) ($axp->axp_sucursal ?? 0),
                        'nro_interno' => $nroInterno,
                        'etiqueta' => $etiqueta,
                    ];
                }
                continue;
            }

            // Resto de claves tctes / varios
            if ($bancoCod !== '' && $bancoCod !== '00000000' && isset($tesmae[$bancoCod])) {
                $out['transferencia'] += $monto;
                $out['bancos'][$bancoNom] = $bancoNom;
            } else {
                $out['varios'] += $monto;
            }
        }

        foreach ([
            'efectivo', 'transferencia', 'tarjeta', 'ch_propios', 'ch_terceros', 'doc_propios', 'doc_terceros',
            'creditos', 'adelantos', 'varios', 'intercompany',
            'retencion_iva', 'retencion_gan', 'retencion_ibr', 'retencion_suss',
        ] as $k) {
            $out[$k] = round($out[$k], 2);
        }
        $out['comprobantes'] = array_values($out['comprobantes']);
        $out['comprobantes_refs'] = array_values($out['comprobantes_refs']);
        $out['fecha_cheque'] = implode(' | ', array_values($out['fechas_cheque']));
        unset($out['fechas_cheque']);
        $out['ch_prop_emi'] = array_values($out['ch_prop_emi']);
        $out['ch_terc_ent'] = array_values($out['ch_terc_ent']);
        $out['doc_prop_emit'] = array_values($out['doc_prop_emit']);
        $out['doc_terc_entr'] = array_values($out['doc_terc_entr']);

        return $out;
    }

    /**
     * @param  array<string, mixed>  $desglose
     */
    private static function resolverTipoMedio(array $desglose): string
    {
        if (abs((float) ($desglose['ch_propios'] ?? 0)) >= 0.005
            || abs((float) ($desglose['ch_terceros'] ?? 0)) >= 0.005) {
            return 'CHQ';
        }
        if (abs((float) ($desglose['tarjeta'] ?? 0)) >= 0.005
            && abs((float) ($desglose['transferencia'] ?? 0)) < 0.005
            && abs((float) ($desglose['efectivo'] ?? 0)) < 0.005) {
            return 'TC';
        }
        if (abs((float) ($desglose['efectivo'] ?? 0)) >= 0.005
            && abs((float) ($desglose['transferencia'] ?? 0)) < 0.005) {
            return 'EFE';
        }

        return 'TRF';
    }

    /**
     * Cuenta de caja marcada en el ABM como tarjeta (tilde es_tarjeta).
     */
    public static function lineaCajaEsTarjeta(object $linea): bool
    {
        $raw = $linea->es_tarjeta ?? false;
        if (is_bool($raw)) {
            return $raw;
        }
        if (is_numeric($raw)) {
            return (int) $raw === 1;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }
}
