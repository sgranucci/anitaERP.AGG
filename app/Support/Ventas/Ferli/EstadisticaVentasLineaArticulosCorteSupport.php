<?php

declare(strict_types=1);

namespace App\Support\Ventas\Ferli;

/**
 * Los pares en anitaERP quedan completos desde octubre 2026.
 * Julio–septiembre hay cabeceras (locales/tiendas desde el 01/07) pero muchas
 * facturas importadas no tienen renglón. Hasta el 30/09 el reporte lee Anita.
 */
final class EstadisticaVentasLineaArticulosCorteSupport
{
    public const FECHA_INICIO_ERP = '2026-10-01';

    public static function fechaInicioErp(): string
    {
        return self::FECHA_INICIO_ERP;
    }

    public static function fechaFinAnita(): string
    {
        return date('Y-m-d', strtotime(self::FECHA_INICIO_ERP.' -1 day'));
    }

    public static function fechaInicioErpTexto(): string
    {
        return date('d/m/Y', strtotime(self::FECHA_INICIO_ERP));
    }

    public static function fechaFinAnitaTexto(): string
    {
        return date('d/m/Y', strtotime(self::fechaFinAnita()));
    }

    /**
     * @return array{anita_desde:string,anita_hasta:string,erp_desde:string,erp_hasta:string}
     */
    public static function partirRango(string $desde, string $hasta): array
    {
        $corte = self::FECHA_INICIO_ERP;
        $finAnita = self::fechaFinAnita();

        $anitaDesde = '';
        $anitaHasta = '';
        $erpDesde = '';
        $erpHasta = '';

        if ($desde !== '' && $hasta !== '' && $desde <= $hasta) {
            if ($desde < $corte) {
                $anitaDesde = $desde;
                $anitaHasta = $hasta < $corte ? $hasta : $finAnita;
            }
            if ($hasta >= $corte) {
                $erpDesde = $desde > $corte ? $desde : $corte;
                $erpHasta = $hasta;
            }
        }

        return [
            'anita_desde' => $anitaDesde,
            'anita_hasta' => $anitaHasta,
            'erp_desde' => $erpDesde,
            'erp_hasta' => $erpHasta,
        ];
    }

    public static function textoFuente(string $desde, string $hasta): string
    {
        $partes = self::partirRango($desde, $hasta);
        $usaAnita = $partes['anita_desde'] !== '';
        $usaErp = $partes['erp_desde'] !== '';
        $finAnita = self::fechaFinAnitaTexto();
        $inicioErp = self::fechaInicioErpTexto();
        if ($usaAnita && $usaErp) {
            return 'Hasta '.$finAnita.': Anita (factura y pares). Desde '.$inicioErp.': anitaERP.';
        }
        if ($usaAnita) {
            return 'Período anterior al '.$inicioErp.': lectura Anita (factura y pares).';
        }

        return 'Período desde '.$inicioErp.': anitaERP.';
    }
}
