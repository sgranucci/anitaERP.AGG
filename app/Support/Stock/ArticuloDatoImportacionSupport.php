<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\ArticuloDatoImportacion;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Maestro de importación SENASA por artículo (espejo Anita stkmimp).
 */
final class ArticuloDatoImportacionSupport
{
    /** Códigos de línea Anita/ERP: Importados / Importado pero Nacional. */
    public const LINEAS_IMPORTACION = ['2', '3'];

    public static function uiActiva(): bool
    {
        return EntornoEmpresaSupport::esElBierzo()
            && Schema::hasTable('articulo_dato_importacion');
    }

    /**
     * @return list<int>
     */
    public static function idsLineasImportacion(): array
    {
        if (! self::uiActiva()) {
            return [];
        }

        return \App\Models\Stock\Linea::query()
            ->get(['id', 'codigo'])
            ->filter(static function ($linea) {
                $codigo = ltrim(trim((string) ($linea->codigo ?? '')), '0');

                return in_array($codigo, self::LINEAS_IMPORTACION, true);
            })
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public static function esLineaImportacion(?int $lineaId, ?string $lineaCodigo = null): bool
    {
        $codigo = ltrim(trim((string) $lineaCodigo), '0');
        if ($codigo !== '' && in_array($codigo, self::LINEAS_IMPORTACION, true)) {
            return true;
        }
        if ($lineaId === null || $lineaId <= 0) {
            return false;
        }

        $codigoDb = ltrim(trim((string) (\App\Models\Stock\Linea::query()
            ->whereKey($lineaId)
            ->value('codigo') ?? '')), '0');

        return in_array($codigoDb, self::LINEAS_IMPORTACION, true);
    }

    /**
     * Separa texto Anita "ES… PTR 43786" en certificado + permiso de tránsito.
     *
     * @return array{certificado: string, permiso_transito: string}
     */
    public static function separarCertificadoYPermiso(?string $texto): array
    {
        $cert = trim((string) $texto);
        $permiso = '';
        if ($cert !== '' && preg_match('/PTR\s*0*(\d+)/i', $cert, $m)) {
            $permiso = $m[1];
            $cert = trim(preg_replace('/\s*PTR\s*0*\d+/i', '', $cert) ?? $cert);
        }

        return [
            'certificado' => $cert,
            'permiso_transito' => $permiso,
        ];
    }

    /**
     * @return array{lote: string, fecha_elab: int, fecha_vto: int, certificado: string}|null
     */
    public static function paraCertificadoSanitario(int $articuloId): ?array
    {
        if ($articuloId <= 0 || ! Schema::hasTable('articulo_dato_importacion')) {
            return null;
        }

        $fila = ArticuloDatoImportacion::query()->where('articulo_id', $articuloId)->first();
        if ($fila === null) {
            return null;
        }

        $lote = trim((string) ($fila->lote ?? ''));
        $permiso = trim((string) ($fila->permiso_transito ?? ''));
        // Compat: filas viejas con PTR aún en certificado.
        if ($permiso === '') {
            $permiso = self::separarCertificadoYPermiso($fila->certificado)['permiso_transito'];
        }
        $elab = $fila->fecha_elaboracion
            ? (int) $fila->fecha_elaboracion->format('Ymd')
            : 0;
        $vto = $fila->fecha_vencimiento
            ? (int) $fila->fecha_vencimiento->format('Ymd')
            : 0;

        if ($lote === '' && $permiso === '' && $elab <= 0 && $vto <= 0) {
            return null;
        }

        return [
            'lote' => $lote,
            'fecha_elab' => $elab,
            'fecha_vto' => $vto,
            'certificado' => $permiso,
        ];
    }

    public static function sincronizarDesdeRequest(Request $request, int $articuloId): void
    {
        if (! self::uiActiva() || $articuloId <= 0) {
            return;
        }

        $articulo = Articulo::query()
            ->with('lineas:id,codigo')
            ->find($articuloId);
        if ($articulo === null) {
            return;
        }

        $lineaCodigo = (string) ($articulo->lineas->codigo ?? '');
        if (! self::esLineaImportacion((int) $articulo->linea_id, $lineaCodigo)) {
            return;
        }

        $certificado = trim((string) $request->input('adi_certificado', ''));
        $permiso = trim((string) $request->input('adi_permiso_transito', ''));
        // Si pegaron "ES… PTR 43786" en certificado, separamos.
        if ($permiso === '' || preg_match('/PTR\s*\d+/i', $certificado)) {
            $sep = self::separarCertificadoYPermiso($certificado);
            if ($sep['certificado'] !== '') {
                $certificado = $sep['certificado'];
            }
            if ($permiso === '' && $sep['permiso_transito'] !== '') {
                $permiso = $sep['permiso_transito'];
            }
        }
        $procedencia = trim((string) $request->input('adi_procedencia', ''));
        $senasa = trim((string) $request->input('adi_codigo_senasa_texto', ''));
        $lote = trim((string) $request->input('adi_lote', ''));
        $fechaElab = self::normalizarFecha($request->input('adi_fecha_elaboracion'));
        $fechaVto = self::normalizarFecha($request->input('adi_fecha_vencimiento'));

        $vacio = $certificado === ''
            && $permiso === ''
            && $procedencia === ''
            && $senasa === ''
            && $lote === ''
            && $fechaElab === null
            && $fechaVto === null;

        $existente = ArticuloDatoImportacion::query()->where('articulo_id', $articuloId)->first();
        if ($vacio) {
            if ($existente !== null) {
                $existente->delete();
            }

            return;
        }

        $payload = [
            'articulo_id' => $articuloId,
            'certificado' => $certificado !== '' ? mb_substr($certificado, 0, 30) : null,
            'permiso_transito' => $permiso !== '' ? mb_substr($permiso, 0, 20) : null,
            'procedencia' => $procedencia !== '' ? mb_substr($procedencia, 0, 80) : null,
            'codigo_senasa_texto' => $senasa !== '' ? mb_substr($senasa, 0, 20) : null,
            'lote' => $lote !== '' ? mb_substr($lote, 0, 10) : null,
            'fecha_elaboracion' => $fechaElab,
            'fecha_vencimiento' => $fechaVto,
        ];

        if ($existente !== null) {
            $existente->update($payload);
        } else {
            ArticuloDatoImportacion::query()->create($payload);
        }
    }

    /**
     * Upsert desde import Anita (comando).
     *
     * @param  array{certificado?: string, permiso_transito?: string, procedencia?: string, codigo_senasa_texto?: string, lote?: string, fecha_elaboracion?: ?string, fecha_vencimiento?: ?string}  $datos
     */
    public static function upsertDesdeImport(int $articuloId, array $datos): string
    {
        $cert = (string) ($datos['certificado'] ?? '');
        $permiso = trim((string) ($datos['permiso_transito'] ?? ''));
        if ($permiso === '' || preg_match('/PTR\s*\d+/i', $cert)) {
            $sep = self::separarCertificadoYPermiso($cert);
            $cert = $sep['certificado'];
            if ($permiso === '') {
                $permiso = $sep['permiso_transito'];
            }
        }

        $existente = ArticuloDatoImportacion::query()->where('articulo_id', $articuloId)->first();
        $payload = [
            'articulo_id' => $articuloId,
            'certificado' => self::truncar($cert, 30),
            'permiso_transito' => self::truncar($permiso, 20),
            'procedencia' => self::truncar($datos['procedencia'] ?? null, 80),
            'codigo_senasa_texto' => self::truncar($datos['codigo_senasa_texto'] ?? null, 20),
            'lote' => self::truncar($datos['lote'] ?? null, 10),
            'fecha_elaboracion' => self::normalizarFecha($datos['fecha_elaboracion'] ?? null),
            'fecha_vencimiento' => self::normalizarFecha($datos['fecha_vencimiento'] ?? null),
        ];

        if ($existente !== null) {
            $existente->update($payload);

            return 'actualizar';
        }

        ArticuloDatoImportacion::query()->create($payload);

        return 'crear';
    }

    private static function truncar(?string $valor, int $max): ?string
    {
        $v = trim((string) $valor);
        if ($v === '' || $v === '0') {
            return null;
        }

        return mb_substr($v, 0, $max);
    }

    private static function normalizarFecha(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if ($valor instanceof Carbon) {
            return $valor->format('Y-m-d');
        }
        $s = trim((string) $valor);
        if ($s === '' || $s === '0') {
            return null;
        }
        if (preg_match('/^\d{8}$/', $s)) {
            return substr($s, 0, 4).'-'.substr($s, 4, 2).'-'.substr($s, 6, 2);
        }
        try {
            return Carbon::parse($s)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
