<?php

declare(strict_types=1);

namespace App\Support\Compras;

use Illuminate\Http\Request;

/**
 * Filtros del lote de PDF de órdenes de pago (rango Anita: OP desde → OP hasta).
 */
final class PagoproveedorPdfLoteFiltros
{
    public const MAX_OP = 400;

    /** @var array<string, string> */
    public const TIPOS = [
        'opp' => 'OPP',
        'opa' => 'OPA',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function resolverDesdeRequest(Request $request): array
    {
        return [
            'empresa_id' => max(0, (int) $request->input('empresa_id', 0)),
            'sucursal' => self::enteroOpcional($request->input('sucursal')),
            'numero_desde' => self::enteroOpcional($request->input('numero_desde')),
            'numero_hasta' => self::enteroOpcional($request->input('numero_hasta')),
            'fecha_desde' => self::fechaOpcional($request->input('fecha_desde')),
            'fecha_hasta' => self::fechaOpcional($request->input('fecha_hasta')),
            'tipos' => self::tiposDesdeRequest($request),
            'solo_activas' => self::boolDesdeRequest($request, 'solo_activas', true),
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function tieneCriteriosAplicados(array $filtros): bool
    {
        $desde = $filtros['numero_desde'] ?? null;
        $hasta = $filtros['numero_hasta'] ?? null;

        if ((int) ($filtros['empresa_id'] ?? 0) <= 0) {
            return false;
        }
        if (($filtros['tipos'] ?? []) === []) {
            return false;
        }
        if ($desde === null && $hasta === null) {
            return false;
        }
        if ($desde !== null && $hasta !== null && $desde > $hasta) {
            return false;
        }

        $fDesde = (string) ($filtros['fecha_desde'] ?? '');
        $fHasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($fDesde !== '' && $fHasta !== '' && $fDesde > $fHasta) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public static function mensajeError(array $filtros): ?string
    {
        if ((int) ($filtros['empresa_id'] ?? 0) <= 0) {
            return 'Elija la empresa.';
        }
        if (($filtros['tipos'] ?? []) === []) {
            return 'Marque al menos un tipo (OPP u OPA).';
        }

        $desde = $filtros['numero_desde'] ?? null;
        $hasta = $filtros['numero_hasta'] ?? null;
        if ($desde === null && $hasta === null) {
            return 'Indique el número de OP desde y/o hasta (como en Anita).';
        }
        if ($desde !== null && $hasta !== null && $desde > $hasta) {
            return 'El número desde no puede ser mayor que el hasta.';
        }

        $fDesde = (string) ($filtros['fecha_desde'] ?? '');
        $fHasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($fDesde !== '' && $fHasta !== '' && $fDesde > $fHasta) {
            return 'La fecha desde no puede ser posterior a la hasta.';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public static function paraQueryString(array $filtros): array
    {
        $params = [
            'empresa_id' => (int) ($filtros['empresa_id'] ?? 0),
            'tipos' => array_values($filtros['tipos'] ?? []),
            'tipos_enviados' => 1,
            'solo_activas' => ! empty($filtros['solo_activas']) ? 1 : 0,
        ];

        foreach (['sucursal', 'numero_desde', 'numero_hasta'] as $campo) {
            if (($filtros[$campo] ?? null) !== null) {
                $params[$campo] = (int) $filtros[$campo];
            }
        }
        foreach (['fecha_desde', 'fecha_hasta'] as $campo) {
            $valor = trim((string) ($filtros[$campo] ?? ''));
            if ($valor !== '') {
                $params[$campo] = $valor;
            }
        }

        return $params;
    }

    /**
     * @return list<string>
     */
    public static function tiposDesdeRequest(Request $request): array
    {
        if (! $request->has('tipos') && ! $request->boolean('tipos_enviados')) {
            return ['opp', 'opa'];
        }

        $raw = $request->input('tipos', []);
        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', $raw) ?: [];
        }

        $ok = [];
        foreach ((array) $raw as $tipo) {
            $tipo = strtolower(trim((string) $tipo));
            if (isset(self::TIPOS[$tipo])) {
                $ok[$tipo] = $tipo;
            }
        }

        return array_values($ok);
    }

    /**
     * @return list<int>
     */
    public static function idsDesdeRequest(Request $request): array
    {
        $raw = $request->input('ids', []);
        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', trim($raw)) ?: [];
        }

        $ok = [];
        foreach ((array) $raw as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ok[$id] = $id;
            }
        }

        return array_values($ok);
    }

    /**
     * Marcas del listado: pp:{id} orden a proveedor, ie:{id} ingreso/egreso.
     * Un entero suelto se toma como orden a proveedor.
     *
     * @return array{pp: list<int>, ie: list<int>}
     */
    public static function seleccionDesdeRequest(Request $request): array
    {
        $raw = $request->input('ids', []);
        if (is_string($raw)) {
            $raw = preg_split('/[,\s]+/', trim($raw)) ?: [];
        }

        $pp = [];
        $ie = [];
        foreach ((array) $raw as $item) {
            $item = trim((string) $item);
            if (preg_match('/^ie:(\d+)$/i', $item, $m) === 1) {
                $id = (int) $m[1];
                if ($id > 0) {
                    $ie[$id] = $id;
                }
                continue;
            }
            if (preg_match('/^pp:(\d+)$/i', $item, $m) === 1) {
                $id = (int) $m[1];
                if ($id > 0) {
                    $pp[$id] = $id;
                }
                continue;
            }
            $id = (int) $item;
            if ($id > 0) {
                $pp[$id] = $id;
            }
        }

        return [
            'pp' => array_values($pp),
            'ie' => array_values($ie),
        ];
    }

    private static function enteroOpcional(mixed $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_string($valor)) {
            $valor = preg_replace('/[^\d]/', '', $valor) ?? '';
            if ($valor === '') {
                return null;
            }
        }
        $n = (int) $valor;

        return $n > 0 ? $n : null;
    }

    private static function fechaOpcional(mixed $valor): string
    {
        $fecha = trim((string) $valor);
        if ($fecha === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return '';
        }

        return $fecha;
    }

    private static function boolDesdeRequest(Request $request, string $campo, bool $default): bool
    {
        if (! $request->exists($campo)) {
            return $default;
        }
        $raw = $request->input($campo);
        if (is_array($raw)) {
            $raw = end($raw);
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }
}
