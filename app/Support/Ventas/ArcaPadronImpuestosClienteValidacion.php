<?php

namespace App\Support\Ventas;

use App\Models\Configuracion\Condicioniva;
use App\Support\Configuracion\CondicionivaLetraComprasSupport;

/**
 * Valida impuestos del padrón ARCA (constancia de inscripción) según condición IVA del cliente.
 */
final class ArcaPadronImpuestosClienteValidacion
{
    public const ESTADO_IMPUESTO_ACTIVO = 'AC';

    /**
     * Condiciones IVA que exigen consulta padrón (RI, Monotributo, Baja de impuestos).
     * Monotributo: cualquier condición cuyo nombre/id sea mono (clientes id 4 o proveedores id 8).
     */
    public static function aplicaParaCondicionIva(?int $condicionivaId): bool
    {
        $condicionivaId = $condicionivaId > 0 ? $condicionivaId : null;
        if ($condicionivaId === null) {
            return false;
        }

        $riId = (int) config('arca.padron_validacion_cliente.condicioniva_responsable_inscripto_id', 1);
        $bajaId = (int) config('arca.padron_validacion_cliente.condicioniva_baja_impuestos_id', 7);

        if (in_array($condicionivaId, [$riId, $bajaId], true)) {
            return true;
        }

        return self::esCondicionMonotributo($condicionivaId);
    }

    /**
     * @param  array<string, mixed>  $padronData  Respuesta normalizada de ConstanciaInscripcionService
     * @return array{
     *     aplica: bool,
     *     ok: bool,
     *     mensaje: string|null,
     *     detalles: list<string>,
     *     debe_suspender: bool,
     *     condicioniva_id: int|null
     * }
     */
    public static function validar(?int $condicionivaId, array $padronData): array
    {
        $condicionivaId = $condicionivaId > 0 ? $condicionivaId : null;

        if (! self::aplicaParaCondicionIva($condicionivaId)) {
            return [
                'aplica' => false,
                'ok' => true,
                'mensaje' => null,
                'detalles' => [],
                'debe_suspender' => false,
                'condicioniva_id' => $condicionivaId,
            ];
        }

        if (! empty($padronData['error'])) {
            return [
                'aplica' => true,
                'ok' => false,
                'mensaje' => 'Problemas en ARCA: '.(string) $padronData['error'],
                'detalles' => self::mensajesWsBloques($padronData),
                // Un fallo de consulta no es un hallazgo fiscal: no suspende.
                'debe_suspender' => false,
                'condicioniva_id' => $condicionivaId,
            ];
        }

        $impuestos = is_array($padronData['impuestos'] ?? null) ? $padronData['impuestos'] : [];
        $datosMonotributo = is_array($padronData['datosMonotributo'] ?? null) ? $padronData['datosMonotributo'] : null;
        $mensajesWs = self::mensajesWsBloques($padronData);

        $riId = (int) config('arca.padron_validacion_cliente.condicioniva_responsable_inscripto_id', 1);
        $bajaId = (int) config('arca.padron_validacion_cliente.condicioniva_baja_impuestos_id', 7);

        if ($condicionivaId === $riId) {
            return self::validarResponsableInscripto($impuestos, $condicionivaId, $mensajesWs);
        }

        if ($condicionivaId === $bajaId) {
            return self::validarBajaImpuestos($impuestos, $datosMonotributo, $condicionivaId, $mensajesWs);
        }

        return self::validarMonotributo($impuestos, $datosMonotributo, $condicionivaId, $mensajesWs);
    }

    /**
     * Mensajes del WS en bloques régimen general / monotributo (ej. incumplimientos DDJJ).
     *
     * @param  array<string, mixed>  $padronData
     * @return list<string>
     */
    public static function mensajesWsBloques(array $padronData): array
    {
        $out = [];
        foreach (['error_regimen_general', 'error_monotributo'] as $clave) {
            $texto = trim((string) ($padronData[$clave] ?? ''));
            if ($texto !== '') {
                $out[] = $texto;
            }
        }

        return $out;
    }

    /**
     * Motivo principal: mensaje del WS si existe; si no, el texto interno de validación.
     *
     * @param  list<string>  $mensajesWs
     */
    private static function mensajeProblema(string $fallbackInterno, array $mensajesWs): string
    {
        if ($mensajesWs !== []) {
            return 'Problemas en ARCA: '.$mensajesWs[0];
        }

        return $fallbackInterno;
    }

    /**
     * @param  list<string>  $detalles
     * @param  list<string>  $mensajesWs
     * @return list<string>
     */
    private static function detallesConWs(array $detalles, array $mensajesWs): array
    {
        if ($mensajesWs === []) {
            return $detalles;
        }

        $prefijados = [];
        foreach ($mensajesWs as $msg) {
            $prefijados[] = 'ARCA WS: '.$msg;
        }

        return array_values(array_unique(array_merge($prefijados, $detalles)));
    }

    private static function esCondicionMonotributo(int $condicionivaId): bool
    {
        $monoClienteId = (int) config('arca.padron_validacion_cliente.condicioniva_monotributo_id', 4);
        $monoProveedorId = (int) config('arca.padron_validacion_proveedor.condicioniva_monotributo_id', 4);
        if (in_array($condicionivaId, [$monoClienteId, $monoProveedorId], true)) {
            return true;
        }

        $condicion = Condicioniva::query()->find($condicionivaId);

        return CondicionivaLetraComprasSupport::esMonotributo($condicion);
    }

    /**
     * Baja de impuestos: el padrón no debe tener IVA ni Monotributo activos.
     *
     * @param  list<array<string, mixed>>  $impuestos
     * @param  array<string, mixed>|null  $datosMonotributo
     * @return array{aplica: bool, ok: bool, mensaje: string|null, detalles: list<string>, debe_suspender: bool, condicioniva_id: int}
     */
    /**
     * @param  list<string>  $mensajesWs
     */
    private static function validarBajaImpuestos(
        array $impuestos,
        ?array $datosMonotributo,
        int $condicionivaId,
        array $mensajesWs = [],
    ): array {
        $ivaId = (int) config('arca.padron_validacion_cliente.impuesto_iva_id', 30);
        $monoId = (int) config('arca.padron_validacion_cliente.impuesto_monotributo_id', 20);
        $detalles = [];

        $ivaActivo = self::tieneImpuestoActivo($impuestos, $ivaId);
        $monoEnBloqueMono = self::tieneImpuestoActivo($impuestos, $monoId, 'monotributo');
        $monoEnRegimen = self::tieneImpuestoActivo($impuestos, $monoId, 'regimen_general');
        $tieneCategoria = is_array($datosMonotributo)
            && ! empty($datosMonotributo['categoriaMonotributo']['idCategoria']);
        $monoActivo = $monoEnBloqueMono || $monoEnRegimen || $tieneCategoria;

        if ($ivaActivo) {
            $detalles[] = self::mensajeImpuestoFaltante($impuestos, $ivaId, 'IVA');
        }
        if ($monoActivo) {
            if ($monoEnBloqueMono) {
                $detalles[] = self::mensajeImpuestoFaltante($impuestos, $monoId, 'Monotributo', 'monotributo');
            }
            if ($monoEnRegimen) {
                $detalles[] = self::mensajeImpuestoFaltante($impuestos, $monoId, 'Monotributo', 'regimen_general');
            }
            if ($tieneCategoria) {
                $detalles[] = 'Figura categoría monotributo activa en ARCA.';
            }
        }

        if ($ivaActivo || $monoActivo) {
            return [
                'aplica' => true,
                'ok' => false,
                'mensaje' => self::mensajeProblema(
                    'Problemas en ARCA: el cliente figura con condición IVA Baja de Impuestos, pero el padrón muestra impuestos activos.',
                    $mensajesWs
                ),
                'detalles' => self::detallesConWs($detalles, $mensajesWs),
                'debe_suspender' => false,
                'condicioniva_id' => $condicionivaId,
            ];
        }

        $detallesBaja = [
            'No figura IVA (id '.$ivaId.') ni Monotributo (id '.$monoId.') activos (estado '
            .self::ESTADO_IMPUESTO_ACTIVO.') en el padrón.',
        ];

        return [
            'aplica' => true,
            'ok' => false,
            'mensaje' => self::mensajeProblema(
                'Padrón ARCA: el contribuyente no tiene impuestos activos (baja de impuestos en AFIP/ARCA).',
                $mensajesWs
            ),
            'detalles' => self::detallesConWs($detallesBaja, $mensajesWs),
            'debe_suspender' => true,
            'condicioniva_id' => $condicionivaId,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $impuestos
     * @return array{aplica: bool, ok: bool, mensaje: string|null, detalles: list<string>, debe_suspender: bool, condicioniva_id: int}
     */
    /**
     * @param  list<string>  $mensajesWs
     */
    private static function validarResponsableInscripto(
        array $impuestos,
        int $condicionivaId,
        array $mensajesWs = [],
    ): array {
        $ivaId = (int) config('arca.padron_validacion_cliente.impuesto_iva_id', 30);
        $detalles = [];

        if (! self::tieneImpuestoActivo($impuestos, $ivaId)) {
            $detalles[] = self::mensajeImpuestoFaltante($impuestos, $ivaId, 'IVA');

            return [
                'aplica' => true,
                'ok' => false,
                'mensaje' => self::mensajeProblema(
                    'Problemas en ARCA: el cliente no tiene impuestos activos. Falta el impuesto IVA (id '.$ivaId.') con estado '
                    .self::ESTADO_IMPUESTO_ACTIVO.' en el padrón.',
                    $mensajesWs
                ),
                'detalles' => self::detallesConWs($detalles, $mensajesWs),
                'debe_suspender' => true,
                'condicioniva_id' => $condicionivaId,
            ];
        }

        return [
            'aplica' => true,
            'ok' => true,
            'mensaje' => null,
            'detalles' => [],
            'debe_suspender' => false,
            'condicioniva_id' => $condicionivaId,
        ];
    }

    /**
     * Monotributo: impuesto Monotributo (20) activo en datosMonotributo y en régimen general.
     *
     * @param  list<array<string, mixed>>  $impuestos
     * @param  array<string, mixed>|null  $datosMonotributo
     * @return array{aplica: bool, ok: bool, mensaje: string|null, detalles: list<string>, debe_suspender: bool, condicioniva_id: int}
     */
    /**
     * @param  list<string>  $mensajesWs
     */
    private static function validarMonotributo(
        array $impuestos,
        ?array $datosMonotributo,
        int $condicionivaId,
        array $mensajesWs = [],
    ): array {
        $monoId = (int) config('arca.padron_validacion_cliente.impuesto_monotributo_id', 20);
        $detalles = [];

        if ($datosMonotributo === null) {
            $detalles[] = 'No figuran datos de Monotributo en la respuesta de ARCA.';

            return [
                'aplica' => true,
                'ok' => false,
                'mensaje' => self::mensajeProblema(
                    'Problemas en ARCA: el cliente no tiene impuestos activos. No se encontró el bloque Monotributo en el padrón.',
                    $mensajesWs
                ),
                'detalles' => self::detallesConWs($detalles, $mensajesWs),
                'debe_suspender' => true,
                'condicioniva_id' => $condicionivaId,
            ];
        }

        $monoEnBloqueMono = self::tieneImpuestoActivo($impuestos, $monoId, 'monotributo');
        $monoEnRegimen = self::tieneImpuestoActivo($impuestos, $monoId, 'regimen_general');
        $tieneCategoria = ! empty($datosMonotributo['categoriaMonotributo']['idCategoria']);

        if (! $monoEnBloqueMono) {
            $detalles[] = self::mensajeImpuestoFaltante($impuestos, $monoId, 'Monotributo', 'monotributo');
        }
        if (! $monoEnRegimen && ! $tieneCategoria) {
            $detalles[] = self::mensajeImpuestoFaltante($impuestos, $monoId, 'Monotributo', 'regimen_general');
            $detalles[] = 'No figura categoría monotributo en ARCA.';
        }

        if (! $monoEnBloqueMono || (! $monoEnRegimen && ! $tieneCategoria)) {
            return [
                'aplica' => true,
                'ok' => false,
                'mensaje' => self::mensajeProblema(
                    'Problemas en ARCA: el cliente no tiene impuestos activos. Para Monotributo debe figurar '
                    .'el impuesto Monotributo (id '.$monoId.') activo (estado '.self::ESTADO_IMPUESTO_ACTIVO
                    .') en el bloque Monotributo y además en régimen general o con categoría monotributo registrada.',
                    $mensajesWs
                ),
                'detalles' => self::detallesConWs($detalles, $mensajesWs),
                'debe_suspender' => true,
                'condicioniva_id' => $condicionivaId,
            ];
        }

        return [
            'aplica' => true,
            'ok' => true,
            'mensaje' => null,
            'detalles' => [],
            'debe_suspender' => false,
            'condicioniva_id' => $condicionivaId,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $impuestos
     */
    public static function tieneImpuestoActivo(array $impuestos, int $idImpuesto, ?string $fuente = null): bool
    {
        $estadoActivo = (string) config('arca.padron_validacion_cliente.estado_impuesto_activo', self::ESTADO_IMPUESTO_ACTIVO);

        foreach ($impuestos as $imp) {
            if ((int) ($imp['idImpuesto'] ?? 0) !== $idImpuesto) {
                continue;
            }
            if ($fuente !== null && (string) ($imp['fuente'] ?? '') !== $fuente) {
                continue;
            }
            if (strtoupper((string) ($imp['estadoImpuesto'] ?? '')) === strtoupper($estadoActivo)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $impuestos
     */
    private static function mensajeImpuestoFaltante(
        array $impuestos,
        int $idImpuesto,
        string $etiqueta,
        ?string $fuente = null
    ): string {
        $fuenteTxt = $fuente ? ' ('.$fuente.')' : '';
        foreach ($impuestos as $imp) {
            if ((int) ($imp['idImpuesto'] ?? 0) !== $idImpuesto) {
                continue;
            }
            if ($fuente !== null && (string) ($imp['fuente'] ?? '') !== $fuente) {
                continue;
            }
            $estado = (string) ($imp['estadoImpuesto'] ?? 'sin estado');

            return $etiqueta.' (id '.$idImpuesto.')'.$fuenteTxt.': figura con estado '.$estado.' (se requiere '
                .self::ESTADO_IMPUESTO_ACTIVO.').';
        }

        return $etiqueta.' (id '.$idImpuesto.')'.$fuenteTxt.': no figura en el padrón.';
    }
}
