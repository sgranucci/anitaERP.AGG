<?php

namespace App\Support\Contable\ConciliacionBancaria;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Cuentacaja;
use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Contable\Cuentacontable;
use App\Support\Compras\ComprobanteProveedorTipoTesoreria;
use App\Support\Contable\CuentacontableEmpresaHomologacionSupport;
use Carbon\Carbon;
use RuntimeException;

/**
 * Arma el egreso de gastos bancarios y el ICO a partir de la codificación del extracto.
 */
final class ConciliacionBancariaGastoDocumentoSupport
{
    /**
     * @param  list<array<string, mixed>>  $movimientosBanco
     * @param  array<string, int|string>  $overridesSaldo
     * @return array<string, mixed>
     */
    public static function armar(
        array $movimientosBanco,
        int $empresaId,
        Cuentacaja $cuentacaja,
        int $mes,
        int $anio,
        array $overridesSaldo = [],
    ): array {
        $fecha = Carbon::createFromDate($anio, $mes, 1)->endOfMonth()->toDateString();
        $detalle = self::detalle($cuentacaja, $mes, $anio);
        $grupos = [];
        $impuestoNeto = 0.0;
        $split = self::configSplitImpuesto();
        $codigoImpuesto = (int) ($split['codigo'] ?? 2);

        foreach ($movimientosBanco as $mov) {
            $clasif = ConciliacionBancariaCodificacionSupport::clasificarMovimientoBanco($mov, $overridesSaldo);
            $codigo = $clasif['codigo'];
            if ($codigo === 'AC' || ! is_numeric($codigo)) {
                continue;
            }

            $codigo = (int) $codigo;
            if ($codigo === ConciliacionBancariaReglasSupport::codigoTransferenciaDefault() || $codigo === 9) {
                continue;
            }

            // Reversos (importe positivo) se netean contra los débitos del mismo código.
            $importe = ConciliacionBancariaHashSupport::importeFirmadoBanco($mov);

            // Débito + crédito del extracto se unen y después se parten 33/67 (planilla Contaduría).
            if ($split !== null && $codigo === $codigoImpuesto) {
                $impuestoNeto += $importe;

                continue;
            }

            if (! isset($grupos[$codigo])) {
                $grupos[$codigo] = [
                    'codigo' => $codigo,
                    'descripcion' => (string) ($clasif['descripcion'] ?? ''),
                    'importe' => 0.0,
                ];
            }
            $grupos[$codigo]['importe'] += $importe;
        }

        ksort($grupos);
        $lineas = [];
        $faltantes = [];
        $total = 0.0;

        if ($split !== null) {
            foreach (self::lineasImpuesto33y67($impuestoNeto, $empresaId, $split) as $pieza) {
                if (isset($pieza['error'])) {
                    $faltantes[] = $pieza['error'];
                }
                $lineas[] = $pieza['linea'];
                $total += (float) $pieza['linea']['importe'];
            }
        }

        foreach ($grupos as $codigo => $grupo) {
            $neto = round((float) $grupo['importe'], 2);
            // Solo gasto neto (negativo). Un neto cero o positivo no se emite como egreso.
            if ($neto > -0.01) {
                continue;
            }
            $importe = round(abs($neto), 2);

            $resuelta = self::resolverLinea((int) $codigo, $empresaId, (string) $grupo['descripcion']);
            $linea = [
                'codigo' => (int) $codigo,
                'descripcion' => (string) $grupo['descripcion'],
                'importe' => $importe,
                'cuenta_codigo' => $resuelta['cuenta_codigo'],
                'cuenta_nombre' => $resuelta['cuenta_nombre'],
                'cuentacontable_id' => $resuelta['cuentacontable_id'],
                'concepto_ivacompra_id' => $resuelta['concepto_ivacompra_id'],
                'concepto_codigo' => $resuelta['concepto_codigo'],
                'en_ico' => $resuelta['concepto_ivacompra_id'] > 0,
            ];
            if ($resuelta['error'] !== null) {
                $faltantes[] = $resuelta['error'];
                $linea['error'] = $resuelta['error'];
            }
            $lineas[] = $linea;
            $total += $importe;
        }

        $total = round($total, 2);
        $cuentaBancoId = CuentacontableEmpresaHomologacionSupport::idParaEmpresa(
            (int) ($cuentacaja->cuentacontable_id ?? 0),
            $empresaId,
        );
        if ($total > 0 && $cuentaBancoId <= 0) {
            $faltantes[] = 'La cuenta de caja no tiene cuenta contable para el haber del egreso.';
        }

        $existente = Caja_Movimiento::query()
            ->where('empresa_id', $empresaId)
            ->where('detalle', $detalle)
            ->first(['id', 'numerotransaccion', 'fecha']);

        return [
            'fecha' => $fecha,
            'detalle' => $detalle,
            'cuentacaja_id' => (int) $cuentacaja->id,
            'cuentacaja_codigo' => (string) ($cuentacaja->codigo ?? ''),
            'cuentacaja_nombre' => (string) ($cuentacaja->nombre ?? ''),
            'cuenta_banco_id' => $cuentaBancoId,
            'tipo_caja' => ConciliacionBancariaDocumentoConfigSupport::tipoCajaAbreviatura(),
            'tipo_compra' => ConciliacionBancariaDocumentoConfigSupport::tipoCompraAbreviatura(),
            'tipo_tesoreria' => ComprobanteProveedorTipoTesoreria::GASTO_BANCO,
            'lineas' => $lineas,
            'total' => $total,
            'faltantes' => $faltantes,
            'listo' => $total > 0 && $faltantes === [] && $cuentaBancoId > 0,
            'ya_generado' => $existente ? [
                'id' => (int) $existente->id,
                'numero' => (string) $existente->numerotransaccion,
                'fecha' => $existente->fecha ? substr((string) $existente->fecha, 0, 10) : $fecha,
            ] : null,
        ];
    }

    /**
     * Vacío = último día del mes. La fecha del egreso tiene que caer en el período.
     */
    public static function normalizarFechaEgreso(?string $fecha, int $mes, int $anio): string
    {
        $desde = Carbon::createFromDate($anio, $mes, 1)->startOfDay();
        $fin = $desde->copy()->endOfMonth()->startOfDay();
        $raw = trim((string) $fecha);
        if ($raw === '') {
            return $fin->toDateString();
        }

        try {
            $pedida = Carbon::parse($raw)->startOfDay();
        } catch (\Throwable) {
            throw new RuntimeException('La fecha del egreso no es válida.');
        }

        if ($pedida->lt($desde) || $pedida->gt($fin)) {
            throw new RuntimeException(
                'La fecha del egreso '.$pedida->format('d/m/Y').' tiene que estar dentro de '.$desde->format('m/Y').'.'
            );
        }

        return $pedida->toDateString();
    }

    public static function detalle(Cuentacaja $cuentacaja, int $mes, int $anio): string
    {
        return sprintf(
            'Gastos bancarios conciliación %s %02d/%04d',
            trim((string) ($cuentacaja->codigo ?? '')),
            $mes,
            $anio,
        );
    }

    /**
     * @return array{codigo: int, ratio_computable: float, 33: string, 67: string}|null
     */
    public static function configSplitImpuesto(): ?array
    {
        $cfg = config('conciliacion_bancaria.documento_gastos.impuesto_debito_credito');
        if (! is_array($cfg)) {
            return null;
        }
        $c33 = trim((string) ($cfg['33'] ?? ''));
        $c67 = trim((string) ($cfg['67'] ?? ''));
        if ($c33 === '' || $c67 === '') {
            return null;
        }

        return [
            'codigo' => (int) ($cfg['codigo'] ?? 2),
            'ratio_computable' => (float) ($cfg['ratio_computable'] ?? 0.33),
            '33' => $c33,
            '67' => $c67,
        ];
    }

    /**
     * Parte un neto (negativo = gasto) en 33 % / 67 % sin perder centavos.
     *
     * @return array{0: float, 1: float} importes absolutos [computable, gasto]
     */
    public static function partir33y67(float $netoFirmado, float $ratioComputable = 0.33): array
    {
        $total = round(abs($netoFirmado), 2);
        if ($total < 0.01) {
            return [0.0, 0.0];
        }
        $ratio = $ratioComputable > 0 && $ratioComputable < 1 ? $ratioComputable : 0.33;
        $parte33 = round($total * $ratio, 2);
        $parte67 = round($total - $parte33, 2);

        return [$parte33, $parte67];
    }

    /**
     * Une impuesto al débito + crédito y emite dos renglones (33 % / 67 %), como la planilla Contaduría.
     *
     * @param  array{codigo: int, ratio_computable: float, 33: string, 67: string}  $split
     * @return list<array{linea: array<string, mixed>, error?: string}>
     */
    private static function lineasImpuesto33y67(float $netoFirmado, int $empresaId, array $split): array
    {
        $neto = round($netoFirmado, 2);
        if ($neto > -0.01) {
            return [];
        }

        $codigo = (int) $split['codigo'];
        [$parte33, $parte67] = self::partir33y67($neto, (float) $split['ratio_computable']);
        $salida = [];

        foreach (
            [
                [
                    'importe' => $parte33,
                    'concepto' => $split['33'],
                    'etiqueta' => 'IMP A LOS CREDITOS BANCO',
                ],
                [
                    'importe' => $parte67,
                    'concepto' => $split['67'],
                    'etiqueta' => 'IMPUESTO AL DEBITO MO COMP',
                ],
            ] as $pieza
        ) {
            if ($pieza['importe'] < 0.01) {
                continue;
            }
            $resuelta = self::resolverPorConceptoCodigo(
                (string) $pieza['concepto'],
                $empresaId,
                $codigo,
                (string) $pieza['etiqueta'],
            );
            $linea = [
                'codigo' => $codigo,
                'descripcion' => (string) $pieza['etiqueta'],
                'importe' => $pieza['importe'],
                'cuenta_codigo' => $resuelta['cuenta_codigo'],
                'cuenta_nombre' => $resuelta['cuenta_nombre'],
                'cuentacontable_id' => $resuelta['cuentacontable_id'],
                'concepto_ivacompra_id' => $resuelta['concepto_ivacompra_id'],
                'concepto_codigo' => $resuelta['concepto_codigo'],
                'en_ico' => $resuelta['concepto_ivacompra_id'] > 0,
            ];
            $item = ['linea' => $linea];
            if ($resuelta['error'] !== null) {
                $item['error'] = $resuelta['error'];
                $linea['error'] = $resuelta['error'];
                $item['linea'] = $linea;
            }
            $salida[] = $item;
        }

        return $salida;
    }

    /**
     * @return array{
     *   cuentacontable_id: int,
     *   cuenta_codigo: string,
     *   cuenta_nombre: string,
     *   concepto_ivacompra_id: int,
     *   concepto_codigo: string,
     *   error: ?string
     * }
     */
    private static function resolverLinea(int $codigo, int $empresaId, string $descripcion): array
    {
        $vacio = [
            'cuentacontable_id' => 0,
            'cuenta_codigo' => '',
            'cuenta_nombre' => '',
            'concepto_ivacompra_id' => 0,
            'concepto_codigo' => '',
            'error' => null,
        ];

        $def = ConciliacionBancariaDocumentoConfigSupport::lineaDocGasto($codigo);
        if (! is_array($def)) {
            $vacio['error'] = 'El código '.$codigo.' ('.$descripcion.') no tiene cuenta ni concepto en la configuración de gastos.';

            return $vacio;
        }

        $conceptoCodigo = trim((string) ($def['concepto_ivacompra_codigo'] ?? ''));
        if ($conceptoCodigo !== '') {
            return self::resolverPorConceptoCodigo($conceptoCodigo, $empresaId, $codigo, $descripcion);
        }

        $cuentaCodigo = trim((string) ($def['cuenta_codigo'] ?? ''));
        if ($cuentaCodigo === '') {
            $vacio['error'] = 'El código '.$codigo.' ('.$descripcion.') no tiene cuenta contable configurada.';

            return $vacio;
        }

        $cuenta = Cuentacontable::query()
            ->where('empresa_id', $empresaId)
            ->where('codigo', $cuentaCodigo)
            ->first();
        if ($cuenta === null) {
            $vacio['error'] = 'No existe la cuenta '.$cuentaCodigo.' en la empresa para el código '.$codigo.'.';

            return $vacio;
        }

        return [
            'cuentacontable_id' => (int) $cuenta->id,
            'cuenta_codigo' => (string) ($cuenta->codigo ?? ''),
            'cuenta_nombre' => (string) ($cuenta->nombre ?? ''),
            'concepto_ivacompra_id' => 0,
            'concepto_codigo' => '',
            'error' => null,
        ];
    }

    /**
     * @return array{
     *   cuentacontable_id: int,
     *   cuenta_codigo: string,
     *   cuenta_nombre: string,
     *   concepto_ivacompra_id: int,
     *   concepto_codigo: string,
     *   error: ?string
     * }
     */
    private static function resolverPorConceptoCodigo(string $conceptoCodigo, int $empresaId, int $codigo, string $descripcion): array
    {
        $vacio = [
            'cuentacontable_id' => 0,
            'cuenta_codigo' => '',
            'cuenta_nombre' => '',
            'concepto_ivacompra_id' => 0,
            'concepto_codigo' => '',
            'error' => null,
        ];

        $concepto = Concepto_Ivacompra::query()->where('codigo', $conceptoCodigo)->first();
        if ($concepto === null) {
            $vacio['error'] = 'No existe el concepto de IVA compras '.$conceptoCodigo.' para el código '.$codigo.' ('.$descripcion.').';

            return $vacio;
        }

        $cuentaId = $concepto->cuentacontableDebeIdParaEmpresa($empresaId);
        $cuenta = $cuentaId > 0 ? Cuentacontable::query()->find($cuentaId) : null;
        if ($cuentaId <= 0 || $cuenta === null) {
            $vacio['concepto_ivacompra_id'] = (int) $concepto->id;
            $vacio['concepto_codigo'] = $conceptoCodigo;
            $vacio['error'] = 'El concepto '.$conceptoCodigo.' no tiene cuenta de debe para la empresa.';

            return $vacio;
        }

        return [
            'cuentacontable_id' => (int) $cuenta->id,
            'cuenta_codigo' => (string) ($cuenta->codigo ?? ''),
            'cuenta_nombre' => (string) ($cuenta->nombre ?? ''),
            'concepto_ivacompra_id' => (int) $concepto->id,
            'concepto_codigo' => $conceptoCodigo,
            'error' => null,
        ];
    }
}
