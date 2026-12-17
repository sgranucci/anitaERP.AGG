<?php

namespace App\Support\Ventas;

use App\Models\Stock\Articulo;
use App\Models\Ventas\Cliente_Articulo_Suspendido;
use App\Support\Configuracion\EntornoEmpresaSupport;

/**
 * Artículos que un cliente no puede pedir, remitir ni facturar.
 * Se cargan en la solapa del cliente y, en El Bierzo, viven en stksuspcli.
 */
final class ClienteArticuloSuspendidoSupport
{
    public static function aplica(): bool
    {
        return EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * @return list<int>
     */
    public static function idsSuspendidos(int $clienteId): array
    {
        if (! self::aplica() || $clienteId <= 0) {
            return [];
        }

        return Cliente_Articulo_Suspendido::query()
            ->where('cliente_id', $clienteId)
            ->pluck('articulo_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    public static function mensajeSiSuspendido(int $clienteId, int $articuloId, string $sku = '', string $descripcion = ''): ?string
    {
        if (! self::aplica() || $clienteId <= 0 || $articuloId <= 0) {
            return null;
        }

        $suspendido = Cliente_Articulo_Suspendido::query()
            ->where('cliente_id', $clienteId)
            ->where('articulo_id', $articuloId)
            ->exists();

        if (! $suspendido) {
            return null;
        }

        return self::mensaje($sku, $descripcion);
    }

    /**
     * @param  mixed  $articuloIds
     * @param  mixed  $skus
     * @return array{error: string}|null
     */
    public static function validarLineas(int $clienteId, mixed $articuloIds, mixed $skus = null): ?array
    {
        if (! self::aplica() || $clienteId <= 0) {
            return null;
        }

        $ids = is_array($articuloIds) ? array_values($articuloIds) : [];
        $codigos = is_array($skus) ? $skus : [];
        $suspendidos = array_fill_keys(self::idsSuspendidos($clienteId), true);
        if ($suspendidos === []) {
            return null;
        }

        $encontrados = [];
        foreach ($ids as $i => $articuloId) {
            $articuloId = (int) $articuloId;
            if ($articuloId <= 0 || isset($encontrados[$articuloId]) || ! isset($suspendidos[$articuloId])) {
                continue;
            }
            $encontrados[$articuloId] = trim((string) ($codigos[$i] ?? ''));
        }

        if ($encontrados === []) {
            return null;
        }

        $maestros = Articulo::query()
            ->whereIn('id', array_keys($encontrados))
            ->get(['id', 'sku', 'descripcion'])
            ->keyBy('id');

        $etiquetas = [];
        foreach ($encontrados as $articuloId => $sku) {
            $maestro = $maestros->get($articuloId);
            $codigo = $sku !== '' ? $sku : trim((string) ($maestro->sku ?? ''));
            $descripcion = trim((string) ($maestro->descripcion ?? ''));
            $etiquetas[] = self::etiqueta($codigo, $descripcion);
        }

        return ['error' => self::mensajeLista($etiquetas)];
    }

    public static function mensaje(string $sku, string $descripcion): string
    {
        return self::mensajeLista([self::etiqueta($sku, $descripcion)]);
    }

    /**
     * @param  list<string>  $etiquetas
     */
    private static function mensajeLista(array $etiquetas): string
    {
        $etiquetas = array_values(array_filter($etiquetas, static fn (string $etiqueta) => $etiqueta !== ''));
        if ($etiquetas === []) {
            $etiquetas = ['indicado'];
        }

        $lista = implode('; ', $etiquetas);

        return count($etiquetas) === 1
            ? 'El artículo '.$lista.' está suspendido para este cliente y no se puede cargar en pedidos, remitos ni facturas.'
            : 'Hay artículos suspendidos para este cliente ('.$lista.') y no se pueden cargar en pedidos, remitos ni facturas.';
    }

    private static function etiqueta(string $sku, string $descripcion): string
    {
        $codigo = trim($sku);
        $desc = trim($descripcion);
        if ($codigo !== '' && $desc !== '') {
            return $codigo.' — '.$desc;
        }

        return $codigo !== '' ? $codigo : $desc;
    }
}
