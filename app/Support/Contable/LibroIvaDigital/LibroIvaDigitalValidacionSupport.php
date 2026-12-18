<?php

namespace App\Support\Contable\LibroIvaDigital;

/**
 * Validaciones RG 4597 / diseño de registros ARCA, previas a exportar.
 *
 * @see https://www.arca.gob.ar/iva/documentos/Libro-IVA-Digital-Especificaciones.pdf
 * @see https://www.arca.gob.ar/iva/documentos/libro-iva-digital-diseno-registros.pdf
 */
final class LibroIvaDigitalValidacionSupport
{
    private const MAX_AVISOS = 20;

    /** @var list<string> */
    private const ALICUOTAS_VALIDAS = ['0003', '0004', '0005', '0006', '0008', '0009'];

    /** @var list<string> */
    private const CODIGOS_OPERACION = [' ', '0', 'A', 'C', 'D', 'E', 'N', 'T', 'X', 'Z'];

    /** @var list<string> */
    private const TIPOS_PV_CERO = ['033', '099', '331', '332'];

    /**
     * @param  array<string, mixed>  $resultado
     * @return list<string>
     */
    public static function validar(array $resultado): array
    {
        $avisos = [];

        self::validarLongitudes($resultado, $avisos);
        self::validarVentasCbteYAlicuotas($resultado, $avisos);
        self::validarComprasCbte($resultado, $avisos);
        self::validarTotalesIvaSimple($resultado, $avisos);
        self::validarActividades($resultado, $avisos);

        return $avisos;
    }

    /**
     * @param  list<string>  $avisos
     */
    private static function validarLongitudes(array $resultado, array &$avisos): void
    {
        $muestras = [
            ['ventas.ventas_cbte', 266, 'VENTAS_CBTE'],
            ['ventas.ventas_alicuotas', 62, 'VENTAS_ALICUOTAS'],
            ['ventas.ventas_turiva_cbte', 281, 'VENTAS_TURIVA_CBTE'],
            ['ventas.ventas_turiva_alicuotas', 62, 'VENTAS_TURIVA_ALICUOTAS'],
            ['compras.compras_cbte', 325, 'COMPRAS_CBTE'],
            ['compras.compras_alicuotas', 84, 'COMPRAS_ALICUOTAS'],
            ['anulados.ventas', 44, 'VENTAS_ANULADOS'],
            ['anulados.compras', 44, 'COMPRAS_ANULADOS'],
            ['importaciones.importacion_bienes_alicuotas', 50, 'IMPORT_BIENES_ALIC'],
            ['importaciones.importacion_servicios', 211, 'IMPORT_SERVICIOS'],
        ];

        foreach ($muestras as [$path, $len, $label]) {
            $contenido = (string) data_get($resultado, $path, '');
            if ($contenido === '') {
                continue;
            }
            foreach (self::lineas($contenido) as $i => $linea) {
                if (strlen($linea) !== $len) {
                    $avisos[] = "Registro {$label} línea ".($i + 1).": longitud {$len} esperada, obtuvo ".strlen($linea).'.';
                    break;
                }
            }
        }
    }

    /**
     * @param  list<string>  $avisos
     */
    private static function validarVentasCbteYAlicuotas(array $resultado, array &$avisos): void
    {
        $cbteTxt = (string) data_get($resultado, 'ventas.ventas_cbte', '');
        $alicTxt = (string) data_get($resultado, 'ventas.ventas_alicuotas', '');
        $cbteCount = (int) ($resultado['ventas']['resumen']['comprobantes'] ?? 0);
        $alicCount = (int) ($resultado['ventas']['resumen']['alicuotas'] ?? 0);

        if ($cbteCount === 0 && ($resultado['compras']['resumen']['comprobantes'] ?? 0) === 0) {
            $avisos[] = 'Sin movimientos de ventas ni compras en el período (verifique «Con/Sin movimientos» en ARCA).';
        }
        if ($cbteTxt === '') {
            return;
        }

        $alicuotasPorClave = [];
        foreach (self::lineas($alicTxt) as $i => $linea) {
            if (strlen($linea) < 62) {
                continue;
            }
            $clave = self::claveAlicuotaVentas($linea);
            $alicuotasPorClave[$clave][] = [
                'linea' => $i + 1,
                'neto' => LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 28, 15)),
                'codigo' => substr($linea, 43, 4),
                'iva' => LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 47, 15)),
            ];
        }

        $pesTipoCambioMal = 0;
        $cantAlicCero = 0;
        $desbalance = 0;
        $alicFueraTabla = 0;
        $sinMatchAlic = 0;
        $ejemplos = [];

        foreach (self::lineas($cbteTxt) as $i => $linea) {
            if (count($avisos) >= self::MAX_AVISOS) {
                break;
            }
            if (strlen($linea) < 266) {
                continue;
            }

            $nroLinea = $i + 1;
            $tipo = substr($linea, 8, 3);
            $pv = (int) substr($linea, 11, 5);
            $nro = ltrim(substr($linea, 16, 20), '0');
            $hasta = ltrim(substr($linea, 36, 20), '0');
            $moneda = rtrim(substr($linea, 228, 3));
            $tipoCambio = LibroIvaDigitalFormatoSupport::parseTipoCambio10(substr($linea, 231, 10));
            $cantAlic = (int) substr($linea, 241, 1);
            $codOp = substr($linea, 242, 1);
            $total = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 108, 15));
            $noIntegra = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 123, 15));
            $percNocat = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 138, 15));
            $exentas = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 153, 15));
            $percNac = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 168, 15));
            $iibb = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 183, 15));
            $mun = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 198, 15));
            $internos = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 213, 15));
            $otros = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 243, 15));

            if ($moneda === 'PES' && abs($tipoCambio - 1.0) > 0.000001) {
                $pesTipoCambioMal++;
                if ($pesTipoCambioMal === 1) {
                    $ejemplos[] = "VENTAS_CBTE línea {$nroLinea}: moneda PES con tipo de cambio {$tipoCambio} (ARCA exige 1).";
                }
            }
            if ($moneda !== 'PES' && $moneda !== '' && abs($tipoCambio - 1.0) < 0.000001) {
                self::agregar($avisos, "VENTAS_CBTE línea {$nroLinea}: moneda {$moneda} con tipo de cambio 1 (debe ser la cotización de la operación).");
            }

            $esTipoC = in_array($tipo, LibroIvaDigitalVentasAlicuotaSupport::TIPOS_SIN_ALICUOTA, true);
            if (! $esTipoC && $cantAlic < 1) {
                $cantAlicCero++;
                if ($cantAlicCero === 1) {
                    $ejemplos[] = "VENTAS_CBTE línea {$nroLinea}: cantidad de alícuotas menor a 1 (tipo {$tipo}).";
                }
            }

            if (! in_array($codOp, self::CODIGOS_OPERACION, true)) {
                self::agregar($avisos, "VENTAS_CBTE línea {$nroLinea}: código de operación '{$codOp}' no está en la tabla ARCA.");
            }

            if (! in_array($tipo, self::TIPOS_PV_CERO, true) && ($pv < 1 || $pv > 9997)) {
                self::agregar($avisos, "VENTAS_CBTE línea {$nroLinea}: punto de venta {$pv} fuera de 00001-09997.");
            }

            $codDoc = substr($linea, 56, 2);
            $nroDoc = ltrim(substr($linea, 58, 20), '0');
            if ($nroDoc === '' && $codDoc !== '99') {
                self::agregar(
                    $avisos,
                    "VENTAS_CBTE línea {$nroLinea}: nro. de documento 0 solo es válido con código 99 (tiene {$codDoc}).",
                );
            }

            $nroInt = (int) ($nro === '' ? '0' : $nro);
            $hastaInt = (int) ($hasta === '' ? '0' : $hasta);
            if ($hastaInt < $nroInt) {
                self::agregar($avisos, "VENTAS_CBTE línea {$nroLinea}: número hasta menor que número desde.");
            }

            $clave = $tipo.'|'.substr($linea, 11, 5).'|'.substr($linea, 16, 20);
            $filasAlic = $alicuotasPorClave[$clave] ?? [];
            if (count($filasAlic) !== $cantAlic) {
                $sinMatchAlic++;
                if ($sinMatchAlic === 1) {
                    $ejemplos[] = "VENTAS_CBTE línea {$nroLinea}: declara {$cantAlic} alícuota(s) y el archivo de alícuotas tiene ".count($filasAlic).'.';
                }
            }

            $netoIva = 0.0;
            foreach ($filasAlic as $fila) {
                if (! in_array($fila['codigo'], self::ALICUOTAS_VALIDAS, true)) {
                    $alicFueraTabla++;
                }
                $netoIva += $fila['neto'] + $fila['iva'];
                if (abs($fila['neto']) + 0.009 < abs($fila['iva']) && $fila['codigo'] !== '0003') {
                    self::agregar($avisos, "VENTAS_ALICUOTAS línea {$fila['linea']}: IVA mayor que neto gravado.");
                }
            }

            $suma = $noIntegra + $percNocat + $exentas + $percNac + $iibb + $mun + $internos + $otros + $netoIva;
            if (abs($suma - $total) > 0.05) {
                $desbalance++;
                if ($desbalance === 1) {
                    $ejemplos[] = sprintf(
                        'VENTAS_CBTE línea %d: total %.2f distinto de la suma de componentes %.2f.',
                        $nroLinea,
                        $total,
                        $suma,
                    );
                }
            }
        }

        if ($pesTipoCambioMal > 0) {
            self::agregar($avisos, $ejemplos[0].($pesTipoCambioMal > 1 ? " Hay {$pesTipoCambioMal} registros." : ''));
        }
        if ($cantAlicCero > 0) {
            foreach ($ejemplos as $ej) {
                if (str_contains($ej, 'alícuotas menor')) {
                    self::agregar($avisos, $ej.($cantAlicCero > 1 ? " Hay {$cantAlicCero} registros." : ''));
                    break;
                }
            }
        }
        if ($sinMatchAlic > 0) {
            foreach ($ejemplos as $ej) {
                if (str_contains($ej, 'archivo de alícuotas')) {
                    self::agregar($avisos, $ej.($sinMatchAlic > 1 ? " Hay {$sinMatchAlic} registros." : ''));
                    break;
                }
            }
        }
        if ($alicFueraTabla > 0) {
            self::agregar($avisos, "Hay {$alicFueraTabla} alícuota(s) con código fuera de la tabla ARCA (0003/0004/0005/0006/0008/0009).");
        }
        if ($desbalance > 0) {
            foreach ($ejemplos as $ej) {
                if (str_contains($ej, 'suma de componentes')) {
                    self::agregar($avisos, $ej.($desbalance > 1 ? " Hay {$desbalance} registros." : ''));
                    break;
                }
            }
        }

        $alicResumen = $alicCount;
        $cbteConAlic = (int) ($resultado['ventas']['resumen']['comprobantes_con_alicuotas'] ?? 0);
        if ($cbteConAlic > 0 && $alicResumen === 0
            && trim((string) data_get($resultado, 'ventas.ventas_turiva_alicuotas', '')) === '') {
            $avisos[] = 'Hay comprobantes de venta con IVA discriminado pero el archivo de alícuotas está vacío.';
        }

        $turiva = (int) data_get($resultado, 'ventas.resumen.comprobantes_turiva', 0);
        if ($turiva > 0) {
            self::agregar(
                $avisos,
                "Hay {$turiva} comprobante(s) TurIVA (tipos 195/196/197) en LIBRO_IVA_DIGITAL_VENTAS_TurIVA_*.txt: en el Portal hay que tildar «Incluido en el Régimen TurIVA» e importarlos en la solapa Ventas por TURIVA, no en ventas ordinarias.",
            );
        }
    }

    /**
     * @param  list<string>  $avisos
     */
    private static function validarComprasCbte(array $resultado, array &$avisos): void
    {
        $cbteTxt = (string) data_get($resultado, 'compras.compras_cbte', '');
        if ($cbteTxt === '') {
            return;
        }

        $alicTxt = (string) data_get($resultado, 'compras.compras_alicuotas', '');
        $alicuotasPorClave = [];
        foreach (self::lineas($alicTxt) as $i => $linea) {
            if (strlen($linea) < 84) {
                continue;
            }
            // Tipo+PV+nro no alcanza: dos proveedores pueden repetir el mismo número.
            // El diseño ARCA incluye doc/CUIT del vendedor en COMPRAS_ALICUOTAS.
            $clave = substr($linea, 0, 3).'|'.substr($linea, 3, 5).'|'.substr($linea, 8, 20)
                .'|'.substr($linea, 28, 2).'|'.substr($linea, 30, 20);
            $alicuotasPorClave[$clave][] = [
                'linea' => $i + 1,
                'neto' => LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 50, 15)),
                'codigo' => substr($linea, 65, 4),
                'iva' => LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 69, 15)),
            ];
        }

        $pesTipoCambioMal = 0;
        $primera = null;
        $desbalance = 0;
        $alicMal = 0;
        $cuitLargo = 0;
        $ejDesbalance = null;
        $ejAlic = null;
        foreach (self::lineas($cbteTxt) as $i => $linea) {
            if (strlen($linea) < 238) {
                continue;
            }
            $moneda = rtrim(substr($linea, 224, 3));
            $tipoCambio = LibroIvaDigitalFormatoSupport::parseTipoCambio10(substr($linea, 227, 10));
            $tipo = substr($linea, 8, 3);
            $cantAlic = (int) substr($linea, 237, 1);
            $esSinAlicuota = in_array($tipo, LibroIvaDigitalComprasAlicuotaSupport::TIPOS_SIN_ALICUOTA, true);
            $esDespacho066 = LibroIvaDigitalMapeosSupport::esTipoDespachoImportacion($tipo);
            $codDoc = substr($linea, 52, 2);
            $nroDoc = ltrim(substr($linea, 54, 20), '0');
            if ($nroDoc === '' && $codDoc !== '99' && ! $esDespacho066) {
                self::agregar(
                    $avisos,
                    'COMPRAS_CBTE línea '.($i + 1).": nro. de documento 0 solo es válido con código 99 (tiene {$codDoc}).",
                );
            }
            if ($codDoc === '99') {
                self::agregar(
                    $avisos,
                    'COMPRAS_CBTE línea '.($i + 1).': el Portal exige código documento 80 (CUIT) del vendedor; no informar 99.',
                );
            }
            if ($codDoc === '80' && strlen($nroDoc) > 11) {
                $cuitLargo++;
            }

            if ($moneda === 'PES' && abs($tipoCambio - 1.0) > 0.000001) {
                $pesTipoCambioMal++;
                $primera ??= $i + 1;
            }
            if ($esSinAlicuota && $cantAlic !== 0) {
                self::agregar($avisos, 'COMPRAS_CBTE línea '.($i + 1).": comprobante B/C debe informar cantidad de alícuotas 0 (tiene {$cantAlic}).");
            }
            if (! $esSinAlicuota && $cantAlic < 1) {
                self::agregar($avisos, 'COMPRAS_CBTE línea '.($i + 1).": tipo {$tipo} debe informar alícuotas IVA (tiene {$cantAlic}).");
            }

            $clave = $tipo.'|'.substr($linea, 11, 5).'|'.substr($linea, 16, 20)
                .'|'.substr($linea, 52, 2).'|'.substr($linea, 54, 20);
            $filasAlic = $alicuotasPorClave[$clave] ?? [];
            $neto = 0.0;
            $iva = 0.0;
            foreach ($filasAlic as $fila) {
                $neto += $fila['neto'];
                $iva += $fila['iva'];
                $tasa = match ($fila['codigo']) {
                    '0004' => 10.5,
                    '0005' => 21.0,
                    '0006' => 27.0,
                    '0008' => 5.0,
                    '0009' => 2.5,
                    default => 0.0,
                };
                if ($tasa > 0 && abs(round($fila['neto'] * $tasa / 100, 2) - $fila['iva']) > 0.05) {
                    $alicMal++;
                    $ejAlic ??= sprintf(
                        'COMPRAS_ALICUOTAS línea %d: IVA no es el %s%% del neto gravado.',
                        $fila['linea'],
                        rtrim(rtrim(number_format($tasa, 1, '.', ''), '0'), '.'),
                    );
                }
            }
            $total = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 104, 15));
            $suma = $neto + $iva
                + LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 119, 15))
                + LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 134, 15))
                + LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 149, 15))
                + LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 164, 15))
                + LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 179, 15))
                + LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 194, 15))
                + LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 209, 15))
                + LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 254, 15));
            $otros = LibroIvaDigitalFormatoSupport::parseImporte15(substr($linea, 254, 15));
            if ($otros < -0.001) {
                self::agregar(
                    $avisos,
                    'COMPRAS_CBTE línea '.($i + 1).': Otros tributos no puede ser negativo.',
                );
            }
            // Tipo 066: neto/IVA van en IMPORTACION_BIENES_ALICUOTA, no en COMPRAS_ALICUOTAS.
            if (! $esDespacho066 && abs($suma - $total) > 0.05) {
                $desbalance++;
                $ejDesbalance ??= sprintf(
                    'COMPRAS_CBTE línea %d: total %.2f distinto de la suma de componentes %.2f.',
                    $i + 1,
                    $total,
                    $suma,
                );
            }
        }
        if ($desbalance > 0 && $ejDesbalance !== null) {
            self::agregar($avisos, $ejDesbalance.($desbalance > 1 ? " Hay {$desbalance} registros." : ''));
        }
        if ($alicMal > 0 && $ejAlic !== null) {
            self::agregar($avisos, $ejAlic.($alicMal > 1 ? " Hay {$alicMal} alícuotas." : ''));
        }
        if ($cuitLargo > 0) {
            self::agregar($avisos, "Hay {$cuitLargo} CUIT(s) de vendedor con más de 11 dígitos (tipo documento 80).");
        }
        $omitidos = (int) data_get($resultado, 'compras.resumen.omitidos_sin_cuit', 0);
        if ($omitidos > 0) {
            self::agregar(
                $avisos,
                "Se omitieron {$omitidos} compra(s) sin CUIT de vendedor (ARCA exige código 80). Ver tabla «Compras omitidas» e INFORME_COMPRAS_OMITIDOS.csv en el ZIP.",
            );
        }
        $omitidosInformante = (int) data_get($resultado, 'compras.resumen.omitidos_cuit_informante', 0);
        if ($omitidosInformante > 0) {
            self::agregar(
                $avisos,
                "Se omitieron {$omitidosInformante} compra(s) con CUIT de vendedor igual al informante. Ver tabla «Compras omitidas» e INFORME_COMPRAS_OMITIDOS.csv en el ZIP.",
            );
        }
        $desviadosServicios = (int) data_get($resultado, 'compras.resumen.desviados_importacion_servicios', 0);
        if ($desviadosServicios > 0) {
            self::agregar(
                $avisos,
                "Se desviaron {$desviadosServicios} compra(s) con CUIT país (extranjero) a IMPORTACION_SERVICIOS_CREDITO_FISCAL.txt; el Portal rechaza ese CUIT en COMPRAS_CBTE. Ver «Compras omitidas» e INFORME_COMPRAS_OMITIDOS.csv.",
            );
        }
        $desviadosBienes = (int) data_get($resultado, 'compras.resumen.desviados_importacion_bienes', 0);
        if ($desviadosBienes > 0) {
            self::agregar(
                $avisos,
                "Se desviaron {$desviadosBienes} despacho(s) de importación (tipos marcados en el ABM) a tipo 066 / IMPORTACION_BIENES_ALICUOTA.txt.",
            );
        }
        $desviadosFacturaImportacion = (int) data_get($resultado, 'compras.resumen.desviados_factura_importacion', 0);
        if ($desviadosFacturaImportacion > 0) {
            self::agregar(
                $avisos,
                "Se apartaron {$desviadosFacturaImportacion} factura(s) del exterior (tipos marcados en el ABM): ARCA no las informa en COMPRAS_CBTE. La importación de bienes va en el despacho 066. Ver «Compras omitidas».",
            );
        }
        $omitidosSinDespacho = (int) data_get($resultado, 'compras.resumen.omitidos_sin_despacho', 0);
        if ($omitidosSinDespacho > 0) {
            self::agregar(
                $avisos,
                "Se omitieron {$omitidosSinDespacho} despacho(s) sin número de despacho (completar leyenda o lote.numerodespacho). Ver «Compras omitidas».",
            );
        }
        if ($pesTipoCambioMal > 0) {
            self::agregar(
                $avisos,
                "COMPRAS_CBTE línea {$primera}: moneda PES con tipo de cambio distinto de 1."
                .($pesTipoCambioMal > 1 ? " Hay {$pesTipoCambioMal} registros." : ''),
            );
        }
    }

    /**
     * @param  list<string>  $avisos
     */
    private static function validarTotalesIvaSimple(array $resultado, array &$avisos): void
    {
        $totalIvaVentas = (float) ($resultado['ventas']['resumen']['total_iva'] ?? 0);
        // El Libro suma FA+NC en valor absoluto; IVA Simple parte NC a restitución.
        $totalIvaSimple = (float) ($resultado['iva_simple']['resumen']['total_iva_debito'] ?? 0)
            + (float) ($resultado['iva_simple']['resumen']['total_iva_restitucion_debito'] ?? 0);
        if ($totalIvaSimple <= 0) {
            $totalIvaSimple = (float) ($resultado['iva_simple']['resumen']['total_iva_debito'] ?? 0)
                + (float) collect($resultado['iva_simple']['detalle_restitucion_debito'] ?? [])->sum('iva');
        }

        if ($totalIvaVentas > 0 && $totalIvaSimple > 0) {
            $diff = abs($totalIvaVentas - $totalIvaSimple);
            if ($diff > max(1.0, $totalIvaVentas * 0.02)) {
                $avisos[] = sprintf(
                    'IVA débito ventas (%.2f) difiere del CSV IVA Simple (%.2f) en más del 2%%.',
                    $totalIvaVentas,
                    $totalIvaSimple,
                );
            }
        }

        $exentoApuestas = 0.0;
        foreach ($resultado['iva_simple']['resumen_por_actividad'] ?? [] as $actividad) {
            $codigo = preg_replace('/\D+/', '', (string) ($actividad['actividad_codigo'] ?? ''));
            if ($codigo === LibroIvaDigitalVentasFslAnitaArmadoSupport::ACTIVIDAD_APUESTAS_CODIGO) {
                $exentoApuestas += (float) ($actividad['exento'] ?? 0);
            }
        }
        $exentoVentas = (float) ($resultado['ventas']['resumen']['total_exento'] ?? 0);
        $exentoIvaSimple = (float) collect($resultado['iva_simple']['resumen_por_actividad'] ?? [])
            ->sum('exento');
        if ($exentoVentas > 1 && abs($exentoVentas - $exentoIvaSimple) > max(1.0, $exentoVentas * 0.02)) {
            $avisos[] = sprintf(
                'Exento/no gravado del Libro IVA Digital (%.2f) difiere del IVA Simple tipo 3 (%.2f). Deben coincidir (RG 5705).',
                $exentoVentas,
                $exentoIvaSimple,
            );
        }
        $fbiFsl = (int) ($resultado['ventas']['resumen']['ventas_fbi_fsl'] ?? 0);
        if ($exentoApuestas > 1 && $fbiFsl === 0) {
            $avisos[] = sprintf(
                'IVA Simple tiene $%s exento en actividad 920009 (apuestas) pero el Libro IVA Digital no incluye comprobantes FBI/FSL. En ARCA no hay código de actividad: buscar Factura B tipo 006 del PV de máquinas (no «venta global diaria»).',
                number_format($exentoApuestas, 2, ',', '.'),
            );
        } elseif ($exentoApuestas > $exentoVentas + 1) {
            $avisos[] = sprintf(
                'IVA Simple apuestas 920009 ($%s exento) supera las operaciones exentas del VENTAS_CBTE ($%s). Las FSL deben ir al libro como Factura B 006, no solo a IVA Simple.',
                number_format($exentoApuestas, 2, ',', '.'),
                number_format($exentoVentas, 2, ',', '.'),
            );
        }

        $totalIvaCompras = (float) ($resultado['compras']['resumen']['total_iva'] ?? 0);
        $totalIvaCredito = (float) ($resultado['iva_simple']['resumen']['total_iva_credito'] ?? 0)
            + (float) ($resultado['iva_simple']['resumen']['total_iva_restitucion_credito'] ?? 0);
        $renglonesCredito = (int) ($resultado['iva_simple']['resumen']['renglones_credito'] ?? 0)
            + (int) ($resultado['iva_simple']['resumen']['renglones_restitucion_credito'] ?? 0);
        if ($totalIvaCompras > 1 && $renglonesCredito === 0) {
            $avisos[] = 'Hay IVA en compras del período pero IVA Simple crédito fiscal quedó vacío. Verifique «Priorizar compras Anita» y conceptos G/I.';
        } elseif ($totalIvaCompras > 0 && $totalIvaCredito > 0) {
            $diffCredito = abs($totalIvaCompras - $totalIvaCredito);
            if ($diffCredito > max(1.0, $totalIvaCompras * 0.02)) {
                $avisos[] = sprintf(
                    'IVA crédito compras (%.2f) difiere del CSV IVA Simple (%.2f) en más del 2%%.',
                    $totalIvaCompras,
                    $totalIvaCredito,
                );
            }
        }
    }

    /**
     * @param  list<string>  $avisos
     */
    private static function validarActividades(array $resultado, array &$avisos): void
    {
        $sinActividad = (int) ($resultado['iva_simple']['resumen']['sin_actividad_arca'] ?? 0);
        if ($sinActividad > 0) {
            $avisos[] = "Hay {$sinActividad} agrupación(es) IVA Simple sin código de actividad ARCA (000000). Revise PV y ventas.";
        }
    }

    /**
     * @param  list<string>  $avisos
     */
    private static function agregar(array &$avisos, string $mensaje): void
    {
        if (count($avisos) >= self::MAX_AVISOS) {
            return;
        }
        $avisos[] = $mensaje;
    }

    /**
     * @return list<string>
     */
    private static function lineas(string $contenido): array
    {
        $contenido = rtrim($contenido, "\r\n");
        if ($contenido === '') {
            return [];
        }

        return preg_split('/\r\n|\n|\r/', $contenido) ?: [];
    }

    private static function claveAlicuotaVentas(string $linea): string
    {
        return substr($linea, 0, 3).'|'.substr($linea, 3, 5).'|'.substr($linea, 8, 20);
    }
}
