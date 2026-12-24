<?php

namespace App\Support\Ordenventa;

use App\Models\Configuracion\Impuesto;
use App\Models\Ordenventa\Concepto_Ordenventa;

/**
 * Tipo de IVA de un concepto de orden de venta.
 * No Gravado no es una alícuota: viaja como tratamiento_fiscal.
 */
class ConceptoOrdenventaIvaSupport
{
    public const TRATAMIENTO_NO_GRAVADO = 'nogravado';

    public const OPCION_NO_GRAVADO = 'nogravado';

    public static function incluyePercepcionIva(?Concepto_Ordenventa $concepto): bool
    {
        if ($concepto === null) {
            return true;
        }

        if (! array_key_exists('incluye_percepcion_iva', $concepto->getAttributes())
            && $concepto->incluye_percepcion_iva === null) {
            return true;
        }

        return (bool) $concepto->incluye_percepcion_iva;
    }

    public static function incluyePercepcionIibb(?Concepto_Ordenventa $concepto): bool
    {
        if ($concepto === null) {
            return true;
        }

        if (! array_key_exists('incluye_percepcion_iibb', $concepto->getAttributes())
            && $concepto->incluye_percepcion_iibb === null) {
            return true;
        }

        return (bool) $concepto->incluye_percepcion_iibb;
    }

    public static function impuestoIdPorDefecto(): int
    {
        $id = (int) config('ordenventa.IMPUESTO_ID', 3);

        return $id > 0 ? $id : 3;
    }

    public static function idExento(): int
    {
        $exento = Impuesto::query()
            ->soloNacionales()
            ->where('valor', 0)
            ->where('nombre', 'Exento')
            ->orderBy('id')
            ->first();

        if (! $exento instanceof Impuesto) {
            $exento = Impuesto::query()
                ->soloNacionales()
                ->where('valor', 0)
                ->orderBy('id')
                ->first();
        }

        return $exento instanceof Impuesto ? (int) $exento->id : 1;
    }

    /**
     * @return array{impuesto_id: int, tratamiento_fiscal: string}
     */
    public static function desdeConcepto(?Concepto_Ordenventa $concepto): array
    {
        $impuestoId = (int) ($concepto->impuesto_id ?? 0);
        if ($impuestoId <= 0) {
            $impuestoId = self::impuestoIdPorDefecto();
        }

        $tratamiento = strtolower(trim((string) ($concepto->tratamiento_fiscal ?? '')));
        if ($tratamiento !== self::TRATAMIENTO_NO_GRAVADO) {
            $tratamiento = '';
        }

        if ($tratamiento === self::TRATAMIENTO_NO_GRAVADO && $impuestoId <= 0) {
            $impuestoId = self::idExento();
        }

        return [
            'impuesto_id' => $impuestoId,
            'tratamiento_fiscal' => $tratamiento,
        ];
    }

    /**
     * @return array{impuesto_id: int, tratamiento_fiscal: string|null}
     */
    public static function desdeOpcionFormulario(string $opcion, ?int $impuestoExentoId = null, ?int $impuestoDefaultId = null): array
    {
        $opcion = strtolower(trim($opcion));
        $defaultId = $impuestoDefaultId ?? self::impuestoIdPorDefecto();

        if ($opcion === self::OPCION_NO_GRAVADO) {
            return [
                'impuesto_id' => $impuestoExentoId ?? self::idExento(),
                'tratamiento_fiscal' => self::TRATAMIENTO_NO_GRAVADO,
            ];
        }

        $id = (int) $opcion;

        return [
            'impuesto_id' => $id > 0 ? $id : $defaultId,
            'tratamiento_fiscal' => null,
        ];
    }

    public static function opcionFormulario(?Concepto_Ordenventa $concepto, mixed $old = null): string
    {
        if ($old !== null && $old !== '') {
            return (string) $old;
        }

        $datos = self::desdeConcepto($concepto);
        if ($datos['tratamiento_fiscal'] === self::TRATAMIENTO_NO_GRAVADO) {
            return self::OPCION_NO_GRAVADO;
        }

        return (string) $datos['impuesto_id'];
    }

    public static function etiqueta(?Concepto_Ordenventa $concepto): string
    {
        $datos = self::desdeConcepto($concepto);
        if ($datos['tratamiento_fiscal'] === self::TRATAMIENTO_NO_GRAVADO) {
            return 'No Gravado';
        }

        $nombre = trim((string) ($concepto?->impuesto?->nombre ?? ''));
        if ($nombre !== '') {
            return $nombre;
        }

        $impuesto = Impuesto::query()->find($datos['impuesto_id']);

        return $impuesto instanceof Impuesto ? (string) $impuesto->nombre : 'Iva al 21%';
    }

    public static function etiquetaOpcion(string $opcion, iterable $impuestos): string
    {
        if (strtolower(trim($opcion)) === self::OPCION_NO_GRAVADO) {
            return 'No Gravado';
        }

        $id = (int) $opcion;
        foreach ($impuestos as $impuesto) {
            if ((int) ($impuesto->id ?? 0) === $id) {
                return (string) ($impuesto->nombre ?? '');
            }
        }

        return '';
    }
}
