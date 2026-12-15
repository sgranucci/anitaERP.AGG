<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Ventas\FacturacionJuegoSala;
use App\Models\Ventas\Tipotransaccion;
use InvalidArgumentException;

/**
 * Piernas del asiento de facturación juego (paridad asiento_contable en p-resultado.c).
 *
 * Ganancia (checksigno SUMA / FME·FSL·FRE·FOL): H en ventas / D en caja.
 * Pérdida (checksigno RESTA / CME·CSL·CRE·COL): D en ventas / H en caja.
 */
final class FacturacionJuegoAsientoSupport
{
    /**
     * @return array{
     *   lineas: list<array{dh:string,concepto:string,cuentacontable_id:int,debe:float,haber:float,centrocosto_id:?int}>,
     *   resumen_debe: float,
     *   resumen_haber: float
     * }
     */
    public static function armarLineas(
        FacturacionJuegoSala $cfg,
        string $rubro,
        Tipotransaccion $tipo,
        float $montoAbs,
        string $concepto,
    ): array {
        $montoAbs = round(abs($montoAbs), 2);
        if ($montoAbs < 0.009) {
            throw new InvalidArgumentException('Monto en cero para asiento de facturación juego.');
        }

        $cuentaVentaId = match ($rubro) {
            FacturacionJuegoTipoSupport::RUBRO_MESA => (int) ($cfg->cuentacontable_mesa_id ?? 0),
            FacturacionJuegoTipoSupport::RUBRO_SLOT => (int) ($cfg->cuentacontable_slot_id ?? 0),
            FacturacionJuegoTipoSupport::RUBRO_RULETA_EL => (int) ($cfg->cuentacontable_ruleta_el_id ?? 0),
            FacturacionJuegoTipoSupport::RUBRO_DEL_RIO => (int) ($cfg->cuentacontable_del_rio_id ?? 0),
            FacturacionJuegoTipoSupport::RUBRO_BETSUR => (int) ($cfg->cuentacontable_betsur_id ?? 0),
            FacturacionJuegoTipoSupport::RUBRO_APUESTAS => (int) ($cfg->cuentacontable_apuestas_id ?? 0),
            default => 0,
        };
        if ($cuentaVentaId <= 0) {
            throw new InvalidArgumentException('Falta cuenta contable de ventas para '.$rubro.'.');
        }

        // Online: caja y CC globales del parámetro (no la caja/CC de slots de la sala).
        // Mesas/slots/ruleta: caja y CC de la sala (mesas con CC propio).
        if (FacturacionJuegoTipoSupport::esOnline($rubro)) {
            $param = FacturacionJuegoConfigSupport::parametro();
            $param->loadMissing('cuentacajaOnline');
            $cuentaCajaId = (int) ($param->cuentacajaOnline?->cuentacontable_id ?? 0);
            if ($cuentaCajaId <= 0) {
                throw new InvalidArgumentException(
                    'Falta la cuenta de caja online (o no tiene cuenta contable vinculada).',
                );
            }
            $ccId = match ($rubro) {
                FacturacionJuegoTipoSupport::RUBRO_DEL_RIO => (int) ($param->centrocosto_del_rio_id ?? 0) ?: null,
                FacturacionJuegoTipoSupport::RUBRO_BETSUR => (int) ($param->centrocosto_betsur_id ?? 0) ?: null,
                FacturacionJuegoTipoSupport::RUBRO_APUESTAS => (int) ($param->centrocosto_apuestas_id ?? 0) ?: null,
                default => null,
            };
            if ($ccId === null) {
                throw new InvalidArgumentException(
                    'Falta el centro de costo online para '.FacturacionJuegoTipoSupport::nombreCliente($rubro).'.',
                );
            }
        } else {
            $cfg->loadMissing('cuentacaja');
            $cuentaCajaId = (int) ($cfg->cuentacaja?->cuentacontable_id ?? 0);
            if ($cuentaCajaId <= 0) {
                throw new InvalidArgumentException(
                    'La cuenta de caja de la sala no tiene cuenta contable vinculada.',
                );
            }

            // Mesas: CC propio. Slots y ruleta El.: CC de la sala (SLOTS).
            // Nunca reusar el CC de slots para mesas (incidente octubre 2026).
            if ($rubro === FacturacionJuegoTipoSupport::RUBRO_MESA) {
                $ccId = (int) ($cfg->centrocosto_mesa_id ?? 0) ?: null;
                if ($ccId === null) {
                    throw new InvalidArgumentException(
                        'Falta el centro de costo de mesas en la configuración de la sala.',
                    );
                }
            } else {
                $ccId = (int) ($cfg->centrocosto_id ?? 0) ?: null;
            }
        }

        $ganancia = FacturacionJuegoTipoSupport::esGanancia($tipo);

        // SUMA → subd_tipo_mov H en c_venta (ventas al Haber)
        $dhVenta = $ganancia ? 'H' : 'D';
        $dhCaja = $ganancia ? 'D' : 'H';

        $lineas = [
            [
                'dh' => $dhVenta,
                'concepto' => $concepto,
                'cuentacontable_id' => $cuentaVentaId,
                'debe' => $dhVenta === 'D' ? $montoAbs : 0.0,
                'haber' => $dhVenta === 'H' ? $montoAbs : 0.0,
                'centrocosto_id' => $ccId,
            ],
            [
                'dh' => $dhCaja,
                'concepto' => $concepto,
                'cuentacontable_id' => $cuentaCajaId,
                'debe' => $dhCaja === 'D' ? $montoAbs : 0.0,
                'haber' => $dhCaja === 'H' ? $montoAbs : 0.0,
                'centrocosto_id' => $ccId,
            ],
        ];

        return [
            'lineas' => $lineas,
            'resumen_debe' => $montoAbs,
            'resumen_haber' => $montoAbs,
        ];
    }

    /**
     * @param  list<array{cuentacontable_id:int,debe:float,haber:float,centrocosto_id:?int,concepto:string}>  $lineas
     * @return array<string, mixed>
     */
    public static function armarPayloadAsiento(
        array $lineas,
        int $empresaId,
        string $fecha,
        string $leyenda,
        int $tipoAsientoId,
    ): array {
        $cuentacontableIds = [];
        $centrocostoIds = [];
        $monedaIds = [];
        $debes = [];
        $haberes = [];
        $cotizaciones = [];
        $observaciones = [];

        foreach ($lineas as $ln) {
            $debe = round((float) ($ln['debe'] ?? 0), 2);
            $haber = round((float) ($ln['haber'] ?? 0), 2);
            if ($debe < 0.0001 && $haber < 0.0001) {
                continue;
            }
            $cuentacontableIds[] = (int) $ln['cuentacontable_id'];
            $centrocostoIds[] = $ln['centrocosto_id'] ?? null;
            $monedaIds[] = 1;
            $debes[] = $debe > 0.0001 ? $debe : '';
            $haberes[] = $haber > 0.0001 ? $haber : '';
            $cotizaciones[] = 1;
            $observaciones[] = (string) ($ln['concepto'] ?? $leyenda);
        }

        return [
            'empresa_id' => $empresaId,
            'fecha' => $fecha,
            'tipoasiento_id' => $tipoAsientoId,
            'observacion' => mb_substr($leyenda, 0, 80),
            'cuentacontable_ids' => $cuentacontableIds,
            'centrocosto_ids' => $centrocostoIds,
            'moneda_ids' => $monedaIds,
            'debes' => $debes,
            'haberes' => $haberes,
            'cotizaciones' => $cotizaciones,
            'observaciones' => $observaciones,
        ];
    }
}
