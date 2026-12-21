<?php

namespace App\Support\Compras;

use App\Models\Compras\Ordencompra;
use App\Models\Configuracion\Arbolaprobacion_Movimiento;
use App\Models\Configuracion\Arbolaprobacion_OcTrigger;
use App\Services\Configuracion\ArbolaprobacionService;
use App\Support\Configuracion\OcArbolTriggerCatalog;

/**
 * Bloqueo de paquete (factura / COM) al autorizar un legajo de Gastronomía desde la bandeja.
 */
final class OrdencompraLegajoAprobacionBandejaSupport
{
    public static function esMovimientoCircuitoLegajo(?Arbolaprobacion_Movimiento $mov): bool
    {
        if (! $mov || (int) ($mov->ordencompra_id ?? 0) <= 0) {
            return false;
        }
        if ((string) ($mov->circuito_oc ?? '') === ArbolaprobacionService::CIRCUITO_OC_CAMBIO_SECTOR) {
            return true;
        }
        $triggerId = (int) ($mov->arbolaprobacion_oc_trigger_id ?? 0);
        if ($triggerId <= 0) {
            return false;
        }
        $evento = Arbolaprobacion_OcTrigger::query()->whereKey($triggerId)->value('evento');

        return (string) $evento === OcArbolTriggerCatalog::EVENTO_CAMBIO_SECTOR;
    }

    /**
     * @return array{errores: list<string>, faltan_com: list<string>, aviso: string}|null
     */
    public static function bloqueoPaquete(?Ordencompra $oc): ?array
    {
        if (! $oc || ! $oc->id) {
            return null;
        }

        $gate = OrdencompraEnvioCuentasAPagarGateSupport::preflightCuentasAPagar($oc);
        if (! empty($gate['paquete_ok'])) {
            return null;
        }

        $errores = array_values(array_filter(array_map(
            static fn ($e) => self::adaptarErrorParaBandeja(trim((string) $e)),
            (array) ($gate['paquete_errores'] ?? $gate['errores'] ?? [])
        )));
        if ($errores === []) {
            return null;
        }

        $faltanCom = [];
        foreach ((array) ($gate['faltan_com'] ?? []) as $doc) {
            $etiqueta = trim((string) (is_array($doc) ? ($doc['etiqueta'] ?? '') : $doc));
            if ($etiqueta !== '') {
                $faltanCom[] = $etiqueta;
            }
        }

        return [
            'errores' => $errores,
            'faltan_com' => $faltanCom,
            'aviso' => self::mensajeAviso($errores, $faltanCom),
        ];
    }

    /**
     * @param  list<string>  $errores
     * @param  list<string>  $faltanCom
     */
    public static function mensajeAviso(array $errores, array $faltanCom = []): string
    {
        $base = implode(' ', $errores);
        if ($faltanCom !== []) {
            return 'No se puede aprobar este legajo: '.$base
                .' Pasalo a Compras para que asignen la COM.';
        }

        return 'No se puede aprobar este legajo: '.$base
            .' Pasalo a Compras para que completen el paquete.';
    }

    public static function adaptarErrorParaBandeja(string $error): string
    {
        $error = preg_replace(
            '/\s*Asigná la COM o marcá la factura como pendiente de entrega\.?/u',
            '',
            $error
        ) ?? $error;

        return trim($error);
    }

    /**
     * @param  array{errores?: list<string>, faltan_com?: list<string>}  $bloqueo
     */
    public static function motivoDevolucion(array $bloqueo, ?string $observacion = null): string
    {
        $obs = trim((string) $observacion);
        if ($obs !== '') {
            return $obs;
        }
        $faltan = array_values(array_filter(array_map('strval', (array) ($bloqueo['faltan_com'] ?? []))));
        if ($faltan !== []) {
            return 'Falta asignar COM a: '.implode(', ', $faltan).'.';
        }
        $errores = array_values(array_filter(array_map('strval', (array) ($bloqueo['errores'] ?? []))));

        return $errores !== []
            ? implode(' ', $errores)
            : 'Legajo incompleto: devolver a Compras.';
    }
}
