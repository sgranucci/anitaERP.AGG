<?php

namespace App\Support\Compras;

use App\Models\Compras\Concepto_Ivacompra;
use App\Models\Configuracion\Condicioniva;
use App\Support\Configuracion\CondicionivaLetraComprasSupport;

/**
 * Factura A de un RI con neto gravado (G) debe discriminar IVA (I).
 * No aplica si solo hay percepción, exento/no gravado u otros conceptos sin G.
 */
final class ComprobanteProveedorFacturaARiIvaSupport
{
    public const TOLERANCIA = 0.01;

    /**
     * @param  list<array{concepto_ivacompra_id?: int, monto?: float|int|string|null}>  $lineas
     * @param  array<int, array{tipoconcepto?: string, codigo?: string}>|array<int, string>|null  $metaPorConceptoId
     *                                                                                          string = solo tipoconcepto; array = tipoconcepto+codigo
     */
    public static function mensajeSiFaltaIva(
        string $letra,
        ?Condicioniva $condicioniva,
        array $lineas,
        ?array $metaPorConceptoId = null,
    ): ?string {
        if (strtoupper(substr(trim($letra), 0, 1)) !== 'A') {
            return null;
        }

        if (! self::esResponsableInscripto($condicioniva)) {
            return null;
        }

        $meta = self::resolverMetaConceptos($lineas, $metaPorConceptoId);
        if (self::sumaPorTipoAbsoluta($lineas, $meta, 'G') < self::TOLERANCIA) {
            return null;
        }

        if (self::sumaPorTipoAbsoluta($lineas, $meta, 'I') >= self::TOLERANCIA) {
            return null;
        }

        $nombre = trim((string) ($condicioniva->nombre ?? 'Responsable Inscripto'));

        return 'Factura A de proveedor '.$nombre.' con gravado y sin IVA discriminado (concepto tipo I). '
            .'Cargá el IVA 21%/10,5% en el concepto de IVA correspondiente; '
            .'no lo pongas en percepción ni dejes el importe en cero.';
    }

    public static function esResponsableInscripto(?Condicioniva $condicioniva): bool
    {
        if ($condicioniva === null) {
            return false;
        }

        if (CondicionivaLetraComprasSupport::esMonotributo($condicioniva)
            || CondicionivaLetraComprasSupport::esExento($condicioniva)) {
            return false;
        }

        $nombre = mb_strtolower(trim((string) ($condicioniva->nombre ?? '')));
        if (str_contains($nombre, 'responsable inscripto')) {
            return true;
        }

        return CondicionivaLetraComprasSupport::letra($condicioniva) === 'A';
    }

    /**
     * @param  list<array{concepto_ivacompra_id?: int, monto?: float|int|string|null}>  $lineas
     * @param  array<int, array{tipoconcepto?: string, codigo?: string}>|array<int, string>|null  $metaPorConceptoId
     */
    public static function sumaIvaAbsoluta(array $lineas, ?array $metaPorConceptoId = null): float
    {
        return self::sumaPorTipoAbsoluta(
            $lineas,
            self::resolverMetaConceptos($lineas, $metaPorConceptoId),
            'I',
        );
    }

    /**
     * @param  list<array{concepto_ivacompra_id?: int, monto?: float|int|string|null}>  $lineas
     * @param  array<int, array{tipoconcepto: string, codigo: string}>  $meta
     */
    public static function sumaPorTipoAbsoluta(array $lineas, array $meta, string $tipoBuscado): float
    {
        $tipoBuscado = strtoupper($tipoBuscado);
        $suma = 0.0;
        foreach ($lineas as $linea) {
            $id = (int) ($linea['concepto_ivacompra_id'] ?? 0);
            if ($id <= 0 || ! isset($meta[$id])) {
                continue;
            }
            $tipo = strtoupper(trim((string) ($meta[$id]['tipoconcepto'] ?? '')));
            // G = neto gravado. E/N (exento, no gravado, monotributo) no disparan el control.
            if ($tipo !== $tipoBuscado) {
                continue;
            }
            $suma += abs((float) ($linea['monto'] ?? 0));
        }

        return round($suma, 2);
    }

    /**
     * @param  list<array{concepto_ivacompra_id?: int, monto?: float|int|string|null}>  $lineas
     * @param  array<int, array{tipoconcepto?: string, codigo?: string}>|array<int, string>|null  $metaPorConceptoId
     * @return array<int, array{tipoconcepto: string, codigo: string}>
     */
    private static function resolverMetaConceptos(array $lineas, ?array $metaPorConceptoId): array
    {
        if ($metaPorConceptoId !== null) {
            $out = [];
            foreach ($metaPorConceptoId as $id => $meta) {
                if (is_string($meta)) {
                    $out[(int) $id] = ['tipoconcepto' => $meta, 'codigo' => ''];
                    continue;
                }
                $out[(int) $id] = [
                    'tipoconcepto' => (string) ($meta['tipoconcepto'] ?? ''),
                    'codigo' => (string) ($meta['codigo'] ?? ''),
                ];
            }

            return $out;
        }

        $ids = [];
        foreach ($lineas as $linea) {
            $id = (int) ($linea['concepto_ivacompra_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = true;
            }
        }
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (Concepto_Ivacompra::query()->whereIn('id', array_keys($ids))->get(['id', 'tipoconcepto', 'codigo']) as $concepto) {
            $out[(int) $concepto->id] = [
                'tipoconcepto' => (string) ($concepto->tipoconcepto ?? ''),
                'codigo' => (string) ($concepto->codigo ?? ''),
            ];
        }

        return $out;
    }
}
