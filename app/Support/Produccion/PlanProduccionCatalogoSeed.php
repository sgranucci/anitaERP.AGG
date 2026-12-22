<?php

namespace App\Support\Produccion;

/**
 * Catálogo inicial de las planillas de El Bierzo (hojas del 21/12/2026).
 * Después de la migración se edita en Configuración → Producción.
 */
final class PlanProduccionCatalogoSeed
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function columnas(): array
    {
        return [
            ['codigo' => 'villa', 'nombre' => 'Villa', 'bloque' => 'inyeccion', 'grupo' => 'Cerdo 25%', 'kg_carro' => 450, 'pct_inyeccion' => 25, 'orden' => 10],
            ['codigo' => 'panceta_ahumada', 'nombre' => 'Panceta ahumada', 'bloque' => 'inyeccion', 'grupo' => 'Cerdo 25%', 'kg_carro' => 480, 'pct_inyeccion' => 25, 'orden' => 20],
            ['codigo' => 'panceta_grassetto', 'nombre' => 'Panceta ahumada Grassetto', 'bloque' => 'inyeccion', 'grupo' => 'Cerdo 35%', 'kg_carro' => 480, 'pct_inyeccion' => 35, 'orden' => 30],
            ['codigo' => 'pastron', 'nombre' => 'Pastrón', 'bloque' => 'inyeccion', 'grupo' => 'Vacuno 60%', 'kg_carro' => 300, 'pct_inyeccion' => 60, 'orden' => 40],
            ['codigo' => 'lomo', 'nombre' => 'Lomo', 'bloque' => 'inyeccion', 'grupo' => 'Vacuno 50%', 'kg_carro' => 450, 'pct_inyeccion' => 50, 'orden' => 50],
            ['codigo' => 'jamon_bierzo', 'nombre' => 'Jamón Bierzo', 'bloque' => 'inyeccion', 'grupo' => 'Cerdo 50%', 'kg_carro' => 450, 'pct_inyeccion' => 50, 'orden' => 60],
            ['codigo' => 'jamon_clasico', 'nombre' => 'Jamón clásico', 'bloque' => 'inyeccion', 'grupo' => 'Cerdo 65%', 'kg_carro' => 450, 'pct_inyeccion' => 65, 'orden' => 70],
            ['codigo' => 'paleta', 'nombre' => 'Paleta', 'bloque' => 'inyeccion', 'grupo' => 'Fiambre de cerdo 110%', 'kg_carro' => 450, 'pct_inyeccion' => 110, 'orden' => 80],
            ['codigo' => 'pata', 'nombre' => 'Pata', 'bloque' => 'inyeccion', 'grupo' => 'Fiambre de cerdo 110%', 'kg_carro' => 450, 'pct_inyeccion' => 110, 'orden' => 90],
            ['codigo' => 'fiambre_lomo', 'nombre' => 'Lomo', 'bloque' => 'inyeccion', 'grupo' => 'Fiambre de cerdo 110%', 'kg_carro' => 450, 'pct_inyeccion' => 110, 'orden' => 100],
            ['codigo' => 'extra', 'nombre' => 'Extra', 'bloque' => 'inyeccion', 'grupo' => 'Fiambre de cerdo 130%', 'kg_carro' => 450, 'pct_inyeccion' => 130, 'orden' => 110],
            ['codigo' => 'cristal', 'nombre' => 'Cristal', 'bloque' => 'inyeccion', 'grupo' => 'Fiambre de pollo 160%', 'kg_carro' => 450, 'pct_inyeccion' => 160, 'orden' => 120],
            ['codigo' => 'bierzo', 'nombre' => 'Bierzo', 'bloque' => 'inyeccion', 'grupo' => 'Fiambre de pollo 250%', 'kg_carro' => 450, 'pct_inyeccion' => 250, 'orden' => 130],
            ['codigo' => 'fiambre_1154', 'nombre' => '1154', 'bloque' => 'inyeccion', 'grupo' => 'Fiambre de pollo 150%', 'kg_carro' => 450, 'pct_inyeccion' => 150, 'orden' => 140],
            ['codigo' => 'cuero_bombo', 'nombre' => 'Cuero en bombo', 'bloque' => 'emulsion', 'grupo' => 'Emulsiones', 'kg_carro' => 1800, 'pct_inyeccion' => null, 'orden' => 150],
            ['codigo' => 'cuero_cocidos', 'nombre' => 'Cuero para cocidos', 'bloque' => 'emulsion', 'grupo' => 'Emulsiones', 'kg_carro' => 420, 'pct_inyeccion' => null, 'orden' => 160],
            ['codigo' => 'cuero_secos', 'nombre' => 'Cuero para secos', 'bloque' => 'emulsion', 'grupo' => 'Emulsiones', 'kg_carro' => 360, 'pct_inyeccion' => null, 'orden' => 170],
            ['codigo' => 'mdm', 'nombre' => 'MDM', 'bloque' => 'emulsion', 'grupo' => 'Emulsiones', 'kg_carro' => 455, 'pct_inyeccion' => null, 'orden' => 180],
            ['codigo' => 'salch_jamon', 'nombre' => 'Salchichón jamón', 'bloque' => 'emulsion', 'grupo' => 'Salchichones', 'kg_carro' => 550, 'pct_inyeccion' => null, 'orden' => 190],
            ['codigo' => 'salch_primavera', 'nombre' => 'Salchichón primavera', 'bloque' => 'emulsion', 'grupo' => 'Salchichones', 'kg_carro' => 515, 'pct_inyeccion' => null, 'orden' => 200],
            ['codigo' => 'salch_familiar', 'nombre' => 'Salchichón familiar', 'bloque' => 'emulsion', 'grupo' => 'Salchichones', 'kg_carro' => 515, 'pct_inyeccion' => null, 'orden' => 210],
            ['codigo' => 'mort_bierzo', 'nombre' => 'Mortadela Bierzo', 'bloque' => 'emulsion', 'grupo' => 'Mortadela', 'kg_carro' => 460, 'pct_inyeccion' => null, 'orden' => 220],
            ['codigo' => 'mort_bologna', 'nombre' => 'Mortadela Bologna', 'bloque' => 'emulsion', 'grupo' => 'Mortadela', 'kg_carro' => 485, 'pct_inyeccion' => null, 'orden' => 230],
            ['codigo' => 'mort_familiar', 'nombre' => 'Mortadela familiar', 'bloque' => 'emulsion', 'grupo' => 'Mortadela', 'kg_carro' => 460, 'pct_inyeccion' => null, 'orden' => 240],
            ['codigo' => 'queso', 'nombre' => 'Queso de cerdo', 'bloque' => 'emulsion', 'grupo' => 'Queso de cerdo', 'kg_carro' => 390, 'pct_inyeccion' => null, 'orden' => 250],
            ['codigo' => 'fino', 'nombre' => 'Fino', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 265, 'pct_inyeccion' => null, 'orden' => 260],
            ['codigo' => 'grueso', 'nombre' => 'Grueso', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 265, 'pct_inyeccion' => null, 'orden' => 270],
            ['codigo' => 'longaniza', 'nombre' => 'Longaniza', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 265, 'pct_inyeccion' => null, 'orden' => 280],
            ['codigo' => 'crespon', 'nombre' => 'Crespón', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 215, 'pct_inyeccion' => null, 'orden' => 290],
            ['codigo' => 'milan', 'nombre' => 'Milán', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 265, 'pct_inyeccion' => null, 'orden' => 300],
            ['codigo' => 'milan_1154', 'nombre' => 'M. 1154', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 265, 'pct_inyeccion' => null, 'orden' => 310],
            ['codigo' => 'colorado', 'nombre' => 'Colorado', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 300, 'pct_inyeccion' => null, 'orden' => 320],
            ['codigo' => 'espanol', 'nombre' => 'Español', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 270, 'pct_inyeccion' => null, 'orden' => 330],
            ['codigo' => 'fuet', 'nombre' => 'Fuet', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 215, 'pct_inyeccion' => null, 'orden' => 340],
            ['codigo' => 'fuet_color', 'nombre' => 'Fuet color', 'bloque' => 'seco', 'grupo' => 'Secos de vacío', 'kg_carro' => 215, 'pct_inyeccion' => null, 'orden' => 350],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function articulos(): array
    {
        $n = 0;
        $fila = function (array $datos) use (&$n): array {
            $n += 10;

            return array_merge([
                'orden' => $n,
                'sku' => null,
                'columna' => null,
                'bloque_calculo' => null,
                'abre_calculo' => false,
                'kg_unidad' => null,
            ], $datos);
        };

        return [
            $fila(['sku' => '317', 'nombre' => 'Jamón Cocido Villafranca x 4', 'bloque' => 'cocidos', 'columna' => 'villa', 'kg_unidad' => 3.90]),
            $fila(['sku' => '318', 'nombre' => 'Jamón Cocido C/C Villafranca', 'bloque' => 'cocidos', 'columna' => 'villa', 'kg_unidad' => 5.67]),
            $fila(['sku' => '323', 'nombre' => 'Jamón Cocido Oval', 'bloque' => 'cocidos', 'columna' => 'jamon_clasico', 'kg_unidad' => 3.76]),
            $fila(['sku' => '320', 'nombre' => 'Jamón Cocido Clásico x 7 Kg', 'bloque' => 'cocidos', 'columna' => 'jamon_clasico', 'kg_unidad' => 7.04]),
            $fila(['sku' => '319', 'nombre' => 'Jamón Cocido Clásico x 4', 'bloque' => 'cocidos', 'columna' => 'jamon_clasico', 'kg_unidad' => 3.67]),
            $fila(['sku' => '315', 'nombre' => 'Fiambre de PATA de cerdo Oval', 'bloque' => 'cocidos', 'columna' => 'pata', 'kg_unidad' => 4.00]),
            $fila(['sku' => '324', 'nombre' => 'Fiambre de PALETA Extra x 7', 'bloque' => 'cocidos', 'columna' => 'paleta', 'kg_unidad' => 7.00]),
            $fila(['sku' => '329', 'nombre' => 'Fiambre de PALETA Extra', 'bloque' => 'cocidos', 'columna' => 'extra', 'kg_unidad' => 4.00]),
            $fila(['sku' => '331', 'nombre' => 'Fiambre de Paleta OVAL', 'bloque' => 'cocidos', 'columna' => 'paleta', 'kg_unidad' => 4.04]),
            $fila(['sku' => '332', 'nombre' => 'Fiambre de Paleta s/Grasa OVAL', 'bloque' => 'cocidos', 'columna' => 'paleta', 'kg_unidad' => 3.74]),
            $fila(['sku' => '427', 'nombre' => 'Fiambre p/emp. 1154', 'bloque' => 'cocidos', 'columna' => 'fiambre_1154', 'kg_unidad' => 6.07]),
            $fila(['sku' => '433', 'nombre' => 'Fiambre p/emp. Cristal', 'bloque' => 'cocidos', 'columna' => 'cristal', 'kg_unidad' => 5.57]),
            $fila(['sku' => '434', 'nombre' => 'Fiam. Cristal x 3', 'bloque' => 'cocidos', 'columna' => 'cristal', 'kg_unidad' => 3.18]),
            $fila(['sku' => '435', 'nombre' => 'Fiambre Cristal x 3 Cilindro', 'bloque' => 'cocidos', 'columna' => 'cristal', 'kg_unidad' => 2.73]),
            $fila(['sku' => '436', 'nombre' => 'Fiambre P/emp. Bierzo', 'bloque' => 'cocidos', 'columna' => 'bierzo', 'kg_unidad' => 6.17]),
            $fila(['sku' => null, 'nombre' => 'Bondiola en proceso - secadero', 'bloque' => 'proceso', 'kg_unidad' => null]),
            $fila(['sku' => null, 'nombre' => 'Bondiola en proceso - cámara', 'bloque' => 'proceso', 'kg_unidad' => null]),
            $fila(['sku' => '242', 'nombre' => 'Bondiola al vacío', 'bloque' => 'cocidos', 'bloque_calculo' => 'bondiolas', 'abre_calculo' => true, 'kg_unidad' => 1.00]),
            $fila(['sku' => '234', 'nombre' => 'Panceta ahum. C/C', 'bloque' => 'cocidos', 'columna' => 'panceta_ahumada', 'kg_unidad' => 0.94]),
            $fila(['sku' => '226', 'nombre' => 'Panceta C/Cuero/190', 'bloque' => 'cocidos', 'columna' => 'panceta_ahumada', 'kg_unidad' => 1.20]),
            $fila(['sku' => '236', 'nombre' => 'Panceta ahumada C/C entera', 'bloque' => 'cocidos', 'columna' => 'panceta_ahumada', 'kg_unidad' => 2.78]),
            $fila(['sku' => '225', 'nombre' => 'Panceta C/C 1154', 'bloque' => 'cocidos', 'columna' => 'panceta_ahumada', 'kg_unidad' => 1.20]),
            $fila(['sku' => '241', 'nombre' => 'Panceta Monteberico', 'bloque' => 'cocidos', 'columna' => 'panceta_ahumada', 'kg_unidad' => 1.20]),
            $fila(['sku' => '237', 'nombre' => 'Panceta Grassetto', 'bloque' => 'cocidos', 'columna' => 'panceta_grassetto', 'kg_unidad' => 1.20]),
            $fila(['sku' => null, 'nombre' => 'Panceta salada en proceso', 'bloque' => 'proceso']),
            $fila(['sku' => '235', 'nombre' => 'Panceta salada', 'bloque' => 'cocidos', 'kg_unidad' => 0.90]),
            $fila(['sku' => '240', 'nombre' => 'Lomo de cerdo ahumado', 'bloque' => 'cocidos', 'columna' => 'lomo', 'kg_unidad' => 1.25]),
            $fila(['sku' => '228', 'nombre' => 'Lomo ahumado/190', 'bloque' => 'cocidos', 'columna' => 'lomo', 'kg_unidad' => 1.30]),
            $fila(['sku' => '238', 'nombre' => 'Lomo ahumado Grassetto', 'bloque' => 'cocidos', 'columna' => 'lomo', 'kg_unidad' => 1.00]),
            $fila(['sku' => '239', 'nombre' => 'Lomo de cerdo ahumado t/suizo', 'bloque' => 'cocidos', 'columna' => 'lomo', 'kg_unidad' => 1.00]),
            $fila(['sku' => '243', 'nombre' => 'Pastrón', 'bloque' => 'cocidos', 'columna' => 'pastron', 'kg_unidad' => 1.70]),
            $fila(['sku' => '227', 'nombre' => 'Pastrón/190', 'bloque' => 'cocidos', 'columna' => 'pastron', 'kg_unidad' => 1.60]),
            $fila(['sku' => '527', 'nombre' => 'Salchichón con jamón', 'bloque' => 'cocidos', 'columna' => 'salch_jamon', 'kg_unidad' => 3.00]),
            $fila(['sku' => '528', 'nombre' => 'Salchichón primavera', 'bloque' => 'cocidos', 'columna' => 'salch_primavera', 'kg_unidad' => 2.96]),
            $fila(['sku' => '529', 'nombre' => 'Salchichón prima. familiar x 300 gr', 'bloque' => 'cocidos', 'columna' => 'salch_familiar', 'kg_unidad' => 6.00]),
            $fila(['sku' => '530', 'nombre' => 'Mortadela familiar x 300 grs', 'bloque' => 'cocidos', 'columna' => 'mort_familiar', 'bloque_calculo' => 'mortadelas', 'abre_calculo' => true, 'kg_unidad' => 6.00]),
            $fila(['sku' => '531', 'nombre' => 'Mortadela', 'bloque' => 'cocidos', 'columna' => 'mort_bierzo', 'bloque_calculo' => 'mortadelas', 'abre_calculo' => true, 'kg_unidad' => 4.30]),
            $fila(['sku' => '534', 'nombre' => 'Mortadela Bologna', 'bloque' => 'cocidos', 'columna' => 'mort_bologna', 'kg_unidad' => 2.95]),
            $fila(['sku' => '50', 'nombre' => 'Mort. Bologna BPG', 'bloque' => 'cocidos', 'columna' => 'mort_bologna', 'kg_unidad' => 4.00]),
            $fila(['sku' => '535', 'nombre' => 'Queso de cerdo', 'bloque' => 'cocidos', 'columna' => 'queso', 'kg_unidad' => 2.40]),
            $fila(['sku' => '645', 'nombre' => 'Arrollado de pollo', 'bloque' => 'terceros', 'kg_unidad' => 1.70]),
            $fila(['sku' => '647', 'nombre' => 'Matambre arrollado vac.', 'bloque' => 'terceros', 'kg_unidad' => 1.70]),
            $fila(['sku' => '660', 'nombre' => 'Jamón crudo deshuesado', 'bloque' => 'terceros', 'kg_unidad' => 11.00]),
            $fila(['sku' => '661', 'nombre' => 'Jamón crudo serrano barra', 'bloque' => 'terceros', 'kg_unidad' => 9.00]),
            $fila(['sku' => '653', 'nombre' => 'Jamón crudo x 100 gs', 'bloque' => 'terceros', 'kg_unidad' => 1.20]),
            $fila(['sku' => '116', 'nombre' => 'Longaniza Calabresa', 'bloque' => 'secos', 'columna' => 'longaniza', 'bloque_calculo' => 'blancos', 'abre_calculo' => true, 'kg_unidad' => 7.00]),
            $fila(['sku' => '117', 'nombre' => 'Longaniza Bastón', 'bloque' => 'secos', 'columna' => 'longaniza', 'bloque_calculo' => 'blancos', 'abre_calculo' => true, 'kg_unidad' => 2.00]),
            $fila(['sku' => '115', 'nombre' => 'Salame grueso T/C bastón', 'bloque' => 'secos', 'columna' => 'grueso', 'bloque_calculo' => 'blancos', 'abre_calculo' => true, 'kg_unidad' => 2.40]),
            $fila(['sku' => '108', 'nombre' => 'Salamín picado fino', 'bloque' => 'secos', 'columna' => 'fino', 'bloque_calculo' => 'blancos', 'abre_calculo' => true, 'kg_unidad' => 8.00]),
            $fila(['sku' => '109', 'nombre' => 'Salamín picado grueso', 'bloque' => 'secos', 'columna' => 'grueso', 'bloque_calculo' => 'blancos', 'abre_calculo' => true, 'kg_unidad' => 9.00]),
            $fila(['sku' => '119', 'nombre' => 'Chorizo Candelario', 'bloque' => 'secos', 'columna' => 'colorado', 'bloque_calculo' => 'colorados', 'abre_calculo' => true, 'kg_unidad' => 6.80]),
            $fila(['sku' => '122', 'nombre' => 'Española corta / larga', 'bloque' => 'secos', 'columna' => 'espanol', 'bloque_calculo' => 'colorados', 'abre_calculo' => true, 'kg_unidad' => 1.00]),
            $fila(['sku' => '147', 'nombre' => 'Bastón española', 'bloque' => 'secos', 'columna' => 'espanol', 'bloque_calculo' => 'colorados', 'abre_calculo' => true, 'kg_unidad' => 2.00]),
            $fila(['sku' => '155', 'nombre' => 'Salame tipo fuet', 'bloque' => 'secos', 'columna' => 'fuet', 'bloque_calculo' => 'fuet', 'abre_calculo' => true, 'kg_unidad' => 1.50]),
            $fila(['sku' => '157', 'nombre' => 'Salame tipo fuet colorado', 'bloque' => 'secos', 'columna' => 'fuet_color', 'bloque_calculo' => 'fuet', 'abre_calculo' => true, 'kg_unidad' => 1.50]),
            $fila(['sku' => '118', 'nombre' => 'Salame tipo español', 'bloque' => 'secos', 'columna' => 'espanol', 'bloque_calculo' => 'milanes', 'abre_calculo' => true, 'kg_unidad' => 2.50]),
            $fila(['sku' => '103', 'nombre' => 'Salame Milán 1154', 'bloque' => 'secos', 'columna' => 'milan_1154', 'bloque_calculo' => 'milanes', 'abre_calculo' => true, 'kg_unidad' => 2.40]),
            $fila(['sku' => '105', 'nombre' => 'Salame Crespón premium', 'bloque' => 'secos', 'columna' => 'crespon', 'bloque_calculo' => 'milanes', 'abre_calculo' => true, 'kg_unidad' => 1.70]),
            $fila(['sku' => '150', 'nombre' => 'Salame Milán Bierzo', 'bloque' => 'secos', 'columna' => 'milan', 'bloque_calculo' => 'milanes', 'abre_calculo' => true, 'kg_unidad' => 3.20]),
            $fila(['sku' => '151', 'nombre' => 'Salame Milán chico', 'bloque' => 'secos', 'columna' => 'milan', 'bloque_calculo' => 'milanes', 'abre_calculo' => true, 'kg_unidad' => 1.72]),
        ];
    }
}
