<?php

namespace App\Support\Contable\LibroIvaDigital;

/**
 * Validaciones del Libro IVA Digital al grabar comprobantes, tesorería y asientos (etapa 2).
 * Funciones puras: reciben los datos ya leídos y devuelven items con tipo, código y mensaje.
 */
final class LibroIvaValidacionGrabacionSupport
{
    private const CODIGO_POR_TASA = [
        '0' => '0003',
        '10.5' => '0004',
        '21' => '0005',
        '27' => '0006',
        '5' => '0008',
        '2.5' => '0009',
    ];

    private const CAMPO_POR_TIPO = [
        'P' => 'percepciones_iva',
        'B' => 'percepciones_iibb',
        'M' => 'percepciones_municipales',
        'S' => 'otros_tributos',
        'A' => 'otros_tributos',
        'V' => 'otros_tributos',
        'T' => 'impuestos_internos',
        'E' => 'operaciones_exentas',
        'N' => 'no_integra_neto',
    ];

    /**
     * Arma el registro que entiende LibroIvaDigitalBorradorAlertasSupport::validarComprobantes.
     *
     * @param  list<array{concepto_id: int, monto: float}>  $lineas
     * @param  array<int, array{tipo: string, tasa: ?float}>  $conceptos
     * @param  array{punto_venta?: mixed, numero_comprobante?: mixed, proveedor?: string, total: float}  $cabecera
     * @return array<string, mixed>
     */
    public static function registro(array $lineas, array $conceptos, array $cabecera): array
    {
        $alicuotas = [];
        $cab = [
            'punto_venta' => $cabecera['punto_venta'] ?? 0,
            'numero_comprobante' => $cabecera['numero_comprobante'] ?? 0,
            'nombre_vendedor' => (string) ($cabecera['proveedor'] ?? ''),
            'importe_total' => (float) $cabecera['total'],
        ];
        foreach (self::CAMPO_POR_TIPO as $campo) {
            $cab[$campo] = 0.0;
        }
        foreach ($lineas as $linea) {
            $concepto = $conceptos[(int) $linea['concepto_id']] ?? null;
            if ($concepto === null) {
                continue;
            }
            $tipo = strtoupper((string) $concepto['tipo']);
            $monto = (float) $linea['monto'];
            if ($tipo === 'G' || $tipo === 'I' || $tipo === 'IM') {
                $codigo = self::codigoTasa($concepto['tasa'] ?? ($tipo === 'IM' ? 21.0 : null));
                $alicuotas[$codigo] ??= ['alicuota_iva' => $codigo, 'neto_gravado' => 0.0, 'impuesto_liquidado' => 0.0];
                $alicuotas[$codigo][$tipo === 'G' ? 'neto_gravado' : 'impuesto_liquidado'] += $monto;

                continue;
            }
            if (isset(self::CAMPO_POR_TIPO[$tipo])) {
                $cab[self::CAMPO_POR_TIPO[$tipo]] += $monto;
            }
        }
        foreach ($alicuotas as &$a) {
            $a['neto_gravado'] = round($a['neto_gravado'], 2);
            $a['impuesto_liquidado'] = round($a['impuesto_liquidado'], 2);
        }
        unset($a);

        return [
            'comprobante_id' => 0,
            'cabecera' => $cab,
            'alicuotas' => array_values($alicuotas),
        ];
    }

    public static function ivaTotal(array $registro): float
    {
        $iva = 0.0;
        foreach ($registro['alicuotas'] ?? [] as $a) {
            $iva += (float) ($a['impuesto_liquidado'] ?? 0);
        }

        return round($iva, 2);
    }

    /**
     * V04 con signo: los descuentos y renglones negativos restan. Hasta el tope es Alerta, más es Error.
     *
     * @return list<array<string, mixed>>
     */
    public static function v04(array $registro, float $tope, string $referencia): array
    {
        $suma = 0.0;
        foreach ($registro['alicuotas'] ?? [] as $a) {
            $suma += (float) ($a['neto_gravado'] ?? 0) + (float) ($a['impuesto_liquidado'] ?? 0);
        }
        $cab = $registro['cabecera'] ?? [];
        foreach (array_unique(array_values(self::CAMPO_POR_TIPO)) as $campo) {
            $suma += (float) ($cab[$campo] ?? 0);
        }
        $diferencia = round((float) ($cab['importe_total'] ?? 0) - $suma, 2);
        if (abs($diferencia) <= 0.01) {
            return [];
        }

        // ARCA rechaza el comprobante aunque la diferencia sea de centavos: V04 es siempre Error.
        return [self::item(
            LibroIvaDigitalBorradorAlertasSupport::ERROR,
            'V04',
            $referencia,
            'El total no es la suma de los componentes (diferencia '.self::numero($diferencia).').'
        )];
    }

    /**
     * V07: percepción de IVA sin IVA.
     *
     * @return list<array<string, mixed>>
     */
    public static function v07(array $registro, string $referencia): array
    {
        $perc = abs((float) ($registro['cabecera']['percepciones_iva'] ?? 0));
        if ($perc <= 0.005 || abs(self::ivaTotal($registro)) > 0.005) {
            return [];
        }

        return [self::item(LibroIvaDigitalBorradorAlertasSupport::ERROR, 'V07', $referencia, 'Percepción de IVA de '.self::numero($perc).' sin IVA en el comprobante.')];
    }

    /**
     * V15: reverso de IVA, percepción o retención sin comprobante de origen. Es reverso un comprobante
     * interno (letra X o serie de reversos 99000000) con esos impuestos; el origen sale de la leyenda
     * "Reverso contable de CP#id" que ponen los reversos generados por el sistema.
     *
     * @param  list<string>  $tiposConceptos  tipoconcepto de los renglones con importe
     * @return list<array<string, mixed>>
     */
    public static function v15(string $letra, mixed $numero, ?string $leyenda, array $tiposConceptos, bool $origenExiste, string $referencia): array
    {
        $interno = strtoupper(trim($letra)) === 'X' || (int) $numero >= 99000000;
        $conImpuestos = array_intersect(array_map('strtoupper', $tiposConceptos), ['I', 'P', 'B', 'V']) !== [];
        if (! $interno || ! $conImpuestos || $origenExiste) {
            return [];
        }

        return [self::item(LibroIvaDigitalBorradorAlertasSupport::ERROR, 'V15', $referencia,
            'Reverso de IVA, percepción o retención sin comprobante de origen. Generalo desde el comprobante original (Reverso contable) para que quede vinculado.')];
    }

    public static function origenReverso(?string $leyenda): ?int
    {
        return preg_match('/Reverso contable de CP#(\d+)/i', (string) $leyenda, $m) ? (int) $m[1] : null;
    }

    /**
     * V01: sin CUIT o CUIT inválido, en comprobantes nacionales (letras A, B, C y M).
     *
     * @return list<array<string, mixed>>
     */
    public static function v01(?string $cuit, string $letra, string $referencia): array
    {
        if (! in_array(strtoupper(trim($letra)), ['A', 'B', 'C', 'M'], true)) {
            return [];
        }
        $digitos = preg_replace('/\D/', '', (string) $cuit) ?? '';
        if (self::cuitValido($digitos)) {
            return [];
        }

        return [self::item(LibroIvaDigitalBorradorAlertasSupport::ERROR, 'V01', $referencia, $digitos === '' ? 'El proveedor no tiene CUIT.' : "CUIT {$digitos} inválido.")];
    }

    public static function cuitValido(string $cuit): bool
    {
        if (! preg_match('/^\d{11}$/', $cuit)) {
            return false;
        }
        $pesos = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;
        for ($i = 0; $i < 10; $i++) {
            $suma += (int) $cuit[$i] * $pesos[$i];
        }
        $dv = 11 - ($suma % 11);
        $dv = $dv === 11 ? 0 : ($dv === 10 ? 9 : $dv);

        return $dv === (int) $cuit[10];
    }

    /**
     * V06: el movimiento de tesorería toca cuentas de IVA o percepción y no trae comprobante.
     *
     * @param  list<string>  $codigosMovimiento  códigos de cuenta (sin guiones) de las líneas del asiento
     * @param  list<string>  $cuentasIva
     * @return list<array<string, mixed>>
     */
    public static function v06(array $codigosMovimiento, array $cuentasIva, int $cantidadComprobantes, string $referencia): array
    {
        if ($cantidadComprobantes > 0) {
            return [];
        }
        $tocadas = array_values(array_unique(array_intersect($codigosMovimiento, $cuentasIva)));
        if ($tocadas === []) {
            return [];
        }

        return [self::item(
            LibroIvaDigitalBorradorAlertasSupport::ERROR,
            'V06',
            $referencia,
            'El movimiento usa cuentas de IVA o percepción ('.implode(', ', array_map([self::class, 'codigoConGuion'], $tocadas)).') sin datos del comprobante. '
            .'Cargá la factura en la solapa de comprobantes (CUIT, tipo, número, neto y alícuota).'
        )];
    }

    /**
     * V08: asiento manual en cuentas de IVA. Se exceptúan los de liquidación de IVA.
     *
     * @param  list<string>  $codigosAsiento
     * @param  list<string>  $cuentasIva
     * @param  list<string>  $leyendas  observación de cabecera y de los renglones
     * @return list<array<string, mixed>>
     */
    public static function v08(array $codigosAsiento, array $cuentasIva, bool $marcadoLiquidacion, array $leyendas, string $referencia): array
    {
        $tocadas = array_values(array_unique(array_intersect($codigosAsiento, $cuentasIva)));
        if ($tocadas === [] || $marcadoLiquidacion || LibroIvaLiquidacionSupport::algunaConLeyenda($leyendas)) {
            return [];
        }

        return [self::item(
            LibroIvaDigitalBorradorAlertasSupport::ERROR,
            'V08',
            $referencia,
            'Asiento manual en cuentas de IVA ('.implode(', ', array_map([self::class, 'codigoConGuion'], $tocadas)).'). '
            .'El IVA tiene que entrar con los datos del comprobante: cargalo desde Compras o Tesorería. '
            .'Si es un asiento de liquidación de IVA, tildá "Asiento de liquidación de IVA".'
        )];
    }

    /**
     * Neto que V09 compara con el mínimo. Es el importe de las líneas del asiento
     * cuya cuenta lleva IVA, o cuya cuenta pertenece al concepto que lleva IVA.
     * No es el total de caja: una OP grande puede incluir una comisión chica.
     *
     * @param  list<array{codigo?: string, conceptogasto_id?: int|null, monto?: float|int|string}>  $lineas
     * @param  list<string>  $codigosCuentaLlevaIva
     */
    public static function importeGastoV09(array $lineas, array $codigosCuentaLlevaIva, int $conceptoGastoId, bool $conceptoLlevaIva): float
    {
        $cuentas = [];
        foreach ($codigosCuentaLlevaIva as $codigo) {
            $normalizado = self::normalizarCodigo((string) $codigo);
            if ($normalizado !== '') {
                $cuentas[$normalizado] = true;
            }
        }

        $importe = 0.0;
        foreach ($lineas as $linea) {
            $codigo = self::normalizarCodigo((string) ($linea['codigo'] ?? ''));
            $porCuenta = $codigo !== '' && isset($cuentas[$codigo]);
            $porConcepto = $conceptoLlevaIva
                && $conceptoGastoId > 0
                && (int) ($linea['conceptogasto_id'] ?? 0) === $conceptoGastoId;
            if ($porCuenta || $porConcepto) {
                $importe += abs((float) ($linea['monto'] ?? 0));
            }
        }

        return $importe;
    }

    /**
     * V09: concepto o cuenta que lleva IVA, cargado sin IVA (o con otra alícuota).
     *
     * @param  list<array{nombre: string, alicuota_esperada: ?float, importe_minimo: ?float}>  $reglas  reglas que aplican al movimiento
     * @param  list<float>  $tasasConIva  alícuotas con IVA cargado en el movimiento
     * @return list<array<string, mixed>>
     */
    public static function v09(array $reglas, float $importe, float $minimoEmpresa, array $tasasConIva, string $referencia): array
    {
        $items = [];
        foreach ($reglas as $regla) {
            $minimo = $regla['importe_minimo'] ?? null;
            $minimo = $minimo === null ? $minimoEmpresa : (float) $minimo;
            if (abs($importe) < $minimo) {
                continue;
            }
            $esperada = $regla['alicuota_esperada'];
            if ($tasasConIva === []) {
                $items[] = self::item(LibroIvaDigitalBorradorAlertasSupport::ALERTA, 'V09', $referencia,
                    "{$regla['nombre']} lleva IVA".($esperada !== null ? ' ('.self::tasaTexto($esperada).'%)' : '').' y el movimiento no tiene IVA. '
                    .'Si corresponde (exento, exterior, devengamiento o lo carga otra área), justificalo al aprobar la alerta en el Libro IVA.');
            } elseif ($esperada !== null && ! in_array(round($esperada, 2), array_map(fn ($t) => round((float) $t, 2), $tasasConIva), true)) {
                $items[] = self::item(LibroIvaDigitalBorradorAlertasSupport::ALERTA, 'V09', $referencia,
                    "{$regla['nombre']} lleva IVA al ".self::tasaTexto($esperada).'% y se cargó al '.implode('% / ', array_map([self::class, 'tasaTexto'], $tasasConIva)).'%.');
            }
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    public static function item(string $tipo, string $codigo, string $referencia, string $mensaje): array
    {
        return ['tipo' => $tipo, 'codigo' => $codigo, 'referencia' => $referencia, 'mensaje' => $mensaje];
    }

    public static function texto(array $item): string
    {
        $ref = trim((string) ($item['referencia'] ?? ''));

        return ($item['codigo'] ?? '').($ref !== '' ? ' '.$ref : '').': '.($item['mensaje'] ?? '');
    }

    public static function codigoTasa(?float $tasa): string
    {
        if ($tasa === null) {
            return '';
        }
        $clave = rtrim(rtrim(number_format($tasa, 2, '.', ''), '0'), '.');

        return self::CODIGO_POR_TASA[$clave] ?? '';
    }

    public static function normalizarCodigo(?string $codigo): string
    {
        return str_replace('-', '', trim((string) $codigo));
    }

    public static function codigoConGuion(string $codigo): string
    {
        return strlen($codigo) === 9 ? substr($codigo, 0, 6).'-'.substr($codigo, 6) : $codigo;
    }

    private static function tasaTexto(float $tasa): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($tasa, 2, '.', ''), '0'), '.'));
    }

    private static function numero(float $n): string
    {
        return number_format($n, 2, ',', '.');
    }
}
