<?php

declare(strict_types=1);

namespace App\Support\Contable\IngresosBrutos;

/**
 * Archivo ASCII Rentas Río Negro (Anita p-ingbruto, aplicativo RIONEGRO = 3).
 *
 * Opción «Ret. Compras»: una línea CSV por retención, terminador LF.
 * Anita (fprintf):
 *   %5d,1,1,%012ld,%11.11s,%10.10s,%12.2lf,%5.2lf,%12.2lf,050,916\n
 *
 * Campos: renglón, tipo registro 1, tipo operación 1, nro. retención,
 * CUIT sujeto, fecha dd/mm/yyyy, base, alícuota, importe (base×alícuota/100
 * redondeado como rdn del C), régimen 050, jurisdicción AFIP 916.
 */
final class IngresosBrutosFormatoRioNegroSupport
{
    public const EOL = "\n";

    /** Código de régimen fijo del aplicativo Rentas RN. */
    public const CODIGO_REGIMEN = '050';

    /** Jurisdicción AFIP Río Negro. */
    public const JURISDICCION = '916';

    /**
     * @param  list<array<string, mixed>>  $registros
     */
    public static function generarArchivo(array $registros): string
    {
        $out = '';
        $renglon = 0;
        foreach (self::analizarDevoluciones($registros)['registros'] as $reg) {
            // Devoluciones / créditos: el C usa ABS() y las sumaría como retención.
            // No se informan acá. Si el certificado está en el mismo período, el
            // importe ya quedó descontado en analizarDevoluciones().
            if ((float) ($reg['importe'] ?? 0) < -0.001) {
                continue;
            }
            $out .= self::formatearLineaRetencion($reg, ++$renglon);
        }

        return $out;
    }

    /**
     * Rentas Río Negro no tiene renglón de crédito. Una devolución del mismo
     * certificado y el mismo período se resta de esa retención (si queda en
     * cero, la línea no va al TXT). Así la suma del detalle coincide con el
     * neto de la pantalla, que es el monto de la cabecera de la DDJJ.
     *
     * Un crédito cuyo certificado no está en el período no se descuenta de
     * otra retención: queda en `sin_certificado_c` para avisar.
     *
     * @param  list<array<string, mixed>>  $registros
     * @return array{
     *     registros: list<array<string, mixed>>,
     *     descontado_c: int,
     *     sin_certificado_c: int,
     *     certificados: list<int>
     * }
     */
    public static function analizarDevoluciones(array $registros): array
    {
        $creditoPorCert = [];
        foreach ($registros as $reg) {
            $importe = (float) ($reg['importe'] ?? 0);
            if ($importe >= -0.001) {
                continue;
            }
            $clave = self::claveCertificado($reg);
            $centavos = IngresosBrutosNeteoCalculoSupport::centavos(abs($importe));
            if ($clave === null || $centavos <= 0) {
                continue;
            }
            $creditoPorCert[$clave] = ($creditoPorCert[$clave] ?? 0) + $centavos;
        }

        $out = [];
        $descontado = 0;
        $certs = [];
        foreach ($registros as $reg) {
            $importe = (float) ($reg['importe'] ?? 0);
            if ($importe < -0.001) {
                continue;
            }
            $clave = self::claveCertificado($reg);
            $credito = $clave !== null ? (int) ($creditoPorCert[$clave] ?? 0) : 0;
            if ($credito <= 0) {
                $out[] = $reg;

                continue;
            }

            $importeC = IngresosBrutosNeteoCalculoSupport::centavos($importe);
            $tomo = min($credito, $importeC);
            $creditoPorCert[$clave] -= $tomo;
            $descontado += $tomo;
            $nro = (int) ($reg['nro_cert'] ?? 0);
            if ($nro > 0 && ! in_array($nro, $certs, true)) {
                $certs[] = $nro;
            }
            $restante = $importeC - $tomo;
            if ($restante <= 0) {
                continue;
            }

            $ali = IngresosBrutosNeteoCalculoSupport::alicuotaCentesimas((float) ($reg['alicuota'] ?? 0));
            $reg['importe'] = IngresosBrutosNeteoCalculoSupport::pesos($restante);
            if ($ali > 0) {
                $reg['base_calculo'] = IngresosBrutosNeteoCalculoSupport::pesos(
                    IngresosBrutosNeteoCalculoSupport::baseCentavos($restante, $ali)
                );
            }
            $out[] = $reg;
        }

        $sinCertificado = 0;
        foreach ($registros as $reg) {
            if ((float) ($reg['importe'] ?? 0) >= -0.001) {
                continue;
            }
            $clave = self::claveCertificado($reg);
            $centavos = IngresosBrutosNeteoCalculoSupport::centavos(abs((float) $reg['importe']));
            if ($clave === null) {
                $sinCertificado += $centavos;

                continue;
            }
            $sinCertificado += (int) ($creditoPorCert[$clave] ?? 0);
            $creditoPorCert[$clave] = 0;
        }

        return [
            'registros' => $out,
            'descontado_c' => $descontado,
            'sin_certificado_c' => $sinCertificado,
            'certificados' => $certs,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $registros
     */
    public static function avisoDevoluciones(array $registros): ?string
    {
        $res = self::analizarDevoluciones($registros);
        $partes = [];
        if ($res['descontado_c'] > 0) {
            $monto = number_format(IngresosBrutosNeteoCalculoSupport::pesos($res['descontado_c']), 2, ',', '.');
            $certs = implode(', ', $res['certificados']);
            $partes[] = 'Rentas Río Negro no acepta el crédito en el archivo de detalle. '
                .'La devolución del certificado '.$certs.' ($'.$monto.') se descuenta de esa retención: el TXT no la incluye. '
                .'El monto de la cabecera de la declaración jurada es el total de esta pantalla.';
        }
        if ($res['sin_certificado_c'] > 0) {
            $monto = number_format(IngresosBrutosNeteoCalculoSupport::pesos($res['sin_certificado_c']), 2, ',', '.');
            $partes[] = 'Quedó una devolución de $'.$monto.' cuyo certificado no está en este período. '
                .'Ese crédito no entra en el TXT y la cabecera no va a coincidir con el detalle.';
        }

        return $partes === [] ? null : implode(' ', $partes);
    }

    /**
     * @param  array<string, mixed>  $reg
     */
    private static function claveCertificado(array $reg): ?string
    {
        $nro = (int) ($reg['nro_cert'] ?? 0);
        $digits = preg_replace('/\D/', '', (string) ($reg['nro_documento'] ?? '')) ?? '';
        if ($nro <= 0 || $digits === '') {
            return null;
        }

        return $digits.'|'.$nro;
    }

    /**
     * @param  array<string, mixed>  $reg
     */
    public static function formatearLineaRetencion(array $reg, int $renglon): string
    {
        $nroRet = (int) ($reg['nro_cert'] ?? $reg['nro_comp'] ?? 0);
        $cuit = IngresosBrutosFormatoArbaSupport::normalizarCuit((string) ($reg['nro_documento'] ?? ''));
        $fecha = IngresosBrutosFormatoArbaSupport::fechaArba((string) ($reg['fecha_retencion'] ?? ''));
        $base = abs((float) ($reg['base_calculo'] ?? 0));
        $alicuota = (float) ($reg['alicuota'] ?? 0);
        // Anita: ABS(rdn(monto * alicuota / 100)).
        $importe = self::redondearAnita($base * $alicuota / 100.0);

        return sprintf(
            '%5d,1,1,%012d,%11s,%10s,%12.2f,%5.2f,%12.2f,%s,%s',
            max(1, $renglon),
            $nroRet,
            $cuit,
            $fecha,
            $base,
            $alicuota,
            $importe,
            self::CODIGO_REGIMEN,
            self::JURISDICCION,
        ).self::EOL;
    }

    public static function nombreArchivo(string $cuitAgente, string $periodoYm): string
    {
        $cuit = IngresosBrutosFormatoArbaSupport::normalizarCuit($cuitAgente);
        $periodo = preg_replace('/\D/', '', $periodoYm) ?: date('Ym');

        // Nombre comentado en el C Crown: R{cuit}_{YYYY}{MM}{nn}.txt (nn = presentación).
        return sprintf('R%s_%s01.txt', $cuit, $periodo);
    }

    /**
     * Equivalente práctico de rdn() Anita: redondeo a 2 decimales (half-up).
     */
    public static function redondearAnita(float $valor): float
    {
        return round(abs($valor), 2);
    }
}
