<?php

namespace App\Support\Stock;

use Illuminate\Http\Request;

/**
 * Filtros del informe de movimientos de stock por agrupación (El Bierzo, l-stkmov.c).
 */
final class StkmovAgrupacionReporteFiltros
{
    /** @var list<string> */
    public const COMPROBANTES_DEFAULT = ['FAC', 'NCD', 'NCE'];

    /**
     * @return array{fecha_desde: string, fecha_hasta: string, comprobantes: list<string>}
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        $desde = self::fecha($request->input('fecha_desde'));
        $hasta = self::fecha($request->input('fecha_hasta'));
        if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        return [
            'fecha_desde' => $desde,
            'fecha_hasta' => $hasta,
            'comprobantes' => self::comprobantes($request),
        ];
    }

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string, comprobantes?: list<string>}  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $comprobantes = array_values($filtros['comprobantes'] ?? []);

        return array_filter([
            'fecha_desde' => $filtros['fecha_desde'] ?? null,
            'fecha_hasta' => $filtros['fecha_hasta'] ?? null,
            'comprobantes' => $comprobantes,
            'comprobantes_envio' => $comprobantes !== [] ? 1 : null,
            'consultar' => 1,
        ], static fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * @param  array{fecha_desde?: string, fecha_hasta?: string, comprobantes?: list<string>}  $filtros
     * @param  list<string>  $codigos
     */
    public static function subtitulo(array $filtros, array $codigos): string
    {
        $partes = ['x Agrupación (artículo)'];
        $desde = (string) ($filtros['fecha_desde'] ?? '');
        $hasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($desde !== '' || $hasta !== '') {
            $partes[] = 'Desde '.self::fechaHumana($desde).' hasta '.self::fechaHumana($hasta);
        }
        if ($codigos !== []) {
            $partes[] = 'Comprobantes '.implode(', ', $codigos);
        }
        $partes[] = 'Expresado en kilos';

        return implode(' · ', $partes);
    }

    public static function fechaHumana(?string $ymd): string
    {
        $ymd = trim((string) $ymd);
        if ($ymd === '' || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) {
            return '…';
        }

        return $m[3].'/'.$m[2].'/'.$m[1];
    }

    private static function fecha(mixed $valor): string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor)) {
            return $valor;
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $valor, $m)) {
            return $m[3].'-'.$m[2].'-'.$m[1];
        }

        return '';
    }

    /**
     * Sin envío del formulario: FAC, NCD y NCE. Con envío y ninguna tilde: lista vacía.
     *
     * @return list<string>
     */
    private static function comprobantes(Request $request): array
    {
        if (! $request->has('comprobantes') && ! $request->boolean('comprobantes_envio')) {
            return self::COMPROBANTES_DEFAULT;
        }

        $raw = $request->input('comprobantes', []);
        if (! is_array($raw)) {
            $raw = [$raw];
        }

        $out = [];
        foreach ($raw as $codigo) {
            $codigo = strtoupper(trim((string) $codigo));
            if (preg_match('/^[A-Z0-9]{1,3}$/', $codigo) === 1) {
                $out[$codigo] = $codigo;
            }
        }

        return array_values($out);
    }
}
