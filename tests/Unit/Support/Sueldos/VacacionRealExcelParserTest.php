<?php

namespace Tests\Unit\Support\Sueldos;

use App\Support\Sueldos\VacacionRealExcelParser;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

class VacacionRealExcelParserTest extends TestCase
{
    public function test_lee_el_listado_y_omite_el_duplicado_identico(): void
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setCellValue('A1', 'BIYEMAS SA');
        $hoja->fromArray([
            'Empresa', 'Legajo', 'Nombre', 'PERIODO DE VACA', 'TABLA', 'Dias Vac.', 'Salida', 'CANTIDAD',
        ], null, 'A4');
        $hoja->fromArray([1, 42885280, 'ACOSTA ENZO MARTIN', 202601, 2, 24, '2026-11-01', 7], null, 'A5');
        $hoja->fromArray([1, 45227921, 'SUAREZ MORENO LUCA PATRICIO', 202601, 1, 14, '2027-01-11', 7], null, 'A6');
        $hoja->fromArray([1, 45227921, 'SUAREZ MORENO LUCA PATRICIO', 202601, 1, 14, '2027-01-11', 7], null, 'A7');

        $path = sys_get_temp_dir().'/vacaciones-reales-test.xlsx';
        (new Xlsx($libro))->save($path);

        $leido = (new VacacionRealExcelParser())->leer($path);
        @unlink($path);

        $this->assertSame([], $leido['errores']);
        $this->assertSame(1, $leido['duplicadas']);
        $this->assertCount(2, $leido['filas']);
        $this->assertSame('2026-11-01', $leido['filas'][0]['salida']);
        $this->assertSame(7, $leido['filas'][0]['cantidad']);
        $this->assertSame(202601, $leido['filas'][0]['periodo']);
    }
}
