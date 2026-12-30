<?php

declare(strict_types=1);

namespace App\Support\Contable;

use App\Support\Compras\ComprobanteProveedorConceptoCcRepetidoSupport;
use App\Support\Compras\ComprobanteProveedorConceptoIvaTipos;

/**
 * Detecta prorrateos de centro de costo que quedaron grabados en un solo centro.
 *
 * Un prorrateo abre el mismo concepto (o la misma cuenta de gasto) en centros distintos.
 * Si hay dos o más renglones y un solo centro, el reparto se colapsó.
 */
final class ProrrateoCcColapsadoSupport
{
    public const TIPO_COLAPSADO = 'colapsado';

    public const TIPO_HISTORICO = 'historico';

    public const TIPO_PISADO = 'pisado';

    public const TIPO_AVISO = 'aviso';

    public const TOLERANCIA_IMPORTE = ComprobanteProveedorConceptoCcRepetidoSupport::TOLERANCIA_IMPORTE;

    /** Aviso por importes distintos: hace falta al menos esta cantidad de renglones. */
    public const AVISO_RENGLONES_MINIMO = 3;

    public static function esConceptoGasto(?string $tipoconcepto, string|int|null $codigo = null): bool
    {
        if (ComprobanteProveedorConceptoIvaTipos::esDescuento($codigo)
            || ComprobanteProveedorConceptoIvaTipos::esImpuestoInterno($tipoconcepto, $codigo)) {
            return false;
        }

        return ComprobanteProveedorConceptoIvaTipos::esNetoMercaderia($tipoconcepto, $codigo)
            || ComprobanteProveedorConceptoIvaTipos::esExento($tipoconcepto, $codigo);
    }

    public static function esRepartoColapsado(array $importes): bool
    {
        return ComprobanteProveedorConceptoCcRepetidoSupport::esRepartoColapsado($importes);
    }

    /**
     * @param  list<array{clave: string, centro_id: int, importe: float}>  $renglones
     * @return list<array{clave: string, centro_id: int, importes: list<float>, centros: list<int>}>
     */
    public static function gruposUnSoloCentro(array $renglones): array
    {
        $grupos = [];
        foreach ($renglones as $renglon) {
            $centroId = (int) ($renglon['centro_id'] ?? 0);
            $importe = abs((float) ($renglon['importe'] ?? 0));
            $clave = (string) ($renglon['clave'] ?? '');
            if ($clave === '' || $centroId <= 0 || $importe < 0.0001) {
                continue;
            }
            $grupos[$clave] ??= [
                'clave' => $clave,
                'centro_id' => $centroId,
                'importes' => [],
                'centros' => [],
            ];
            $grupos[$clave]['importes'][] = $importe;
            $grupos[$clave]['centros'][$centroId] = $centroId;
        }

        $out = [];
        foreach ($grupos as $grupo) {
            $centros = array_values($grupo['centros']);
            if (count($grupo['importes']) < 2 || count($centros) !== 1) {
                continue;
            }
            $grupo['centro_id'] = $centros[0];
            $grupo['centros'] = $centros;
            $out[] = $grupo;
        }

        return $out;
    }

    /**
     * @param  list<float>  $importes
     */
    public static function clasificar(array $importes, bool $historialReparte): ?string
    {
        if (count($importes) < 2) {
            return null;
        }
        if (self::esRepartoColapsado($importes)) {
            return self::TIPO_COLAPSADO;
        }
        if ($historialReparte) {
            return self::TIPO_HISTORICO;
        }
        if (count($importes) >= self::AVISO_RENGLONES_MINIMO) {
            return self::TIPO_AVISO;
        }

        return null;
    }

    /**
     * Conceptos abiertos en varios centros y asiento con menos centros en esa cuenta.
     *
     * @param  list<int>  $centrosConcepto
     * @param  list<int>  $centrosAsiento
     */
    public static function asientoPisoCentros(array $centrosConcepto, array $centrosAsiento): bool
    {
        $concepto = array_values(array_unique(array_filter(
            array_map('intval', $centrosConcepto),
            static fn (int $id): bool => $id > 0
        )));
        $asiento = array_values(array_unique(array_filter(
            array_map('intval', $centrosAsiento),
            static fn (int $id): bool => $id > 0
        )));

        return count($concepto) >= 2 && count($asiento) < count($concepto);
    }

    public static function claveCaso(string $origen, int $documentoId, string $grupo, string $tipo): string
    {
        return $origen.'|'.$documentoId.'|'.$grupo.'|'.$tipo;
    }

    public static function etiquetaTipo(string $tipo): string
    {
        return match ($tipo) {
            self::TIPO_COLAPSADO => 'Prorrateo colapsado (importes iguales, un solo centro)',
            self::TIPO_HISTORICO => 'Un solo centro; el proveedor suele repartir',
            self::TIPO_PISADO => 'Conceptos con varios centros y asiento con menos',
            self::TIPO_AVISO => 'Varios renglones, importes distintos, un solo centro',
            default => $tipo,
        };
    }

    public static function prioridad(string $tipo): int
    {
        return match ($tipo) {
            self::TIPO_PISADO => 0,
            self::TIPO_COLAPSADO => 1,
            self::TIPO_HISTORICO => 2,
            self::TIPO_AVISO => 3,
            default => 9,
        };
    }
}
