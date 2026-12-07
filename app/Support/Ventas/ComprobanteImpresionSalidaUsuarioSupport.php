<?php

namespace App\Support\Ventas;

use App\Repositories\Configuracion\SeteosalidaRepositoryInterface;
use App\Support\Configuracion\SalidaImpresionFallbackSupport;
use App\Support\Configuracion\SeteoSalidaProgramaSupport;
use Illuminate\Support\Facades\Auth;

/**
 * Impresora del usuario para copias de papel de la sesión (sin salida fija en el programa).
 */
final class ComprobanteImpresionSalidaUsuarioSupport
{
    public static function programaUnificado(): string
    {
        return SeteoSalidaProgramaSupport::VENTAS_COMPROBANTES;
    }

    public static function programaPorFormulario(string $formulario): string
    {
        return match ($formulario) {
            ComprobanteImpresionFormulario::PEDIDO => SeteoSalidaProgramaSupport::VENTAS_PEDIDO,
            ComprobanteImpresionFormulario::REMITO,
            ComprobanteImpresionFormulario::COT => SeteoSalidaProgramaSupport::VENTAS_REMITO,
            default => SeteoSalidaProgramaSupport::VENTAS_FACTURA,
        };
    }

    /**
     * Orden: unificado, el del formulario, y cualquier seteo viejo de factura/remito/pedido.
     *
     * @return list<string>
     */
    public static function programasBusqueda(?string $formulario = null): array
    {
        $programas = [self::programaUnificado()];
        if ($formulario !== null && $formulario !== '') {
            $programas[] = self::programaPorFormulario($formulario);
        }
        $programas[] = SeteoSalidaProgramaSupport::VENTAS_FACTURA;
        $programas[] = SeteoSalidaProgramaSupport::VENTAS_REMITO;
        $programas[] = SeteoSalidaProgramaSupport::VENTAS_PEDIDO;

        return array_values(array_unique($programas));
    }

    public static function heredaImpresoraUsuario(array $linea): bool
    {
        if ((int) ($linea['salida_id'] ?? 0) > 0) {
            return false;
        }

        $medio = (string) ($linea['medio'] ?? 'IMPRESORA');

        return $medio !== 'ARCHIVO' && $medio !== 'MAIL';
    }

    /**
     * @return array{programa: string, salida_id: int|null, nombre: ?string, ubicacion: string}
     */
    public static function resumenImpresora(?int $usuarioId = null, ?string $formulario = null): array
    {
        $usuarioId = $usuarioId ?? (Auth::id() ? (int) Auth::id() : null);
        $seteo = self::seteoUsuario($usuarioId, $formulario);
        $salida = $seteo?->salidas;

        return [
            'programa' => self::programaUnificado(),
            'salida_id' => $salida?->id ? (int) $salida->id : null,
            'nombre' => $salida?->nombre,
            'ubicacion' => trim((string) ($salida?->ubicacion ?? '')),
        ];
    }

    public static function tieneImpresoraAsignada(?int $usuarioId = null, ?string $formulario = null): bool
    {
        return (int) (self::resumenImpresora($usuarioId, $formulario)['salida_id'] ?? 0) > 0;
    }

    /**
     * Tilde de Configura salida del usuario que está facturando.
     * El papel de la sesión sale por la impresora de ese mismo seteo.
     */
    public static function usuarioActualDisparaAlGrabar(): bool
    {
        $usuarioId = (int) (session('usuario_id') ?: 0);
        if ($usuarioId <= 0) {
            $usuarioId = Auth::id() ? (int) Auth::id() : 0;
        }

        return self::disparaAlGrabar($usuarioId);
    }

    public static function disparaAlGrabar(?int $usuarioId): bool
    {
        if (! $usuarioId || $usuarioId <= 0) {
            return false;
        }

        $repo = app(SeteosalidaRepositoryInterface::class);
        $unificado = $repo->buscaSeteo($usuarioId, self::programaUnificado());
        if ($unificado) {
            return (bool) $unificado->disparar_al_grabar;
        }

        $factura = $repo->buscaSeteo($usuarioId, SeteoSalidaProgramaSupport::VENTAS_FACTURA);

        return (bool) ($factura?->disparar_al_grabar);
    }

    private static function seteoUsuario(?int $usuarioId, ?string $formulario = null): mixed
    {
        if (! $usuarioId) {
            return null;
        }

        $repo = app(SeteosalidaRepositoryInterface::class);
        foreach (self::programasBusqueda($formulario) as $programa) {
            $seteo = $repo->buscaSeteo($usuarioId, $programa);
            if ($seteo?->salidas && SalidaImpresionFallbackSupport::comandoPdfCompatible($seteo->salidas)) {
                return $seteo;
            }
        }

        $fallback = $repo->buscaSeteo($usuarioId, self::programaUnificado());
        if ($fallback?->salidas && SalidaImpresionFallbackSupport::comandoPdfCompatible($fallback->salidas)) {
            return $fallback;
        }

        return null;
    }
}
