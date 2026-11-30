<?php

declare(strict_types=1);

namespace App\Services\Configuracion;

use App\Support\Configuracion\ParametroSistemaSupport;
use App\Support\Configuracion\Sircip\SircipComprobanteSupport;
use App\Support\Configuracion\Sircip\SircipVigenciaSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * DDJJ mensual de SIRCIP (guía operativa COMARB): un TXT separado por comas con una línea por
 * registro de venta_sircip del período, dentro de un ZIP. Solo lee la base; escribe únicamente el archivo.
 *
 * Campos (17): CUIT cliente, CRC, fecha, régimen (1), tipo de registro, código de operación
 * exceptuada (0), jurisdicción, tipo de comprobante, letra, punto de venta, número, monto sujeto,
 * alícuota, monto percibido, comprobante original (NC), CRC devolución (vacío), ABM (A).
 */
final class SircipDdjjService
{
    private const REGIMEN = 1;

    private const OPERACION_EXCEPTUADA = 0;

    private const ABM = 'A';

    /**
     * @return array{
     *   periodo: string,
     *   empresa_id: int,
     *   lineas: list<string>,
     *   registros: int,
     *   monto_sujeto: float,
     *   monto_percibido: float,
     *   por_tipo: array<int, array{registros: int, percibido: float}>,
     *   errores: list<string>,
     *   advertencias: list<string>
     * }
     */
    public function generar(int $empresaId, string $periodo): array
    {
        if (! preg_match('/^\d{6}$/', $periodo)) {
            throw new RuntimeException('El período tiene que ser aaaamm.');
        }
        $desde = Carbon::createFromFormat('Ymd', $periodo.'01')->startOfMonth();
        $hasta = (clone $desde)->endOfMonth();
        $ncNegativa = ParametroSistemaSupport::boolean(ParametroSistemaSupport::CLAVE_SIRCIP_DDJJ_NC_NEGATIVA, true);

        $salida = [
            'periodo' => $periodo,
            'empresa_id' => $empresaId,
            'lineas' => [],
            'registros' => 0,
            'monto_sujeto' => 0.0,
            'monto_percibido' => 0.0,
            'por_tipo' => [],
            'errores' => [],
            'advertencias' => [],
        ];

        $filas = DB::table('venta_sircip as s')
            ->join('venta as v', 'v.id', '=', 's.venta_id')
            ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
            ->where('pv.empresa_id', $empresaId)
            ->whereBetween('v.fecha', [$desde->toDateString().' 00:00:00', $hasta->toDateString().' 23:59:59'])
            ->orderBy('v.fecha')->orderBy('v.id')->orderBy('s.id')
            ->get([
                's.id as sircip_id', 's.tipo_registro', 's.jurisdiccion', 's.crc', 's.alicuota', 's.base', 's.importe',
                's.comprobante_original', 'v.id as venta_id', 'v.fecha', 'v.codigo', 'v.codigo_afip', 'v.numerocomprobante',
                'v.nroinscripcion', 'pv.codigo as pv_codigo',
            ]);

        foreach ($filas as $f) {
            $etiqueta = (string) $f->codigo;
            $codigoAfip = (int) $f->codigo_afip;
            $tipoDj = SircipComprobanteSupport::tipoDj($codigoAfip);
            $letra = SircipComprobanteSupport::letra($codigoAfip);
            if ($tipoDj === null || $letra === null) {
                $salida['errores'][] = $etiqueta.': código de comprobante ARCA '.$codigoAfip.' sin equivalencia SIRCIP.';

                continue;
            }
            $cuit = preg_replace('/\D+/', '', (string) $f->nroinscripcion) ?? '';
            if (strlen($cuit) !== 11) {
                $salida['errores'][] = $etiqueta.': el CUIT del cliente («'.$f->nroinscripcion.'») no tiene 11 dígitos.';

                continue;
            }
            $tipoRegistro = (int) $f->tipo_registro;
            $esNc = $tipoDj === SircipComprobanteSupport::TIPO_NOTA_CREDITO;
            if ($esNc && ((string) $f->comprobante_original === '' || strlen((string) $f->comprobante_original) !== 17)) {
                $salida['errores'][] = $etiqueta.': la nota de crédito no tiene la referencia al comprobante original (17 caracteres).';

                continue;
            }
            if (in_array($tipoRegistro, [1, 2, 5], true) && $f->crc === null) {
                $salida['errores'][] = $etiqueta.': registro tipo '.$tipoRegistro.' sin CRC del padrón.';

                continue;
            }

            $signo = ($esNc && $ncNegativa) ? -1.0 : 1.0;
            $sujeto = round((float) $f->base * $signo, 2);
            $percibido = $tipoRegistro === 2 ? 0.0 : round((float) $f->importe * $signo, 2);
            $alicuota = $tipoRegistro === 2 ? 0.0 : (float) $f->alicuota;

            $campos = [
                $cuit,
                $f->crc !== null ? (string) (int) $f->crc : '',
                Carbon::parse((string) $f->fecha)->format('d/m/Y'),
                (string) self::REGIMEN,
                (string) $tipoRegistro,
                (string) self::OPERACION_EXCEPTUADA,
                (string) (int) $f->jurisdiccion,
                (string) $tipoDj,
                $letra,
                (string) (int) preg_replace('/\D+/', '', (string) $f->pv_codigo),
                (string) (int) $f->numerocomprobante,
                number_format($sujeto, 2, '.', ''),
                number_format($alicuota, 2, '.', ''),
                number_format($percibido, 2, '.', ''),
                $esNc ? (string) $f->comprobante_original : '',
                '',
                self::ABM,
            ];
            $salida['lineas'][] = implode(',', $campos);
            $salida['registros']++;
            $salida['monto_sujeto'] += $sujeto;
            $salida['monto_percibido'] += $percibido;
            $salida['por_tipo'][$tipoRegistro]['registros'] = ($salida['por_tipo'][$tipoRegistro]['registros'] ?? 0) + 1;
            $salida['por_tipo'][$tipoRegistro]['percibido'] = ($salida['por_tipo'][$tipoRegistro]['percibido'] ?? 0.0) + $percibido;
        }

        $salida['monto_sujeto'] = round($salida['monto_sujeto'], 2);
        $salida['monto_percibido'] = round($salida['monto_percibido'], 2);
        ksort($salida['por_tipo']);
        array_push($salida['advertencias'], ...$this->conciliar($empresaId, $desde, $hasta, $salida));

        return $salida;
    }

    /**
     * Escribe el TXT dentro de un ZIP. Devuelve la ruta. No genera nada si hay errores.
     *
     * @param  array<string, mixed>  $resultado  salida de generar()
     */
    public function escribirZip(array $resultado, string $directorio): string
    {
        if ($resultado['errores'] !== []) {
            throw new RuntimeException('La DDJJ tiene errores; no se genera el archivo.');
        }
        if ($resultado['lineas'] === []) {
            throw new RuntimeException('No hay registros SIRCIP en el período.');
        }
        if (! is_dir($directorio) && ! mkdir($directorio, 0775, true) && ! is_dir($directorio)) {
            throw new RuntimeException('No se pudo crear '.$directorio);
        }

        $cuit = preg_replace('/\D+/', '', (string) DB::table('empresa')->where('id', (int) $resultado['empresa_id'])->value('nroinscripcion')) ?: 'empresa'.$resultado['empresa_id'];
        $base = 'SIRCIP_DDJJ_'.$resultado['periodo'].'_'.$cuit;
        $zipRuta = rtrim($directorio, '/').'/'.$base.'.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipRuta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el ZIP.');
        }
        $zip->addFromString($base.'.txt', implode("\r\n", $resultado['lineas'])."\r\n");
        $zip->close();

        return $zipRuta;
    }

    /**
     * Controles contra lo facturado. No frenan la DDJJ: se muestran.
     *
     * @param  array<string, mixed>  $resultado
     * @return list<string>
     */
    private function conciliar(int $empresaId, Carbon $desde, Carbon $hasta, array $resultado): array
    {
        $avisos = [];
        $rango = [$desde->toDateString().' 00:00:00', $hasta->toDateString().' 23:59:59'];

        // 1) Importe SIRCIP del renglón de la factura contra el detalle de venta_sircip.
        $facturado = DB::table('venta_impuesto as i')
            ->join('venta as v', 'v.id', '=', 'i.venta_id')
            ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
            ->where('pv.empresa_id', $empresaId)
            ->whereBetween('v.fecha', $rango)
            ->where('i.concepto', 'like', '%SIRCIP%')
            ->groupBy('i.venta_id')
            ->selectRaw('i.venta_id, SUM(i.importe) as importe')
            ->pluck('importe', 'venta_id');
        $detalle = DB::table('venta_sircip as s')
            ->join('venta as v', 'v.id', '=', 's.venta_id')
            ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
            ->where('pv.empresa_id', $empresaId)
            ->whereBetween('v.fecha', $rango)
            ->whereIn('s.tipo_registro', [1, 4, 5])
            ->groupBy('s.venta_id')
            ->selectRaw('s.venta_id, SUM(s.importe) as importe')
            ->pluck('importe', 'venta_id');
        $diferencias = 0;
        foreach ($facturado as $ventaId => $importe) {
            if (abs(abs((float) $importe) - (float) ($detalle[$ventaId] ?? 0)) > 0.02) {
                $diferencias++;
                if ($diferencias <= 10) {
                    $avisos[] = 'Venta '.$ventaId.': el renglón SIRCIP de la factura ('.number_format(abs((float) $importe), 2, ',', '.').') no coincide con el detalle ('.number_format((float) ($detalle[$ventaId] ?? 0), 2, ',', '.').').';
                }
            }
        }
        foreach ($detalle as $ventaId => $_) {
            if (! isset($facturado[$ventaId])) {
                $diferencias++;
                $avisos[] = 'Venta '.$ventaId.': tiene detalle SIRCIP pero ningún renglón SIRCIP en la factura.';
            }
        }
        if ($diferencias > 10) {
            $avisos[] = 'Hay '.$diferencias.' comprobantes con diferencias entre factura y detalle (se muestran los primeros 10).';
        }

        // 2) Comprobantes a jurisdicciones con SIRCIP vigente que no tienen detalle (circuitos fuera de alcance).
        foreach (SircipVigenciaSupport::jurisdiccionesMarcadas() as $jur => $vigencia) {
            $desdeEfectivo = max($desde->toDateString(), $vigencia);
            if ($desdeEfectivo > $hasta->toDateString()) {
                continue;
            }
            $sinDetalle = DB::table('venta as v')
                ->join('puntoventa as pv', 'pv.id', '=', 'v.puntoventa_id')
                ->join('provincia as p', 'p.id', '=', 'v.provincia_id')
                ->join('tipotransaccion as tt', 'tt.id', '=', 'v.tipotransaccion_id')
                ->where('pv.empresa_id', $empresaId)
                ->where('p.jurisdiccion', (string) $jur)
                ->whereBetween('v.fecha', [$desdeEfectivo.' 00:00:00', $hasta->toDateString().' 23:59:59'])
                ->whereIn('tt.codigo', ['001', '201', '002', '202', '003', '203'])
                ->whereNotExists(static function ($q): void {
                    $q->select(DB::raw(1))->from('venta_sircip as s')->whereColumn('s.venta_id', 'v.id');
                })
                ->count();
            if ($sinDetalle > 0) {
                $avisos[] = $sinDetalle.' comprobante(s) con entrega en la jurisdicción '.$jur.' sin detalle SIRCIP (otros circuitos, letra A de NC, o NC de facturas anteriores a la vigencia). Revisar que no corresponda declararlos.';
            }
        }

        return $avisos;
    }
}
