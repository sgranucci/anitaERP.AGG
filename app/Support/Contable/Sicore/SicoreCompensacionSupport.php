<?php

declare(strict_types=1);

namespace App\Support\Contable\Sicore;

/**
 * Compensaciones entre códigos SICORE (solo DJ mensual).
 *
 * Una fila transfiere un importe del saldo a favor de un código origen
 * al saldo a pagar de un código destino. Se cargan por formulario (como SAF
 * e ingresos a cuenta), con campos planos: comp_origen[], comp_destino[], comp_importe[].
 */
final class SicoreCompensacionSupport
{
    public const CAMPO_ORIGEN = 'comp_origen';

    public const CAMPO_DESTINO = 'comp_destino';

    public const CAMPO_IMPORTE = 'comp_importe';

    /** @var list<string> */
    public const CAMPOS = [self::CAMPO_ORIGEN, self::CAMPO_DESTINO, self::CAMPO_IMPORTE];

    /**
     * Normaliza las filas del request. En 1Q devuelve vacío (no aplica).
     *
     * @param  array<string, mixed>  $input
     * @return list<array{origen: string, destino: string, importe: float}>
     *
     * @throws \RuntimeException si una fila está incompleta o es inválida.
     */
    public static function parsear(string $tipo, array $input): array
    {
        if (! SicoreLiquidacionTipoSupport::esDj($tipo)) {
            return [];
        }

        $origenes = self::lista($input[self::CAMPO_ORIGEN] ?? []);
        $destinos = self::lista($input[self::CAMPO_DESTINO] ?? []);
        $importes = self::lista($input[self::CAMPO_IMPORTE] ?? []);
        $n = max(count($origenes), count($destinos), count($importes));

        $filas = [];
        for ($i = 0; $i < $n; $i++) {
            $origen = trim((string) ($origenes[$i] ?? ''));
            $destino = trim((string) ($destinos[$i] ?? ''));
            $importe = SicoreLiquidacionTipoSupport::parseImporte($importes[$i] ?? 0);

            if ($origen === '' && $destino === '' && $importe < 0.005) {
                continue;
            }
            if (! in_array($origen, SicoreLiquidacionTipoSupport::CODIGOS, true)
                || ! in_array($destino, SicoreLiquidacionTipoSupport::CODIGOS, true)) {
                throw new \RuntimeException('En la compensación, elegí código origen y código destino.');
            }
            if ($origen === $destino) {
                throw new \RuntimeException('En la compensación, el código origen y el destino no pueden ser el mismo ('.$origen.').');
            }
            if ($importe < 0.005) {
                throw new \RuntimeException('En la compensación desde '.$origen.' hacia '.$destino.', el importe debe ser mayor a cero.');
            }

            $filas[] = [
                'origen' => $origen,
                'destino' => $destino,
                'importe' => $importe,
            ];
        }

        return $filas;
    }

    /**
     * Totales por código: lo recibido (destino) y lo cedido (origen).
     * Cada fila suma lo mismo en ambos lados, así que el total global siempre cierra en cero.
     *
     * @param  list<array{origen: string, destino: string, importe: float}>  $compensaciones
     * @return array{recibida: array<string, float>, cedida: array<string, float>}
     */
    public static function totales(array $compensaciones): array
    {
        $recibida = array_fill_keys(SicoreLiquidacionTipoSupport::CODIGOS, 0.0);
        $cedida = array_fill_keys(SicoreLiquidacionTipoSupport::CODIGOS, 0.0);

        foreach ($compensaciones as $fila) {
            $recibida[$fila['destino']] = round($recibida[$fila['destino']] + $fila['importe'], 2);
            $cedida[$fila['origen']] = round($cedida[$fila['origen']] + $fila['importe'], 2);
        }

        return ['recibida' => $recibida, 'cedida' => $cedida];
    }

    /**
     * Copia los campos del request para echo en formularios (hidden) o querystring.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, list<mixed>>
     */
    public static function camposParaForm(array $filtros): array
    {
        $out = [];
        foreach (self::CAMPOS as $campo) {
            if (! empty($filtros[$campo]) && is_array($filtros[$campo])) {
                $out[$campo] = array_values($filtros[$campo]);
            }
        }

        return $out;
    }

    /**
     * @return list<mixed>
     */
    private static function lista(mixed $valor): array
    {
        return is_array($valor) ? array_values($valor) : [];
    }
}
