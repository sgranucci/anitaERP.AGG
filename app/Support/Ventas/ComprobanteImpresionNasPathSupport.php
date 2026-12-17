<?php

namespace App\Support\Ventas;

use Illuminate\Support\Str;

/**
 * Destino NAS de copias ARCHIVO (facturas / NC / ND / remitos / pedidos).
 *
 * Convención anitaERP en /NAS/ComprobantesPDF:
 * - tipo: Facturas | Notas_De_Debito | Notas_De_Credito | Remitos | Pedidos
 * - año: YYYY (2026)
 * - mes: MM-Nombre (12-Diciembre)
 * - archivo: "CUIT codigo yy-mm-dd nombre-cliente.pdf"
 *
 * Histórico Anita (consulta NAS sigue leyéndolo):
 * - carpeta mes yy-mm bajo el tipo (ej. Facturas/26-12/)
 * - archivo "yy-mm-dd CUIT codigo nombre.pdf"
 */
final class ComprobanteImpresionNasPathSupport
{
    public const TIPO_FACTURAS = 'Facturas';

    public const TIPO_NOTAS_DEBITO = 'Notas_De_Debito';

    public const TIPO_NOTAS_CREDITO = 'Notas_De_Credito';

    public const TIPO_REMITOS = 'Remitos';

    public const TIPO_PEDIDOS = 'Pedidos';

    /** @var array<int, string> */
    private const MESES = [
        1 => 'Enero',
        2 => 'Febrero',
        3 => 'Marzo',
        4 => 'Abril',
        5 => 'Mayo',
        6 => 'Junio',
        7 => 'Julio',
        8 => 'Agosto',
        9 => 'Septiembre',
        10 => 'Octubre',
        11 => 'Noviembre',
        12 => 'Diciembre',
    ];

    public static function raizComprobantes(): string
    {
        return rtrim((string) config('impresion_comprobante.nas_comprobantes', '/NAS/ComprobantesPDF'), '/');
    }

    /**
     * Raíz por formulario + código (FAC → Facturas, N/C → Notas_De_Credito, etc.).
     */
    public static function raizFormulario(string $formulario, ?string $codigoComprobante = null): string
    {
        return match ($formulario) {
            ComprobanteImpresionFormulario::REMITO => (string) config('impresion_comprobante.nas_remitos'),
            ComprobanteImpresionFormulario::PEDIDO => (string) config('impresion_comprobante.nas_pedidos'),
            default => self::raizTipoVenta($codigoComprobante ?? ''),
        };
    }

    public static function raizTipoVenta(string $codigoComprobante): string
    {
        return match (self::clasificarTipoVenta($codigoComprobante)) {
            self::TIPO_NOTAS_DEBITO => (string) config('impresion_comprobante.nas_notas_debito'),
            self::TIPO_NOTAS_CREDITO => (string) config('impresion_comprobante.nas_notas_credito'),
            default => (string) config('impresion_comprobante.nas_facturas'),
        };
    }

    /** Clasifica el comprobante de venta por su código (FAC / N/C / N/D…). */
    public static function clasificarTipoVenta(string $codigoComprobante): string
    {
        $codigo = strtoupper(trim($codigoComprobante));
        $codigo = str_replace(['.', '_'], ['/', ' '], $codigo);

        // Acepta N/D, N-D, ND (el `/` del código se normaliza a `-` en el nombre de archivo).
        if (preg_match('/\bN\s*[\/\-]?\s*D\b|\bND\b|NOTA\s+DE\s+D[EÉ]BITO/u', $codigo) === 1) {
            return self::TIPO_NOTAS_DEBITO;
        }
        if (preg_match('/\bN\s*[\/\-]?\s*C\b|\bNC\b|NOTA\s+DE\s+CR[EÉ]DITO/u', $codigo) === 1) {
            return self::TIPO_NOTAS_CREDITO;
        }

        return self::TIPO_FACTURAS;
    }

    public static function destino(
        string $formulario,
        string $fechaYmd,
        string $codigoComprobante,
        ?string $nombreCliente = null,
        ?string $cuitCliente = null,
    ): string {
        $periodo = self::periodoCarpeta($fechaYmd);
        $nombre = self::nombreArchivo($fechaYmd, $codigoComprobante, $nombreCliente, $cuitCliente);

        return rtrim(self::raizFormulario($formulario, $codigoComprobante), '/').'/'.$periodo.'/'.$nombre;
    }

    /**
     * Carpeta relativa bajo el tipo: YYYY/MM-NombreMes (ej. 2026/12-Diciembre).
     */
    public static function periodoCarpeta(string $fechaYmd): string
    {
        $fecha = self::normalizarFechaYmd($fechaYmd);
        if ($fecha === null) {
            $fecha = date('Y-m-d');
        }

        $anio = substr($fecha, 0, 4);
        $mesNum = (int) substr($fecha, 5, 2);

        return $anio.'/'.self::carpetaMes($mesNum);
    }

    /** MM-NombreMes (ej. 12-Diciembre). */
    public static function carpetaMes(int $mesNum): string
    {
        $mesNum = max(1, min(12, $mesNum));
        $nombre = self::MESES[$mesNum] ?? 'Mes';

        return sprintf('%02d-%s', $mesNum, $nombre);
    }

    /** Histórico Anita: yy-mm (26-12). Solo para búsqueda de archivos viejos. */
    public static function periodoCarpetaHistorico(string $fechaYmd): string
    {
        $fecha = self::normalizarFechaYmd($fechaYmd);
        if ($fecha !== null) {
            return substr($fecha, 2, 2).'-'.substr($fecha, 5, 2);
        }

        return date('y-m');
    }

    /**
     * Nombre de archivo: CUIT primero, luego comprobante, fecha y cliente.
     * Ej.: "30-71559956-9 FAC A-00010-00009007 26-12-10 FRUTIVER SRL.pdf"
     */
    public static function nombreArchivo(
        string $fechaYmd,
        string $codigo,
        ?string $nombreCliente = null,
        ?string $cuitCliente = null,
    ): string {
        $partes = [];

        $cuit = self::cuitConGuiones((string) ($cuitCliente ?? ''));
        if ($cuit !== '') {
            $partes[] = $cuit;
        }

        $codigoLimpio = self::segmentoSeguro($codigo, 80);
        if ($codigoLimpio !== '') {
            $partes[] = $codigoLimpio;
        }

        $partes[] = self::fechaArchivo($fechaYmd);

        $cliente = self::segmentoSeguro((string) ($nombreCliente ?? ''), 80);
        if ($cliente !== '') {
            $partes[] = $cliente;
        }

        $base = trim(implode(' ', $partes));
        if ($base === '') {
            $base = 'comprobante';
        }

        return Str::limit($base, 180, '').'.pdf';
    }

    /** Normaliza CUIT a XX-XXXXXXXX-X cuando hay 11 dígitos. */
    public static function cuitConGuiones(?string $cuit): string
    {
        $formateado = CuitFormatoValidacionSupport::formatear($cuit);
        $seguro = self::segmentoSeguro($formateado, 20);

        return $seguro;
    }

    /**
     * Periodos nuevos YYYY/MM-Mes que cubren un rango (inclusive).
     *
     * @return list<string>
     */
    public static function periodosEntre(string $desdeYmd, string $hastaYmd): array
    {
        $desde = self::normalizarFechaYmd($desdeYmd);
        $hasta = self::normalizarFechaYmd($hastaYmd);
        if ($desde === null || $hasta === null) {
            return [];
        }
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $periodos = [];
        $cursor = substr($desde, 0, 7).'-01';
        $fin = substr($hasta, 0, 7).'-01';
        while ($cursor <= $fin) {
            $periodos[] = self::periodoCarpeta($cursor);
            $cursor = date('Y-m-d', strtotime($cursor.' +1 month'));
        }

        return $periodos;
    }

    /**
     * Periodos históricos yy-mm (para leer carpetas Anita viejas).
     *
     * @return list<string>
     */
    public static function periodosHistoricosEntre(string $desdeYmd, string $hastaYmd): array
    {
        $desde = self::normalizarFechaYmd($desdeYmd);
        $hasta = self::normalizarFechaYmd($hastaYmd);
        if ($desde === null || $hasta === null) {
            return [];
        }
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $periodos = [];
        $cursor = substr($desde, 0, 7).'-01';
        $fin = substr($hasta, 0, 7).'-01';
        while ($cursor <= $fin) {
            $periodos[] = self::periodoCarpetaHistorico($cursor);
            $cursor = date('Y-m-d', strtotime($cursor.' +1 month'));
        }

        return $periodos;
    }

    /**
     * Interpreta nombre de archivo (nuevo o histórico Anita).
     *
     * @return array{cuit: string, cuit_digitos: string, codigo: string, fecha: ?string, nombre: string, archivo: string}|null
     */
    public static function parsearNombreArchivo(string $nombreArchivo): ?array
    {
        $base = trim($nombreArchivo);
        if ($base === '' || ! str_ends_with(strtolower($base), '.pdf')) {
            return null;
        }
        $sinExt = substr($base, 0, -4);
        if ($sinExt === '') {
            return null;
        }

        if (! preg_match('/(\d{2}-\d{8}-\d|\d{11})/', $sinExt, $mCuit, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $cuitRaw = $mCuit[1][0];
        $cuitPos = (int) $mCuit[1][1];
        $cuit = self::cuitConGuiones($cuitRaw);
        $cuitDigitos = CuitFormatoValidacionSupport::soloDigitos($cuitRaw);

        $fechas = [];
        if (preg_match_all('/\b(\d{2}-\d{2}-\d{2})\b/', $sinExt, $mFechas, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($mFechas[1] as $match) {
                $fechas[] = ['valor' => $match[0], 'pos' => (int) $match[1]];
            }
        }
        if ($fechas === []) {
            return null;
        }

        // Histórico: fecha al inicio. Nuevo: CUIT al inicio y fecha después del código.
        $fechaElegida = $fechas[0];
        if ($cuitPos === 0 && count($fechas) >= 1) {
            $fechaElegida = $fechas[count($fechas) - 1];
            foreach ($fechas as $f) {
                if ($f['pos'] > $cuitPos + strlen($cuitRaw)) {
                    $fechaElegida = $f;
                    break;
                }
            }
        }

        $fechaYmd = self::fechaArchivoAYmd($fechaElegida['valor']);
        $fechaPos = $fechaElegida['pos'];
        $fechaLen = strlen($fechaElegida['valor']);

        $antesFecha = trim(substr($sinExt, 0, $fechaPos));
        $despuesFecha = trim(substr($sinExt, $fechaPos + $fechaLen));

        $codigo = '';
        $nombre = '';
        if ($cuitPos === 0) {
            $codigo = trim(substr($antesFecha, strlen($cuitRaw)));
            $nombre = $despuesFecha;
        } else {
            $resto = $despuesFecha;
            if (str_starts_with($resto, $cuitRaw)) {
                $resto = trim(substr($resto, strlen($cuitRaw)));
            }
            if (preg_match(
                '/^((?:FACTURA|FAC|N[CD]|N\s*\/\s*[CD]|REC|REMITO|PEDIDO|NOTA(?:\s+DE)?\s+(?:CR[EÉ]DITO|D[EÉ]BITO))\s+[A-Z](?:[-\s]+\d[\d-]*)?)\s+(.+)$/iu',
                $resto,
                $mCod
            ) === 1) {
                $codigo = trim($mCod[1]);
                $nombre = trim($mCod[2]);
            } else {
                $partes = preg_split('/\s+/', $resto, 2) ?: [];
                $codigo = trim((string) ($partes[0] ?? ''));
                $nombre = trim((string) ($partes[1] ?? ''));
            }
        }

        return [
            'cuit' => $cuit,
            'cuit_digitos' => $cuitDigitos,
            'codigo' => self::segmentoSeguro($codigo, 120),
            'fecha' => $fechaYmd,
            'nombre' => self::segmentoSeguro($nombre, 120),
            'archivo' => $base,
        ];
    }

    public static function nasMontado(): bool
    {
        $raiz = (string) config('impresion_comprobante.nas_raiz', '/NAS');
        if (! is_dir($raiz)) {
            return false;
        }

        $mounts = @file_get_contents('/proc/mounts');
        if (! is_string($mounts) || $mounts === '') {
            return false;
        }

        foreach (explode("\n", $mounts) as $linea) {
            $partes = preg_split('/\s+/', trim($linea));
            if (! is_array($partes) || count($partes) < 3) {
                continue;
            }
            if ($partes[1] === $raiz && str_contains($partes[2], 'nfs')) {
                return true;
            }
        }

        return false;
    }

    public static function esSalidaArchivo(?string $comando): bool
    {
        if ($comando === null || $comando === '') {
            return false;
        }

        return str_contains($comando, 'archivar-comprobante-nas');
    }

    private static function fechaArchivo(string $fechaYmd): string
    {
        $fecha = self::normalizarFechaYmd($fechaYmd);
        if ($fecha === null) {
            return date('y-m-d');
        }

        return substr($fecha, 2, 2).'-'.substr($fecha, 5, 2).'-'.substr($fecha, 8, 2);
    }

    /** Convierte yy-mm-dd de nombre de archivo a Y-m-d (asume 2000+). */
    public static function fechaArchivoAYmd(string $yyMmDd): ?string
    {
        if (preg_match('/^(\d{2})-(\d{2})-(\d{2})$/', trim($yyMmDd), $m) !== 1) {
            return null;
        }
        $anio = 2000 + (int) $m[1];
        $mes = (int) $m[2];
        $dia = (int) $m[3];
        if (! checkdate($mes, $dia, $anio)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $anio, $mes, $dia);
    }

    public static function normalizarFechaYmd(string $fechaYmd): ?string
    {
        $raw = str_replace(['/', '.'], '-', trim($fechaYmd));
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $raw, $m) === 1) {
            return $m[1].'-'.$m[2].'-'.$m[3];
        }
        if (preg_match('/^(\d{4})-(\d{2})\b/', $raw, $m) === 1) {
            return $m[1].'-'.$m[2].'-01';
        }

        return null;
    }

    /**
     * Conserva espacios (estilo Anita). `/` de N/C y N/D pasa a `-` (no puede ir en path).
     * El resto de caracteres peligrosos de path se reemplazan por espacio.
     */
    private static function segmentoSeguro(string $valor, int $max): string
    {
        $limpio = trim(preg_replace('/\s+/', ' ', $valor) ?? '');
        $limpio = str_replace('/', '-', $limpio);
        $limpio = str_replace(["\0", '\\', ':', '*', '?', '"', '<', '>', '|'], ' ', $limpio);
        $limpio = trim(preg_replace('/\s+/', ' ', $limpio) ?? '');

        return Str::limit($limpio, $max, '');
    }
}
