<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Filtros del libro de viajantes (Anita l-viajante.c / Ley 14546 Art.10).
 * COA nunca se incluyen (equivalente a fl_agrega_coa = FALSE).
 */
final class LibroViajantesListadoFiltros
{
    public const FUENTE_AMBOS = 'ambos';

    public const FUENTE_ERP = 'erp';

    public const FUENTE_ANITA = 'anita';

    /** @var list<string> */
    public const FUENTES = [self::FUENTE_AMBOS, self::FUENTE_ERP, self::FUENTE_ANITA];

    public const SECCION_VENTAS = 'ventas';

    public const SECCION_COBRANZAS = 'cobranzas';

    public const SECCION_DESCUENTOS = 'descuentos';

    /**
     * @return array<string, mixed>
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        [$desde, $hasta] = self::normalizarRangoFechas(
            trim((string) $request->input('fecha_desde', '')),
            trim((string) $request->input('fecha_hasta', '')),
        );

        return [
            'empresa_id' => (int) $request->input('empresa_id', 0),
            'fecha_desde' => $desde,
            'fecha_hasta' => $hasta,
            'vendedor_desde_codigo' => self::codigoVendedor($request->input('vendedor_desde_codigo')),
            'vendedor_desde_id' => self::enteroOpcional($request->input('vendedor_desde_id')),
            'vendedor_desde_nombre' => trim((string) $request->input('vendedor_desde_nombre', '')),
            'vendedor_hasta_codigo' => self::codigoVendedor($request->input('vendedor_hasta_codigo')),
            'vendedor_hasta_id' => self::enteroOpcional($request->input('vendedor_hasta_id')),
            'vendedor_hasta_nombre' => trim((string) $request->input('vendedor_hasta_nombre', '')),
            'fuente' => self::normalizarFuente($request->input('fuente')),
            'moneda_origen' => $request->boolean('moneda_origen'),
            'moneda_id' => self::enteroOpcional($request->input('moneda_id')) ?? 1,
        ];
    }

    public static function normalizarFuente(mixed $valor): string
    {
        $v = (string) $valor;

        return in_array($v, self::FUENTES, true) ? $v : self::FUENTE_AMBOS;
    }

    /**
     * @return array{0:string,1:string}
     */
    public static function normalizarRangoFechas(string $desde, string $hasta): array
    {
        if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        return [$desde, $hasta];
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        return (int) ($filtros['empresa_id'] ?? 0) > 0
            && trim((string) ($filtros['fecha_desde'] ?? '')) !== ''
            && trim((string) ($filtros['fecha_hasta'] ?? '')) !== '';
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $out = [];

        if ((int) ($filtros['empresa_id'] ?? 0) > 0) {
            $out['empresa_id'] = (int) $filtros['empresa_id'];
        }
        if (($filtros['fecha_desde'] ?? '') !== '') {
            $out['fecha_desde'] = $filtros['fecha_desde'];
        }
        if (($filtros['fecha_hasta'] ?? '') !== '') {
            $out['fecha_hasta'] = $filtros['fecha_hasta'];
        }
        if (($filtros['vendedor_desde_codigo'] ?? '') !== '') {
            $out['vendedor_desde_codigo'] = $filtros['vendedor_desde_codigo'];
            $out['vendedor_desde_id'] = (int) ($filtros['vendedor_desde_id'] ?? 0) ?: null;
            $out['vendedor_desde_nombre'] = (string) ($filtros['vendedor_desde_nombre'] ?? '');
        }
        if (($filtros['vendedor_hasta_codigo'] ?? '') !== '') {
            $out['vendedor_hasta_codigo'] = $filtros['vendedor_hasta_codigo'];
            $out['vendedor_hasta_id'] = (int) ($filtros['vendedor_hasta_id'] ?? 0) ?: null;
            $out['vendedor_hasta_nombre'] = (string) ($filtros['vendedor_hasta_nombre'] ?? '');
        }
        $out['fuente'] = self::normalizarFuente($filtros['fuente'] ?? null);
        $out['moneda_id'] = (int) ($filtros['moneda_id'] ?? 1);
        if (! empty($filtros['moneda_origen'])) {
            $out['moneda_origen'] = 1;
        }

        return array_filter($out, static fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearPeriodoTexto(array $filtros): string
    {
        $desde = trim((string) ($filtros['fecha_desde'] ?? ''));
        $hasta = trim((string) ($filtros['fecha_hasta'] ?? ''));
        if ($desde === '' || $hasta === '') {
            return '';
        }

        return Carbon::parse($desde)->format('d/m/Y').' — '.Carbon::parse($hasta)->format('d/m/Y');
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearFuenteTexto(array $filtros): string
    {
        return match (self::normalizarFuente($filtros['fuente'] ?? null)) {
            self::FUENTE_ERP => 'Fuente: solo ERP',
            self::FUENTE_ANITA => 'Fuente: solo Anita',
            default => 'Fuente: ERP + Anita (faltantes)',
        };
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function formatearVendedorTexto(array $filtros): string
    {
        $desde = (string) ($filtros['vendedor_desde_codigo'] ?? '');
        $hasta = (string) ($filtros['vendedor_hasta_codigo'] ?? '');
        $desdeNom = trim((string) ($filtros['vendedor_desde_nombre'] ?? ''));
        $hastaNom = trim((string) ($filtros['vendedor_hasta_nombre'] ?? ''));

        if ($desde === '' && $hasta === '') {
            return 'Vendedores: todos';
        }
        $izq = $desde !== '' ? $desde.($desdeNom !== '' ? ' '.$desdeNom : '') : 'primero';
        $der = $hasta !== '' ? $hasta.($hastaNom !== '' ? ' '.$hastaNom : '') : 'último';

        return 'Vendedores: '.$izq.' → '.$der;
    }

    /**
     * Tipos de cobranza admitidos en el libro (nunca COA).
     *
     * @return list<string>
     */
    public static function tiposCobranzaAdmitidos(): array
    {
        return ['COB', 'COC'];
    }

    public static function esTipoCobranzaAdmitido(string $tipo): bool
    {
        $tipo = strtoupper(trim($tipo));
        if ($tipo === '' || $tipo === 'COA') {
            return false;
        }

        // l-viajante: empieza con CO y no es COA (COB, COC, …).
        return str_starts_with($tipo, 'CO');
    }

    /**
     * @return list<string>
     */
    public static function tiposDescuento(): array
    {
        return ['NDA', 'NDR'];
    }

    public static function esTipoDescuento(string $tipo): bool
    {
        return in_array(strtoupper(trim($tipo)), self::tiposDescuento(), true);
    }

    public static function esTipoExcluidoSiempre(string $tipo): bool
    {
        return strtoupper(trim($tipo)) === 'NDT';
    }

    private static function codigoVendedor(mixed $valor): string
    {
        $v = trim((string) $valor);
        if ($v === '' || $v === '0') {
            return '';
        }

        return $v;
    }

    private static function enteroOpcional(mixed $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $entero = (int) $valor;

        return $entero > 0 ? $entero : null;
    }
}
