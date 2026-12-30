<?php

namespace App\Support\Produccion;

/**
 * En la planilla de papel, varios productos comparten una sola celda de carros
 * y la misma celda de carros adelantados, porque se elaboran juntos.
 * El número se carga una vez y alimenta la línea de la propuesta una sola vez.
 * Las filas sin SKU (procesos) se identifican por el nombre.
 */
final class PlanProduccionGrupoSupport
{
    public static function claveDeFila(?string $sku, ?string $nombre): string
    {
        $sku = trim((string) $sku);
        if ($sku !== '') {
            return $sku;
        }

        $nombre = mb_strtolower(trim((string) $nombre), 'UTF-8');
        $nombre = strtr($nombre, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
        ]);

        return 'n:'.$nombre;
    }

    /**
     * @return list<array{claves: list<string>, columna: string|null}>
     */
    public static function gruposCarros(): array
    {
        return [
            ['claves' => ['317', '318'], 'columna' => 'villa'],
            ['claves' => ['320', '319'], 'columna' => 'jamon_clasico'],
            ['claves' => ['324', '329'], 'columna' => 'extra'],
            ['claves' => ['331', '332'], 'columna' => 'paleta'],
            ['claves' => ['433', '434', '435'], 'columna' => 'cristal'],
            ['claves' => [
                'n:bondiola en proceso - secadero',
                'n:bondiola en proceso - camara',
                '242',
            ], 'columna' => null],
            ['claves' => ['234', '226', '236'], 'columna' => 'panceta_ahumada'],
            ['claves' => ['225', '241', '237'], 'columna' => 'panceta_grassetto'],
            ['claves' => ['n:panceta salada en proceso', '235'], 'columna' => null],
            ['claves' => ['240', '228', '238', '239'], 'columna' => 'lomo'],
            ['claves' => ['243', '227'], 'columna' => 'pastron'],
            ['claves' => ['534', '50'], 'columna' => 'mort_bologna'],
        ];
    }

    /**
     * @return list<list<string>>
     */
    public static function gruposAdelantados(): array
    {
        return array_map(
            static fn (array $grupo): array => $grupo['claves'],
            self::gruposCarros()
        );
    }

    /**
     * En bondiola y en panceta salada el papel junta también las unidades.
     *
     * @return list<list<string>>
     */
    public static function gruposUnidades(): array
    {
        return [
            [
                'n:bondiola en proceso - secadero',
                'n:bondiola en proceso - camara',
                '242',
            ],
            ['n:panceta salada en proceso', '235'],
        ];
    }

    public static function grupoCarrosDe(?string $clave): ?string
    {
        return self::grupoDe($clave, array_map(
            static fn (array $grupo): array => $grupo['claves'],
            self::gruposCarros()
        ));
    }

    public static function grupoAdelantadosDe(?string $clave): ?string
    {
        return self::grupoDe($clave, self::gruposAdelantados());
    }

    public static function grupoUnidadesDe(?string $clave): ?string
    {
        return self::grupoDe($clave, self::gruposUnidades());
    }

    public static function columnaDeGrupoCarros(string $grupo): ?string
    {
        foreach (self::gruposCarros() as $item) {
            if (implode('-', $item['claves']) === $grupo) {
                return $item['columna'];
            }
        }

        return null;
    }

    /**
     * El jamón oval tiene carros propios en la organización.
     * La línea jamón clásico de la propuesta toma el carro junto de 320+319.
     */
    public static function carrosSemanaSoloPlanilla(?string $sku): bool
    {
        return trim((string) $sku) === '323';
    }

    public static function claseCelda(int $alto, ?int $altoSiguiente): string
    {
        if ($alto > 1) {
            return 'pp-unido-inicio';
        }
        if ($alto === 1) {
            return '';
        }

        return $altoSiguiente === 0 ? 'pp-unido-medio' : 'pp-unido-fin';
    }

    /**
     * @param  list<string|null>  $claves  Clave de fila en el orden de la grilla
     * @return list<int>  0 = celda absorbida por la fila de arriba; N = alto del grupo
     */
    public static function spans(array $claves, string $tipo): array
    {
        $n = count($claves);
        $spans = array_fill(0, $n, 1);
        $i = 0;
        while ($i < $n) {
            $grupo = self::grupoDeTipo($claves[$i] ?? null, $tipo);
            if ($grupo === null) {
                $i++;
                continue;
            }
            $j = $i + 1;
            while ($j < $n && self::grupoDeTipo($claves[$j] ?? null, $tipo) === $grupo) {
                $j++;
            }
            $largo = $j - $i;
            if ($largo > 1) {
                $spans[$i] = $largo;
                for ($k = $i + 1; $k < $j; $k++) {
                    $spans[$k] = 0;
                }
            }
            $i = $j;
        }

        return $spans;
    }

    /**
     * @param  list<list<string>>  $grupos
     */
    private static function grupoDe(?string $clave, array $grupos): ?string
    {
        $clave = trim((string) $clave);
        if ($clave === '') {
            return null;
        }
        foreach ($grupos as $miembros) {
            if (in_array($clave, $miembros, true)) {
                return implode('-', $miembros);
            }
        }

        return null;
    }

    private static function grupoDeTipo(?string $clave, string $tipo): ?string
    {
        return match ($tipo) {
            'adelantados' => self::grupoAdelantadosDe($clave),
            'unidades' => self::grupoUnidadesDe($clave),
            default => self::grupoCarrosDe($clave),
        };
    }
}
