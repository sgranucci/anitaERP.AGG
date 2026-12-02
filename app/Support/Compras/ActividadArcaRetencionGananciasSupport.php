<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Actividad_Arca_Retencion_Ganancia;
use App\Models\Compras\Retencionganancia;

/**
 * Resuelve el mapeo actividad ARCA → retención de ganancias.
 *
 * Tipo persona: Ambos aplica a todos; profesiones liberales tienen H (CUIT 20/23/24/27)
 * y J (CUIT 30/33/34). Sin copia persistente del padrón: el caller trae idActividad/CUIT.
 */
final class ActividadArcaRetencionGananciasSupport
{
    /** Prefijos CUIT persona humana. */
    private const PREFIJOS_HUMANA = ['20', '23', '24', '27'];

    /** Prefijos CUIT persona jurídica. */
    private const PREFIJOS_JURIDICA = ['30', '33', '34'];

    /** @var array<string, Actividad_Arca_Retencion_Ganancia|null>|null */
    private static ?array $cacheFilas = null;

    /** @var array<string, array{id: int, codigo: string, nombre: string}>|null */
    private static ?array $catalogoRetencionPorCodigo = null;

    /**
     * @return array{
     *     encontrado: bool,
     *     origen: string,
     *     mensaje: string|null,
     *     actividad_id: int|null,
     *     tipo_persona: string|null,
     *     retiene: string|null,
     *     condicion_ganancia: string|null,
     *     accion: string|null,
     *     retencionganancia_id: int|null,
     *     codigo: string|null,
     *     nombre: string|null,
     *     observacion: string|null,
     *     fila_id: int|null
     * }
     */
    public static function resolver(?int $actividadId, ?string $cuit = null): array
    {
        $vacio = self::resultadoVacio($actividadId);

        if ($actividadId === null || $actividadId <= 0) {
            return array_merge($vacio, [
                'origen' => 'sin_actividad',
                'mensaje' => 'Sin actividad principal en constancia ARCA.',
            ]);
        }

        $tipo = self::tipoPersonaDesdeCuit($cuit);
        $fila = self::buscarFila($actividadId, $tipo);

        if ($fila === null) {
            return array_merge($vacio, [
                'origen' => 'actividad_sin_mapeo',
                'mensaje' => 'Actividad '.$actividadId.' sin código de retención mapeado.',
                'actividad_id' => $actividadId,
                'tipo_persona' => $tipo,
            ]);
        }

        $ret = $fila->retencionganancia;
        if ($fila->retencionganancia_id && $ret === null) {
            $ret = Retencionganancia::query()->find($fila->retencionganancia_id);
        }

        return [
            'encontrado' => true,
            'origen' => 'mapeo_tabla',
            'mensaje' => $fila->esAltaPendiente()
                ? (string) ($fila->observacion ?: 'Sin actividad económica: Estado Alta pendiente (bloquear pagos).')
                : null,
            'actividad_id' => (int) $fila->actividad_id,
            'tipo_persona' => (string) $fila->tipo_persona,
            'retiene' => $fila->retiene !== null ? (string) $fila->retiene : null,
            'condicion_ganancia' => $fila->condicion_ganancia !== null ? (string) $fila->condicion_ganancia : null,
            'accion' => (string) $fila->accion,
            'retencionganancia_id' => $ret ? (int) $ret->id : ($fila->retencionganancia_id ? (int) $fila->retencionganancia_id : null),
            'codigo' => $ret ? trim((string) $ret->codigo) : null,
            'nombre' => $ret ? (string) $ret->nombre : null,
            'observacion' => $fila->observacion !== null ? (string) $fila->observacion : null,
            'fila_id' => (int) $fila->id,
        ];
    }

    public static function tipoPersonaDesdeCuit(?string $cuit): string
    {
        $digitos = preg_replace('/\D+/', '', (string) $cuit) ?? '';
        if (strlen($digitos) < 2) {
            return Actividad_Arca_Retencion_Ganancia::TIPO_AMBOS;
        }

        $prefijo = substr($digitos, 0, 2);
        if (in_array($prefijo, self::PREFIJOS_HUMANA, true)) {
            return Actividad_Arca_Retencion_Ganancia::TIPO_HUMANA;
        }
        if (in_array($prefijo, self::PREFIJOS_JURIDICA, true)) {
            return Actividad_Arca_Retencion_Ganancia::TIPO_JURIDICA;
        }

        return Actividad_Arca_Retencion_Ganancia::TIPO_AMBOS;
    }

    public static function tipoPersonaDesdeEtiquetaExcel(?string $etiqueta): string
    {
        $t = mb_strtolower(trim((string) $etiqueta));
        if ($t === '' || $t === 'ambos') {
            return Actividad_Arca_Retencion_Ganancia::TIPO_AMBOS;
        }
        if (str_contains($t, 'humana') || str_contains($t, '20/23/24/27')) {
            return Actividad_Arca_Retencion_Ganancia::TIPO_HUMANA;
        }
        if (str_contains($t, 'jur') || str_contains($t, '30/33/34')) {
            return Actividad_Arca_Retencion_Ganancia::TIPO_JURIDICA;
        }

        return Actividad_Arca_Retencion_Ganancia::TIPO_AMBOS;
    }

    public static function retieneDesdeEtiquetaExcel(?string $etiqueta): ?string
    {
        $t = mb_strtolower(trim((string) $etiqueta));
        if ($t === '') {
            return null;
        }
        if (str_contains($t, 'no retiene')) {
            return Actividad_Arca_Retencion_Ganancia::RETIENE_NO;
        }
        if (str_contains($t, 'retiene')) {
            return Actividad_Arca_Retencion_Ganancia::RETIENE_SI;
        }

        return null;
    }

    public static function condicionDesdeEtiquetaExcel(?string $etiqueta): ?string
    {
        $t = mb_strtolower(trim((string) $etiqueta));
        if ($t === '') {
            return null;
        }
        if (str_contains($t, 'no inscript')) {
            return Actividad_Arca_Retencion_Ganancia::CONDICION_NO_INSCRIPTO;
        }
        if (str_contains($t, 'inscript')) {
            return Actividad_Arca_Retencion_Ganancia::CONDICION_INSCRIPTO;
        }

        return null;
    }

    public static function resolverRetencionIdPorNombre(?string $nombreCodigo): ?int
    {
        $nombre = trim((string) $nombreCodigo);
        if ($nombre === '') {
            return null;
        }

        foreach (self::catalogoRetencionPorCodigo() as $fila) {
            if (mb_strtolower($fila['nombre']) === mb_strtolower($nombre)) {
                return $fila['id'];
            }
        }

        $id = Retencionganancia::query()->where('nombre', $nombre)->value('id');

        return $id !== null ? (int) $id : null;
    }

    public static function resetCache(): void
    {
        self::$cacheFilas = null;
        self::$catalogoRetencionPorCodigo = null;
    }

    private static function buscarFila(int $actividadId, string $tipoPreferido): ?Actividad_Arca_Retencion_Ganancia
    {
        $mapa = self::mapaFilas();

        if ($tipoPreferido !== Actividad_Arca_Retencion_Ganancia::TIPO_AMBOS) {
            $clave = $actividadId.'|'.$tipoPreferido;
            if (array_key_exists($clave, $mapa) && $mapa[$clave] !== null) {
                return $mapa[$clave];
            }
        }

        $claveAmbos = $actividadId.'|'.Actividad_Arca_Retencion_Ganancia::TIPO_AMBOS;
        if (array_key_exists($claveAmbos, $mapa) && $mapa[$claveAmbos] !== null) {
            return $mapa[$claveAmbos];
        }

        // Fallback: si solo hay H o J y el CUIT no tipó, tomar la primera.
        foreach ([Actividad_Arca_Retencion_Ganancia::TIPO_HUMANA, Actividad_Arca_Retencion_Ganancia::TIPO_JURIDICA] as $tipo) {
            $clave = $actividadId.'|'.$tipo;
            if (array_key_exists($clave, $mapa) && $mapa[$clave] !== null) {
                return $mapa[$clave];
            }
        }

        return null;
    }

    /**
     * @return array<string, Actividad_Arca_Retencion_Ganancia|null>
     */
    private static function mapaFilas(): array
    {
        if (self::$cacheFilas !== null) {
            return self::$cacheFilas;
        }

        $out = [];
        $query = Actividad_Arca_Retencion_Ganancia::query()
            ->with('retencionganancia:id,codigo,nombre')
            ->where('activo', true)
            ->orderBy('actividad_id')
            ->orderBy('tipo_persona');

        foreach ($query->get() as $fila) {
            $clave = ((int) $fila->actividad_id).'|'.(string) $fila->tipo_persona;
            $out[$clave] = $fila;
        }

        return self::$cacheFilas = $out;
    }

    /**
     * @return array<string, array{id: int, codigo: string, nombre: string}>
     */
    private static function catalogoRetencionPorCodigo(): array
    {
        if (self::$catalogoRetencionPorCodigo !== null) {
            return self::$catalogoRetencionPorCodigo;
        }

        $out = [];
        foreach (Retencionganancia::query()->get(['id', 'codigo', 'nombre']) as $row) {
            $codigo = trim((string) $row->codigo);
            $out[$codigo !== '' ? $codigo : 'id:'.$row->id] = [
                'id' => (int) $row->id,
                'codigo' => $codigo,
                'nombre' => (string) $row->nombre,
            ];
        }

        return self::$catalogoRetencionPorCodigo = $out;
    }

    /**
     * @return array{
     *     encontrado: bool,
     *     origen: string,
     *     mensaje: string|null,
     *     actividad_id: int|null,
     *     tipo_persona: string|null,
     *     retiene: string|null,
     *     condicion_ganancia: string|null,
     *     accion: string|null,
     *     retencionganancia_id: int|null,
     *     codigo: string|null,
     *     nombre: string|null,
     *     observacion: string|null,
     *     fila_id: int|null
     * }
     */
    private static function resultadoVacio(?int $actividadId): array
    {
        return [
            'encontrado' => false,
            'origen' => 'vacio',
            'mensaje' => null,
            'actividad_id' => $actividadId !== null && $actividadId > 0 ? $actividadId : null,
            'tipo_persona' => null,
            'retiene' => null,
            'condicion_ganancia' => null,
            'accion' => null,
            'retencionganancia_id' => null,
            'codigo' => null,
            'nombre' => null,
            'observacion' => null,
            'fila_id' => null,
        ];
    }
}
