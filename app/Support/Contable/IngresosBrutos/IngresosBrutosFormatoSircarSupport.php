<?php

declare(strict_types=1);

namespace App\Support\Contable\IngresosBrutos;

/**
 * DDJJ SIRCAR diseño de registro N° 1 (COMARB), jurisdicción Salta 917.
 *
 * Percepciones (11 campos, separados por coma, LF):
 *   renglón, tipo comprobante, letra, número (punto de venta + número, 12),
 *   CUIT, fecha dd/mm/aaaa, monto sujeto, alícuota, monto percibido,
 *   régimen, jurisdicción.
 *
 * El régimen 005 es la tabla que graba p-ingbruto.c para SALTA (`_tabla = 5`).
 * Una nota de crédito va con tipo 102 y montos negativos, igual que el C.
 */
final class IngresosBrutosFormatoSircarSupport
{
    public const EOL = "\n";

    public const JURISDICCION_SALTA = '917';

    /** Tabla de régimen Salta en p-ingbruto.c. */
    public const REGIMEN_SALTA = '005';

    /**
     * @param  list<array<string, mixed>>  $registros
     */
    public static function generarPercepciones(array $registros, string $regimen = self::REGIMEN_SALTA): string
    {
        $out = '';
        $renglon = 0;
        foreach ($registros as $reg) {
            $importe = (float) ($reg['importe'] ?? 0);
            if (abs($importe) < 0.001) {
                continue;
            }
            $out .= self::formatearPercepcion($reg, ++$renglon, $regimen);
        }

        return $out;
    }

    /**
     * La base de la DDJJ es la base imponible de la percepción (venta_impuesto),
     * no el total del comprobante. Si el registro la trae, reemplaza la base de pantalla.
     *
     * @param  list<array<string, mixed>>  $registros
     * @return list<array<string, mixed>>
     */
    public static function aplicarBaseSujeto(array $registros): array
    {
        foreach ($registros as $i => $reg) {
            $sujeto = (float) ($reg['base_sujeto'] ?? 0);
            if (abs($sujeto) < 0.001) {
                continue;
            }
            $importe = (float) ($reg['importe'] ?? 0);
            $signo = $importe < -0.001 ? -1.0 : 1.0;
            $registros[$i]['base_calculo'] = round(abs($sujeto) * $signo, 2);
        }

        return $registros;
    }

    /**
     * @param  array<string, mixed>  $reg
     */
    public static function formatearPercepcion(array $reg, int $renglon, string $regimen = self::REGIMEN_SALTA): string
    {
        $importe = round((float) ($reg['importe'] ?? 0), 2);
        $signo = $importe < -0.001 ? -1.0 : 1.0;
        $base = round(abs((float) ($reg['base_calculo'] ?? 0)) * $signo, 2);
        $sucursal = (int) ($reg['sucursal'] ?? 0);
        $numero = (int) ($reg['nro_comp'] ?? 0);
        $letra = strtoupper(substr(trim((string) ($reg['letra'] ?? 'A')).'A', 0, 1));

        return $renglon
            .','.self::tipoComprobantePercepcion((string) ($reg['tipo_documento'] ?? 'F'))
            .','.$letra
            .','.sprintf('%04d%08d', $sucursal, $numero)
            .','.IngresosBrutosFormatoArbaSupport::normalizarCuit((string) ($reg['nro_documento'] ?? ''))
            .','.self::fecha((string) ($reg['fecha_retencion'] ?? ''))
            .','.self::numero($base)
            .','.self::numero(abs((float) ($reg['alicuota'] ?? 0)))
            .','.self::numero($importe)
            .','.self::codigo3($regimen)
            .','.self::JURISDICCION_SALTA
            .self::EOL;
    }

    /**
     * Diseño 1 de retenciones: origen 1 (software propio), tipo 1 retención / 2 anulación.
     *
     * @param  list<array<string, mixed>>  $registros
     */
    public static function generarRetenciones(array $registros, string $regimen = self::REGIMEN_SALTA): string
    {
        $out = '';
        $renglon = 0;
        foreach ($registros as $reg) {
            $importe = (float) ($reg['importe'] ?? 0);
            if (abs($importe) < 0.001) {
                continue;
            }
            $out .= self::formatearRetencion($reg, ++$renglon, $regimen);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $reg
     */
    public static function formatearRetencion(array $reg, int $renglon, string $regimen = self::REGIMEN_SALTA): string
    {
        $importe = round((float) ($reg['importe'] ?? 0), 2);
        $signo = $importe < -0.001 ? -1.0 : 1.0;
        $base = round(abs((float) ($reg['base_calculo'] ?? 0)) * $signo, 2);
        $numero = (int) ($reg['nro_cert'] ?? 0);
        if ($numero <= 0) {
            $numero = (int) ($reg['nro_comp'] ?? 0);
        }
        $tipo = $importe < -0.001 ? 2 : 1;

        return $renglon
            .',1'
            .','.$tipo
            .','.sprintf('%012d', $numero)
            .','.IngresosBrutosFormatoArbaSupport::normalizarCuit((string) ($reg['nro_documento'] ?? ''))
            .','.self::fecha((string) ($reg['fecha_retencion'] ?? ''))
            .','.self::numero($base)
            .','.self::numero(abs((float) ($reg['alicuota'] ?? 0)))
            .','.self::numero($importe)
            .','.self::codigo3($regimen)
            .','.self::JURISDICCION_SALTA
            .self::EOL;
    }

    public static function nombreArchivo(string $periodo, bool $retencion): string
    {
        $periodo = preg_replace('/\D/', '', $periodo) ?? '';
        $clase = $retencion ? 'retenciones' : 'percepciones';

        return 'sircar-917-'.$clase.($periodo !== '' ? '-'.$periodo : '').'.txt';
    }

    /**
     * Diseño 1 de percepciones: 1 factura, 2 ND, 102 NC, 5 FCE, 6 NDE, 106 NCE.
     */
    public static function tipoComprobantePercepcion(string $tipoDocumento): int
    {
        return match (strtoupper(substr(trim($tipoDocumento), 0, 1))) {
            'D', '2' => 2,
            'C', '3' => 102,
            'E' => 5,
            'H' => 6,
            'I' => 106,
            default => 1,
        };
    }

    public static function fecha(string $iso): string
    {
        $iso = substr($iso, 0, 10);
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m)) {
            return $iso;
        }

        return $m[3].'/'.$m[2].'/'.$m[1];
    }

    public static function numero(float $valor): string
    {
        return number_format($valor, 2, '.', '');
    }

    public static function codigo3(string $codigo): string
    {
        $digitos = preg_replace('/\D/', '', $codigo) ?? '';

        return str_pad(substr($digitos, 0, 3), 3, '0', STR_PAD_LEFT);
    }
}
