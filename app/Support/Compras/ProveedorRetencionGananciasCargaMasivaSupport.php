<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Proveedor;

/**
 * Fase 3: aplica propuestas del control de ganancias al ABM (solo Activos por defecto).
 * No toca tipificados Factura A con leyenda ni acciones alta_pendiente.
 */
final class ProveedorRetencionGananciasCargaMasivaSupport
{
    /**
     * @param  array<string, mixed>  $fila  fila de ProveedorControlGananciasValidacionSupport::armarFila
     * @return array{aplica: bool, motivo: string|null}
     */
    public static function evaluarFila(array $fila): array
    {
        if (! empty($fila['retencion_factura_a_leyenda'])) {
            return ['aplica' => false, 'motivo' => 'tipificado_factura_a_leyenda'];
        }

        if (($fila['retencion_propuesta_accion'] ?? null) === 'alta_pendiente') {
            return ['aplica' => false, 'motivo' => 'alta_pendiente'];
        }

        $codigoProp = trim((string) ($fila['retencion_propuesta_codigo'] ?? ''));
        $origen = (string) ($fila['retencion_propuesta_origen'] ?? '');

        if ($codigoProp === '') {
            return ['aplica' => false, 'motivo' => 'sin_propuesta'];
        }

        if (in_array($origen, ['fallback_abm', 'sin_consulta_arca'], true)) {
            return ['aplica' => false, 'motivo' => 'sin_padron'];
        }

        $idProp = (int) ($fila['retencion_propuesta_id'] ?? 0);
        if ($idProp <= 0) {
            return ['aplica' => false, 'motivo' => 'propuesta_sin_id'];
        }

        $idAct = (int) ($fila['retencion_actual_id'] ?? 0);
        $retieneProp = self::retienePropuesto($fila);
        $condicionProp = self::condicionPropuesta($fila);
        $retieneAct = (string) ($fila['retieneganancia'] ?? '');
        $condicionAct = (string) ($fila['condicionganancia'] ?? '');

        if ($idProp === $idAct && $retieneProp === $retieneAct && $condicionProp === $condicionAct) {
            return ['aplica' => false, 'motivo' => 'sin_cambio'];
        }

        return ['aplica' => true, 'motivo' => null];
    }

    /**
     * @param  array<string, mixed>  $fila
     * @return array{retencionganancia_id: int, retieneganancia: string, condicionganancia: string}|null
     */
    public static function valoresAbm(array $fila): ?array
    {
        if (! self::evaluarFila($fila)['aplica']) {
            return null;
        }

        return [
            'retencionganancia_id' => (int) $fila['retencion_propuesta_id'],
            'retieneganancia' => self::retienePropuesto($fila),
            'condicionganancia' => self::condicionPropuesta($fila),
        ];
    }

    /**
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    public static function aplicarFila(array $fila, bool $ejecutar): array
    {
        $eval = self::evaluarFila($fila);
        $base = [
            'proveedor_id' => (int) ($fila['proveedor_id'] ?? 0),
            'codigo' => (string) ($fila['codigo'] ?? ''),
            'razon_social' => (string) ($fila['razon_social'] ?? ''),
            'aplica' => $eval['aplica'],
            'motivo' => $eval['motivo'],
            'codigo_actual' => (string) ($fila['retencion_actual_codigo'] ?? ''),
            'codigo_propuesto' => (string) ($fila['retencion_propuesta_codigo'] ?? ''),
            'origen' => (string) ($fila['retencion_propuesta_origen'] ?? ''),
            'actualizado' => false,
        ];

        if (! $eval['aplica']) {
            return $base;
        }

        $valores = self::valoresAbm($fila);
        if ($valores === null) {
            return $base;
        }

        $base['valores'] = $valores;
        if (! $ejecutar) {
            return $base;
        }

        $id = (int) ($fila['proveedor_id'] ?? 0);
        if ($id <= 0) {
            $base['motivo'] = 'sin_proveedor_id';
            $base['aplica'] = false;

            return $base;
        }

        $updated = Proveedor::query()->whereKey($id)->update($valores);
        $base['actualizado'] = $updated > 0;

        return $base;
    }

    /** @param  array<string, mixed>  $fila */
    private static function retienePropuesto(array $fila): string
    {
        $v = $fila['retencion_propuesta_retiene'] ?? null;
        if ($v !== null && $v !== '') {
            return (string) $v;
        }

        return 'S';
    }

    /** @param  array<string, mixed>  $fila */
    private static function condicionPropuesta(array $fila): string
    {
        $v = $fila['retencion_propuesta_condicion'] ?? null;
        if ($v !== null && $v !== '') {
            return (string) $v;
        }

        // Mono / sin retención → N; resto Inscripto.
        $codigo = trim((string) ($fila['retencion_propuesta_codigo'] ?? ''));
        if ($codigo === ProveedorImpuestosRetencionRules::CODIGO_SIN_RETENCION || $codigo === '0') {
            return 'N';
        }

        return 'I';
    }
}
