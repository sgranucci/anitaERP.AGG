<?php

namespace App\Support\Sueldos;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Lee el listado de vacaciones reales (Empresa, Legajo, Período, Tabla, Días vac., Salida, Cantidad).
 */
class VacacionRealExcelParser
{
    /**
     * @return array{
     *   filas: list<array{fila:int,empresa:int,legajo:int,nombre:string,periodo:int,tabla:int,dias_vac:int,salida:string,sale_anita:int,cantidad:int}>,
     *   errores: list<string>,
     *   duplicadas: int
     * }
     */
    public function leer(string $path): array
    {
        $libro = IOFactory::load($path);
        $hoja = $libro->getSheet(0);
        $maxFila = (int) $hoja->getHighestDataRow();
        $maxCol = Coordinate::columnIndexFromString($hoja->getHighestDataColumn());

        $headerFila = null;
        $cols = [];
        for ($fila = 1; $fila <= min($maxFila, 20); $fila++) {
            $textos = [];
            for ($col = 1; $col <= $maxCol; $col++) {
                $textos[$col] = $this->normalizar((string) $hoja->getCell([$col, $fila])->getValue());
            }
            $mapa = $this->mapaColumnas($textos);
            if ($mapa !== null) {
                $headerFila = $fila;
                $cols = $mapa;
                break;
            }
        }

        if ($headerFila === null) {
            return [
                'filas' => [],
                'errores' => ['No encontré la fila de títulos (Empresa, Legajo, Período, Salida, Cantidad).'],
                'duplicadas' => 0,
            ];
        }

        $filas = [];
        $errores = [];
        $vistas = [];
        $duplicadas = 0;

        for ($fila = $headerFila + 1; $fila <= $maxFila; $fila++) {
            $empresa = $this->entero($hoja->getCell([$cols['empresa'], $fila])->getValue());
            $legajo = $this->entero($hoja->getCell([$cols['legajo'], $fila])->getValue());
            if ($empresa === null && $legajo === null) {
                continue;
            }
            if ($empresa === null || $legajo === null || $legajo <= 0) {
                $errores[] = 'Fila '.$fila.': empresa o legajo vacío.';
                continue;
            }

            $periodo = $this->entero($hoja->getCell([$cols['periodo'], $fila])->getValue());
            $tabla = $this->entero($hoja->getCell([$cols['tabla'], $fila])->getValue()) ?? 0;
            $diasVac = $this->entero($hoja->getCell([$cols['dias_vac'], $fila])->getValue()) ?? 0;
            $cantidad = $this->entero($hoja->getCell([$cols['cantidad'], $fila])->getValue());
            $salida = $this->fecha($hoja->getCell([$cols['salida'], $fila])->getValue());
            $nombre = trim((string) $hoja->getCell([$cols['nombre'], $fila])->getFormattedValue());

            if ($periodo === null || $periodo < 199001 || $periodo > 210012) {
                $errores[] = 'Fila '.$fila.' ('.$nombre.'): período inválido.';
                continue;
            }
            if ($cantidad === null || $cantidad <= 0) {
                $errores[] = 'Fila '.$fila.' ('.$nombre.'): cantidad de días vacía.';
                continue;
            }
            if ($salida === null) {
                $errores[] = 'Fila '.$fila.' ('.$nombre.'): fecha de salida vacía o ilegible.';
                continue;
            }

            $clave = $empresa.'|'.$legajo.'|'.$periodo.'|'.$salida;
            if (isset($vistas[$clave])) {
                $duplicadas++;
                continue;
            }
            $vistas[$clave] = true;

            $filas[] = [
                'fila' => $fila,
                'empresa' => $empresa,
                'legajo' => $legajo,
                'nombre' => $nombre,
                'periodo' => $periodo,
                'tabla' => $tabla,
                'dias_vac' => $diasVac,
                'salida' => $salida,
                'sale_anita' => (int) str_replace('-', '', $salida),
                'cantidad' => $cantidad,
            ];
        }

        return ['filas' => $filas, 'errores' => $errores, 'duplicadas' => $duplicadas];
    }

    /**
     * @param  array<int, string>  $textos
     * @return array{empresa:int,legajo:int,nombre:int,periodo:int,tabla:int,dias_vac:int,salida:int,cantidad:int}|null
     */
    private function mapaColumnas(array $textos): ?array
    {
        $mapa = [];
        foreach ($textos as $col => $texto) {
            if ($texto === 'empresa') {
                $mapa['empresa'] = $col;
            } elseif ($texto === 'legajo') {
                $mapa['legajo'] = $col;
            } elseif (str_contains($texto, 'nombre')) {
                $mapa['nombre'] = $col;
            } elseif (str_contains($texto, 'periodo')) {
                $mapa['periodo'] = $col;
            } elseif ($texto === 'tabla') {
                $mapa['tabla'] = $col;
            } elseif (str_contains($texto, 'dias')) {
                $mapa['dias_vac'] = $col;
            } elseif ($texto === 'salida') {
                $mapa['salida'] = $col;
            } elseif ($texto === 'cantidad') {
                $mapa['cantidad'] = $col;
            }
        }

        foreach (['empresa', 'legajo', 'periodo', 'salida', 'cantidad'] as $requerida) {
            if (! isset($mapa[$requerida])) {
                return null;
            }
        }
        $mapa['nombre'] = $mapa['nombre'] ?? $mapa['legajo'];
        $mapa['tabla'] = $mapa['tabla'] ?? $mapa['periodo'];
        $mapa['dias_vac'] = $mapa['dias_vac'] ?? $mapa['cantidad'];

        return $mapa;
    }

    private function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim($texto));
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);

        return (string) preg_replace('/\s+/', ' ', $texto);
    }

    private function entero(mixed $valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_numeric($valor)) {
            return (int) $valor;
        }
        $texto = trim((string) $valor);
        if ($texto === '' || ! is_numeric($texto)) {
            return null;
        }

        return (int) $texto;
    }

    private function fecha(mixed $valor): ?string
    {
        if ($valor instanceof \DateTimeInterface) {
            return $valor->format('Y-m-d');
        }
        if (is_numeric($valor) && (float) $valor > 20000) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $valor)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $formato) {
            $fecha = \DateTime::createFromFormat($formato, $texto);
            if ($fecha instanceof \DateTime && $fecha->format($formato) === $texto) {
                return $fecha->format('Y-m-d');
            }
        }

        return null;
    }
}
