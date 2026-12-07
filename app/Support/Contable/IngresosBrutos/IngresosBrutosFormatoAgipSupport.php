<?php

declare(strict_types=1);

namespace App\Support\Contable\IngresosBrutos;

/**
 * Archivo e-ARCIBA (AGIP), diseño vigente desde el período 01/2022.
 *
 * Documento técnico de importación de retenciones/percepciones: 23 campos, 226 caracteres.
 * Campo 1 = tipo de operación (1 retención / 2 percepción): van en el mismo TXT.
 * Notas de crédito: diseño aparte, 119 caracteres (el C las escribía en credito.dat).
 *
 * Contraste con p-ingbruto.c (opción ARCIBA):
 * - El C ya emitía los campos 22 y 23 en blanco y el separador LF. Se mantiene.
 * - Situación IB: el C la pisaba con 4. En compras además dejaba el número de
 *   inscripción, y AGIP exige 00000000000 cuando la situación es 4. Acá van
 *   situación 4 y ceros: el armado no trae la situación real del padrón.
 * - Situación IVA: p-ingbruto.c ARCIBA ventas mapea clim_cond_iva (0→1, 1→2,
 *   4/6→3, 5→1, resto→4). No inferir solo por letra del comprobante: letra B
 *   de no categorizado debe ir 3, no 4.
 * - Campo 21: AGIP pide que sea igual a la retención/percepción practicada.
 *   El C grababa base × alícuota, que puede diferir por redondeo.
 * - Código de norma 029: es el default del C cuando codarciba no tiene fila.
 *   AGIP admite alícuota 0 en los códigos 028 y 029.
 * - Percepción: AGIP solo acepta tipo de comprobante 01 (factura) o 09 (otro).
 *   Una nota de débito sale como 09. La nota de crédito va al otro archivo.
 * - Retención AGG/Ferli: tipo 03 (OP) y letra en blanco.
 * - Retención Bierzo (retibmov): como p-ingbruto.c, una línea por factura
 *   aplicada (tipo 01 + letra + sucursal + nro + fecha_comp + nro certificado).
 */
final class IngresosBrutosFormatoAgipSupport
{
    /** Fallback de p-ingbruto.c cuando no hay código en codarciba. */
    public const CODIGO_NORMA = '029';

    public const EOL = "\n";

    public const LARGO_OPERACION = 226;

    public const LARGO_NOTA_CREDITO = 119;

    /**
     * @param  list<array<string, mixed>>  $registros  cada fila puede traer es_retencion (bool)
     * @return array{principal: string, notas_credito: string, cantidad_nc: int}
     */
    public static function generar(array $registros, bool $esRetencionDefault = false): array
    {
        $principal = '';
        $notas = '';
        $cantidadNc = 0;

        foreach ($registros as $reg) {
            $esRetencion = array_key_exists('es_retencion', $reg)
                ? (bool) $reg['es_retencion']
                : $esRetencionDefault;
            if (self::esNotaCredito($reg)) {
                $notas .= self::formatearNotaCredito($reg, $esRetencion);
                $cantidadNc++;
                continue;
            }
            $principal .= self::formatearOperacion($reg, $esRetencion);
        }

        return [
            'principal' => $principal,
            'notas_credito' => $notas,
            'cantidad_nc' => $cantidadNc,
        ];
    }

    /**
     * @param  bool|null  $esRetencion  null = archivo mixto retenciones+percepciones (e-ARCIBA)
     */
    public static function nombreArchivo(
        string $cuitAgente,
        string $periodoYm,
        ?bool $esRetencion = null,
        bool $notaCredito = false,
    ): string {
        $cuit = IngresosBrutosFormatoArbaSupport::normalizarCuit($cuitAgente);
        if ($notaCredito) {
            $que = 'notas-credito';
        } elseif ($esRetencion === null) {
            $que = 'retenciones-percepciones';
        } else {
            $que = $esRetencion ? 'retenciones' : 'percepciones';
        }

        return sprintf('AGIP-%s-%s-%s.txt', $cuit, preg_replace('/\D/', '', $periodoYm) ?: date('Ym'), $que);
    }

    /**
     * @param  array<string, mixed>  $reg
     */
    public static function formatearOperacion(array $reg, bool $esRetencion): string
    {
        // Bierzo / p-ingbruto.c: retención ARCIBA por factura aplicada (01+letra+suc+nro).
        // AGG/Ferli sin ese detalle: OP (03, letra en blanco, nro = certificado).
        $porFactura = $esRetencion && ! empty($reg['retencion_por_factura']);
        if ($esRetencion && $porFactura) {
            $tipoComp = (string) ($reg['tipo_comp_agip'] ?? '01');
            if ($tipoComp === '') {
                $tipoComp = '01';
            }
            $letra = self::letra((string) ($reg['letra'] ?? 'A'));
            $sucursal = (int) ($reg['sucursal'] ?? 0);
            $nro = (int) ($reg['nro_comp'] ?? 0);
        } elseif ($esRetencion) {
            $tipoComp = '03';
            $letra = ' ';
            $sucursal = 0;
            $nro = (int) ($reg['nro_cert'] ?? $reg['nro_comp'] ?? 0);
        } else {
            $tipoComp = self::tipoComprobantePercepcion((string) ($reg['tipo_documento'] ?? 'F'));
            $letra = self::letra((string) ($reg['letra'] ?? ' '));
            $sucursal = (int) ($reg['sucursal'] ?? 0);
            $nro = (int) ($reg['nro_comp'] ?? 0);
        }

        $fechaRet = self::fecha((string) ($reg['fecha_retencion'] ?? $reg['fecha_comp'] ?? ''));
        $fechaComp = self::fecha((string) ($reg['fecha_comp'] ?? $reg['fecha_retencion'] ?? ''));
        $base = abs((float) ($reg['base_calculo'] ?? 0));
        $importeIva = abs((float) ($reg['importe_iva'] ?? 0));
        // p-ingbruto.c: primer importe = sujeto + IVA (+ otros). Letra B: IVA=0 y total=sujeto.
        if ($letra === 'B') {
            $importeIva = 0.0;
            $importeCbte = $base;
        } else {
            $suma = round($base + $importeIva, 2);
            $explicit = array_key_exists('importe_comprobante', $reg)
                ? abs((float) $reg['importe_comprobante'])
                : 0.0;
            // Si el registro trae un total mayor (otros impuestos), se respeta; si no, sujeto+IVA.
            $importeCbte = ($explicit > $suma + 0.009) ? $explicit : $suma;
        }
        $practicada = abs((float) ($reg['importe'] ?? 0));
        $certificado = $esRetencion
            ? self::texto((string) (int) ($reg['nro_cert'] ?? 0), 16)
            : str_repeat(' ', 16);

        $linea = ($esRetencion ? '1' : '2')
            .self::CODIGO_NORMA
            .$fechaRet
            .$tipoComp
            .$letra
            .sprintf('%04d%04d%08d', 0, $sucursal, $nro)
            .$fechaComp
            .self::monto16($importeCbte)
            .$certificado
            .'3'
            .IngresosBrutosFormatoArbaSupport::normalizarCuit((string) ($reg['nro_documento'] ?? ''))
            .'4'
            .str_repeat('0', 11)
            .self::situacionIva($reg, $letra, $esRetencion)
            .self::texto((string) ($reg['razon_social'] ?? ''), 30)
            .self::monto16(0)
            .self::monto16($importeIva)
            .self::monto16($base)
            .self::alicuota5((float) ($reg['alicuota'] ?? 0))
            .self::monto16($practicada)
            .self::monto16($practicada)
            .' '
            .str_repeat(' ', 10);

        return $linea.self::EOL;
    }

    /**
     * Tipo de comprobante AGIP para retención abierta por factura (tcomp Anita).
     * FAB/FAC/FAS → 01; ND → 02; resto factura 01 (p-ingbruto usa tcomp_tipo_comp).
     */
    public static function tipoComprobanteRetencionDesdeAnita(string $tipoCompAnita): string
    {
        $t = strtoupper(trim($tipoCompAnita));
        if (str_starts_with($t, 'ND')) {
            return '02';
        }

        return '01';
    }

    /**
     * Situación IVA e-ARCIBA en retenciones (compras): PROM_* / SICORE proveedor.
     * Monotributo → 4 (distinto a percepciones, donde el C pone 1).
     */
    public static function situacionIvaRetencionDesdeSicore(int $codCondicionSicore): string
    {
        return match ($codCondicionSicore) {
            2 => '2',
            10 => '3',
            3 => '4',
            default => '1',
        };
    }

    /**
     * @param  array<string, mixed>  $reg
     */
    public static function formatearNotaCredito(array $reg, bool $esRetencion): string
    {
        $sucursal = (int) ($reg['sucursal'] ?? 0);
        $nro = (int) ($reg['nro_comp'] ?? $reg['nro_cert'] ?? 0);
        $fechaNcIso = substr((string) ($reg['fecha_retencion'] ?? $reg['fecha_comp'] ?? ''), 0, 10);
        $fechaOrigenIso = substr((string) ($reg['origen_fecha'] ?? ''), 0, 10);
        $sucursalOrigen = (int) ($reg['origen_sucursal'] ?? 0);
        $nroOrigen = (int) ($reg['origen_nro'] ?? 0);
        if ($sucursalOrigen <= 0) {
            $sucursalOrigen = $sucursal;
        }
        if ($nroOrigen <= 0) {
            $nroOrigen = $nro;
        }
        if ($fechaOrigenIso === '') {
            $fechaOrigenIso = $fechaNcIso;
        }
        // e-ARCIBA rechaza la nota si su fecha es anterior a la factura percibida.
        if ($fechaNcIso !== '' && $fechaOrigenIso !== '' && $fechaNcIso < $fechaOrigenIso) {
            $fechaNcIso = $fechaOrigenIso;
        }
        $fecha = self::fecha($fechaNcIso);
        $fechaOrigen = self::fecha($fechaOrigenIso);
        $base = abs((float) ($reg['base_calculo'] ?? 0));
        $practicada = abs((float) ($reg['importe'] ?? 0));
        $letra = $esRetencion ? ' ' : self::letra((string) ($reg['letra'] ?? ' '));
        $tipoOrigen = $esRetencion ? '03' : '01';

        $linea = ($esRetencion ? '1' : '2')
            .sprintf('%04d%08d', $sucursal, $nro)
            .$fecha
            .self::monto16($base)
            .str_repeat('0', 16)
            .$tipoOrigen
            .$letra
            .sprintf('%04d%04d%08d', 0, $sucursalOrigen, $nroOrigen)
            .IngresosBrutosFormatoArbaSupport::normalizarCuit((string) ($reg['nro_documento'] ?? ''))
            .self::CODIGO_NORMA
            .$fechaOrigen
            .self::monto16($practicada)
            .self::alicuota5((float) ($reg['alicuota'] ?? 0));

        return $linea.self::EOL;
    }

    /**
     * @param  array<string, mixed>  $reg
     */
    public static function esNotaCredito(array $reg): bool
    {
        if ((float) ($reg['importe'] ?? 0) < -0.001) {
            return true;
        }

        return strtoupper(substr((string) ($reg['tipo_documento'] ?? ''), 0, 1)) === 'C';
    }

    private static function tipoComprobantePercepcion(string $tipoDocumento): string
    {
        return strtoupper(substr($tipoDocumento, 0, 1)) === 'F' ? '01' : '09';
    }

    private static function letra(string $letra): string
    {
        $letra = strtoupper(substr(trim($letra), 0, 1));

        return $letra !== '' ? $letra : ' ';
    }

    /**
     * Situación frente al IVA (AGIP). Mismo criterio en todos los entornos:
     * código del registro (clim_cond_iva / condición ERP). Fallback: letra A/M → 1,
     * resto → 4; retenciones con letra en blanco → 1.
     *
     * @param  array<string, mixed>  $reg
     */
    private static function situacionIva(array $reg, string $letra, bool $esRetencion): string
    {
        $desdeReg = trim((string) ($reg['situacion_iva'] ?? ''));
        if ($desdeReg !== '' && preg_match('/^[1-4]$/', $desdeReg) === 1) {
            return $desdeReg;
        }

        if ($esRetencion && $letra === ' ') {
            return '1';
        }

        return in_array($letra, ['A', 'M'], true) ? '1' : '4';
    }

    /**
     * Anita clim_cond_iva → situación IVA e-ARCIBA (p-ingbruto.c ventas).
     * 0 Inscripto→1, 1 No Inscripto→2, 4 Exento / 6 No Categorizado→3,
     * 5 Monotributo→1, resto (CF / No responsable)→4.
     */
    public static function situacionIvaDesdeCondAnita(string $condIvaAnita): string
    {
        $cond = trim($condIvaAnita);
        if ($cond === '') {
            // Sin dato: el formateo cae al fallback por letra (AGG/Ferli).
            return '';
        }

        return match ($cond) {
            '0' => '1',
            '1' => '2',
            '4', '6' => '3',
            '5' => '1',
            default => '4',
        };
    }

    /**
     * Condición IVA ERP (codigoexterno AFIP / nombre) → situación AGIP.
     */
    public static function situacionIvaDesdeCondicionErp(?object $condicion): string
    {
        if ($condicion === null) {
            return '';
        }
        $nombre = mb_strtolower(trim((string) ($condicion->nombre ?? '')));
        $ext = trim((string) ($condicion->codigoexterno ?? ''));

        if (str_contains($nombre, 'inscripto') && ! str_contains($nombre, 'no')) {
            return '1';
        }
        if (str_contains($nombre, 'no inscripto') || $ext === '2') {
            return '2';
        }
        if (str_contains($nombre, 'exent') || str_contains($nombre, 'no categoriz')) {
            return '3';
        }
        if (str_contains($nombre, 'monotrib')) {
            // En ventas ARCIBA el C informa monotributo como 1 (igual que RI).
            return '1';
        }

        return '4';
    }

    private static function fecha(string $iso): string
    {
        $formateada = IngresosBrutosFormatoArbaSupport::fechaArba($iso);

        return strlen($formateada) === 10 ? $formateada : str_repeat(' ', 10);
    }

    private static function monto16(float $valor): string
    {
        $texto = number_format(abs($valor), 2, ',', '');
        [$entero, $decimales] = explode(',', $texto);

        return str_pad($entero, 13, '0', STR_PAD_LEFT).','.$decimales;
    }

    private static function alicuota5(float $valor): string
    {
        $texto = number_format(abs($valor), 2, ',', '');
        [$entero, $decimales] = explode(',', $texto);

        return str_pad(substr($entero, -2), 2, '0', STR_PAD_LEFT).','.$decimales;
    }

    private static function texto(string $valor, int $largo): string
    {
        $plano = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
        if (! is_string($plano) || $plano === '') {
            $plano = $valor;
        }
        $plano = preg_replace('/[^\x20-\x7E]/', ' ', $plano) ?? '';
        $plano = substr($plano, 0, $largo);

        return str_pad($plano, $largo, ' ', STR_PAD_RIGHT);
    }
}
