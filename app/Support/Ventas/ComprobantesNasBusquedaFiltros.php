<?php

namespace App\Support\Ventas;

use Illuminate\Http\Request;

final class ComprobantesNasBusquedaFiltros
{
    public const TIPO_TODOS = '';

    public const TIPO_FACTURAS = 'Facturas';

    public const TIPO_NOTAS_DEBITO = 'Notas_De_Debito';

    public const TIPO_NOTAS_CREDITO = 'Notas_De_Credito';

    public const TIPO_REMITOS = 'Remitos';

    public const TIPO_PEDIDOS = 'Pedidos';

    /** @return array{cuit: string, fecha_desde: string, fecha_hasta: string, tipo: string} */
    public static function filtrosVacios(): array
    {
        return [
            'cuit' => '',
            'fecha_desde' => date('Y-m-01'),
            'fecha_hasta' => date('Y-m-d'),
            'tipo' => self::TIPO_FACTURAS,
        ];
    }

    /** @return array{cuit: string, fecha_desde: string, fecha_hasta: string, tipo: string} */
    public static function resolverDesdeRequest(Request $request): array
    {
        $base = self::filtrosVacios();
        $cuit = trim((string) $request->input('cuit', ''));
        $desde = trim((string) $request->input('fecha_desde', $base['fecha_desde']));
        $hasta = trim((string) $request->input('fecha_hasta', $base['fecha_hasta']));
        $tipo = trim((string) $request->input('tipo', $request->input('formulario', $base['tipo'])));

        // Compat: filtros viejos usaban formulario FACTURA/REMITO/PEDIDO.
        $tipo = match (strtoupper($tipo)) {
            'FACTURA' => self::TIPO_FACTURAS,
            'REMITO' => self::TIPO_REMITOS,
            'PEDIDO' => self::TIPO_PEDIDOS,
            default => $tipo,
        };

        if (! array_key_exists($tipo, self::opcionesTipo())) {
            $tipo = self::TIPO_FACTURAS;
        }

        $desdeNorm = ComprobanteImpresionNasPathSupport::normalizarFechaYmd($desde) ?? $base['fecha_desde'];
        $hastaNorm = ComprobanteImpresionNasPathSupport::normalizarFechaYmd($hasta) ?? $base['fecha_hasta'];
        if ($desdeNorm > $hastaNorm) {
            [$desdeNorm, $hastaNorm] = [$hastaNorm, $desdeNorm];
        }

        return [
            'cuit' => $cuit,
            'fecha_desde' => $desdeNorm,
            'fecha_hasta' => $hastaNorm,
            'tipo' => $tipo,
        ];
    }

    /** @param  array{cuit: string, fecha_desde: string, fecha_hasta: string, tipo: string}  $filtros */
    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        $cuitDigitos = CuitFormatoValidacionSupport::soloDigitos($filtros['cuit'] ?? '');

        return strlen($cuitDigitos) >= 7
            && ($filtros['fecha_desde'] ?? '') !== ''
            && ($filtros['fecha_hasta'] ?? '') !== '';
    }

    /**
     * @param  array{cuit: string, fecha_desde: string, fecha_hasta: string, tipo: string}  $filtros
     * @return array<string, string>
     */
    public static function paraQueryString(array $filtros): array
    {
        $out = [
            'cuit' => (string) ($filtros['cuit'] ?? ''),
            'fecha_desde' => (string) ($filtros['fecha_desde'] ?? ''),
            'fecha_hasta' => (string) ($filtros['fecha_hasta'] ?? ''),
            'tipo' => (string) ($filtros['tipo'] ?? self::TIPO_FACTURAS),
        ];

        return array_filter($out, static fn ($v) => $v !== '' && $v !== null);
    }

    /** @return array<string, string> */
    public static function opcionesTipo(): array
    {
        return [
            self::TIPO_FACTURAS => 'Facturas',
            self::TIPO_NOTAS_DEBITO => 'Notas de débito',
            self::TIPO_NOTAS_CREDITO => 'Notas de crédito',
            self::TIPO_REMITOS => 'Remitos',
            self::TIPO_PEDIDOS => 'Pedidos',
            self::TIPO_TODOS => 'Todos',
        ];
    }
}
