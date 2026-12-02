<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroDiario;

use App\Models\Contable\LibroDiarioAgrupacionConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Criterios de agrupación virtual del libro diario (por empresa o globales).
 */
final class LibroDiarioAgrupacionSupport
{
    /**
     * @return array<string, array{modo: string, separar_por_moneda: bool}>
     */
    public static function criteriosParaEmpresa(?int $empresaId): array
    {
        $base = self::defaults();
        if (! Schema::hasTable('libro_diario_agrupacion_config')) {
            return $base;
        }

        $globales = LibroDiarioAgrupacionConfig::query()
            ->whereNull('empresa_id')
            ->get();
        foreach ($globales as $fila) {
            $base[(string) $fila->modulo] = [
                'modo' => self::normalizarModo((string) $fila->modo),
                'separar_por_moneda' => (bool) $fila->separar_por_moneda,
            ];
        }

        if ($empresaId !== null && $empresaId > 0) {
            $porEmpresa = LibroDiarioAgrupacionConfig::query()
                ->where('empresa_id', $empresaId)
                ->get();
            foreach ($porEmpresa as $fila) {
                $base[(string) $fila->modulo] = [
                    'modo' => self::normalizarModo((string) $fila->modo),
                    'separar_por_moneda' => (bool) $fila->separar_por_moneda,
                ];
            }
        }

        return $base;
    }

    /**
     * Override desde el formulario de la sesión de impresión (sin persistir).
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, array{modo: string, separar_por_moneda: bool}>  $base
     * @return array<string, array{modo: string, separar_por_moneda: bool}>
     */
    public static function fusionarOverride(array $input, array $base): array
    {
        $out = $base;
        $modos = $input['agrup_modo'] ?? [];
        $monedas = $input['agrup_moneda'] ?? [];
        if (! is_array($modos)) {
            return $out;
        }

        foreach (array_keys(LibroDiarioModuloSupport::etiquetas()) as $modulo) {
            if (! isset($modos[$modulo])) {
                continue;
            }
            $out[$modulo] = [
                'modo' => self::normalizarModo((string) $modos[$modulo]),
                'separar_por_moneda' => ! empty($monedas[$modulo]),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array{modo: string, separar_por_moneda: bool}>
     */
    public static function defaults(): array
    {
        return [
            LibroDiarioModuloSupport::VENTAS => [
                'modo' => LibroDiarioAgrupacionConfig::MODO_RESUMIDO_MENSUAL,
                'separar_por_moneda' => true,
            ],
            LibroDiarioModuloSupport::COMPRAS => [
                'modo' => LibroDiarioAgrupacionConfig::MODO_RESUMIDO_MENSUAL,
                'separar_por_moneda' => true,
            ],
            LibroDiarioModuloSupport::TESORERIA => [
                'modo' => LibroDiarioAgrupacionConfig::MODO_POR_OPERACION,
                'separar_por_moneda' => true,
            ],
            LibroDiarioModuloSupport::OTROS => [
                'modo' => LibroDiarioAgrupacionConfig::MODO_POR_OPERACION,
                'separar_por_moneda' => true,
            ],
        ];
    }

    public static function normalizarModo(string $modo): string
    {
        $modo = trim($modo);
        if (! in_array($modo, LibroDiarioAgrupacionConfig::modos(), true)) {
            return LibroDiarioAgrupacionConfig::MODO_POR_OPERACION;
        }

        return $modo;
    }

    public static function etiquetaModo(string $modo): string
    {
        return match (self::normalizarModo($modo)) {
            LibroDiarioAgrupacionConfig::MODO_RESUMIDO_MENSUAL => 'Resumido mensual',
            LibroDiarioAgrupacionConfig::MODO_RESUMIDO_ANUAL => 'Resumido anual',
            default => 'Por operación',
        };
    }

    /**
     * Persiste criterios (empresa null = globales).
     *
     * @param  array<string, array{modo?: string, separar_por_moneda?: bool|int|string}>  $criterios
     */
    public static function guardar(?int $empresaId, array $criterios): void
    {
        foreach (array_keys(LibroDiarioModuloSupport::etiquetas()) as $modulo) {
            $dato = $criterios[$modulo] ?? [];
            $modo = self::normalizarModo((string) ($dato['modo'] ?? LibroDiarioAgrupacionConfig::MODO_POR_OPERACION));
            $separar = ! empty($dato['separar_por_moneda']);

            $q = LibroDiarioAgrupacionConfig::query()->where('modulo', $modulo);
            if ($empresaId === null || $empresaId <= 0) {
                $q->whereNull('empresa_id');
                $empresaId = null;
            } else {
                $q->where('empresa_id', $empresaId);
            }

            $fila = $q->first();
            if ($fila === null) {
                LibroDiarioAgrupacionConfig::query()->create([
                    'empresa_id' => $empresaId,
                    'modulo' => $modulo,
                    'modo' => $modo,
                    'separar_por_moneda' => $separar,
                ]);
                continue;
            }

            $fila->fill([
                'modo' => $modo,
                'separar_por_moneda' => $separar,
            ])->save();
        }
    }

    /**
     * @return Collection<int, LibroDiarioAgrupacionConfig>
     */
    public static function filasParaEdicion(?int $empresaId): Collection
    {
        $criterios = self::criteriosParaEmpresa($empresaId);
        $out = collect();
        foreach (LibroDiarioModuloSupport::etiquetas() as $codigo => $etiqueta) {
            $out->push((object) [
                'modulo' => $codigo,
                'etiqueta' => $etiqueta,
                'modo' => $criterios[$codigo]['modo'],
                'separar_por_moneda' => $criterios[$codigo]['separar_por_moneda'],
            ]);
        }

        return $out;
    }
}
