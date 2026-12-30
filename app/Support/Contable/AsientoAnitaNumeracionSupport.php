<?php

declare(strict_types=1);

namespace App\Support\Contable;

use App\Support\Configuracion\EntornoEmpresaSupport;
use RuntimeException;

/**
 * Reserva de número de asiento Anita (numabm a-ctamov.c / numerador El Bierzo y Ferli).
 *
 * Si Anita nativo (u otro proceso) ya grabó ctamov con el candidato del numerador,
 * saltar al siguiente libre para evitar Informix 239 UNIQUE al insertar.
 */
final class AsientoAnitaNumeracionSupport
{
    public static function maxSaltosOcupados(): int
    {
        return max(1, (int) config('contable.asiento_numeracion_max_saltos_ocupados', 50));
    }

    /**
     * Instalaciones con `ventas.numerador` (clave 501/500), no `shared.numabm` por empresa.
     * El número de asiento es de secuencia global: cualquier línea de ese nro lo ocupa.
     *
     * En numabm por empresa (AGG, Crown) el mismo nro puede existir en otra empresa.
     * Igual se lee solo por `ctav_nro_asiento`: empresa+nro en Informix recorre toda
     * la empresa (~3 s) aunque haya índice. La empresa se filtra sobre esas filas.
     */
    public static function usaNumeradorVentasGlobal(): bool
    {
        return EntornoEmpresaSupport::esElBierzo()
            || EntornoEmpresaSupport::esFerli()
            || EntornoEmpresaSupport::esInterforming();
    }

    /**
     * WHERE de la lectura a ctamov. Siempre solo por número: el plan
     * empresa+nro tarda segundos. $codigoEmpresa y $forzarFiltroEmpresa
     * quedan para quien filtra las filas con filasOcupan().
     */
    public static function whereOcupacionCtamov(
        int|string $codigoEmpresa,
        int $nroAsiento,
        bool $forzarFiltroEmpresa = false,
    ): string {
        unset($codigoEmpresa, $forzarFiltroEmpresa);

        $nro = (int) $nroAsiento;
        if ($nro < 1) {
            throw new RuntimeException('Número de asiento Anita inválido para ocupación ctamov: '.$nroAsiento);
        }

        return ' WHERE ctav_nro_asiento = '.$nro;
    }

    /**
     * WHERE de UN asiento (empresa + número) para leer, verificar o borrar ctamov.
     *
     * Con `ctav_empresa = E` Informix entra por el índice de empresa y recorre toda la
     * empresa (~3 s). `ctav_empresa + 0 = E` filtra igual pero no usa ese índice: entra
     * por el número (~30 ms). No «simplificar» el + 0 ni quitar la empresa: el DELETE
     * borraría el mismo número de otra empresa.
     */
    public static function whereAsientoEmpresa(int|string $codigoEmpresa, int|string $nroAsiento): string
    {
        $empresa = trim((string) $codigoEmpresa);
        $nro = trim((string) $nroAsiento);

        if ($empresa === '' || $nro === '') {
            throw new RuntimeException('Falta empresa o número de asiento para ubicarlo en ctamov.');
        }

        if (! ctype_digit($empresa) || ! ctype_digit($nro)) {
            return " WHERE ctav_empresa = '".str_replace("'", "''", $empresa)."'"
                ." AND ctav_nro_asiento = '".str_replace("'", "''", $nro)."'";
        }

        return ' WHERE ctav_nro_asiento = '.$nro.' AND ctav_empresa + 0 = '.$empresa;
    }

    /**
     * true: la ocupación es de esta empresa (numabm por empresa, o verificación
     * posterior a un DELETE). false: numerador global, cualquier empresa ocupa el nro.
     */
    public static function filtrarEmpresaEnOcupacion(bool $forzarFiltroEmpresa = false): bool
    {
        return $forzarFiltroEmpresa || ! self::usaNumeradorVentasGlobal();
    }

    /**
     * @param  list<object|array<string, mixed>>  $filas
     */
    public static function filasOcupan(array $filas, int|string $codigoEmpresa, bool $filtrarEmpresa): bool
    {
        $empresa = trim((string) $codigoEmpresa);

        foreach ($filas as $fila) {
            if (! $filtrarEmpresa) {
                return true;
            }

            $empFila = is_array($fila)
                ? ($fila['ctav_empresa'] ?? '')
                : ($fila->ctav_empresa ?? '');
            if (trim((string) $empFila) === $empresa) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  callable(int): bool  $estaOcupado  true si ese nro ya tiene líneas en ctamov
     * @return array{numero: int, saltados: list<int>}
     */
    public static function siguienteLibre(int $candidatoInicial, callable $estaOcupado): array
    {
        if ($candidatoInicial < 1) {
            throw new RuntimeException('Candidato de número de asiento Anita inválido: '.$candidatoInicial);
        }

        $max = self::maxSaltosOcupados();
        $saltados = [];
        $n = $candidatoInicial;

        for ($i = 0; $i <= $max; $i++) {
            if (! $estaOcupado($n)) {
                return [
                    'numero' => $n,
                    'saltados' => $saltados,
                ];
            }
            $saltados[] = $n;
            $n++;
        }

        throw new RuntimeException(
            'No se encontró número de asiento Anita libre: '
            .$candidatoInicial.'–'.($candidatoInicial + $max)
            .' ya tienen ctamov. Reintente o revise el numerador a-ctamov.c.'
        );
    }
}
