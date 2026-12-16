<?php

/**
 * Manual de usuario — Stock, módulos, OT y picking (Ferli).
 */
return [
    'titulo' => 'Manual de Usuario',
    'subtitulo' => 'Anita ERP — Stock Ferli: módulos, OT, entradas y picking',
    'version' => '1.0',
    'fecha' => null,
    'empresa' => null,
    'url_base' => null,
    'secciones' => [
        [
            'titulo' => '1. Para quién es este manual',
            'parrafos' => [
                'Guía operativa de Calzados Ferli para el circuito de fábrica y depósito: cómo entra el stock por OT/lote, qué es un módulo (cerrado o Abierto), cómo se consulta el Stock por OT y cómo el picking descuenta pares al facturar.',
                'Complementa el manual general de recepción y movimientos de stock. Acá el foco es el calzado por talle, el número de OT (lote) y el picking de pedidos.',
            ],
            'items' => [
                'Pantallas: Stock → Movimientos de stock, Stock → Stock por OT, Stock → Picking pedidos, Stock → Módulos.',
                'No reemplaza el ABM de artículos ni el de pedidos: asume que el artículo, la combinación y el pedido ya existen.',
            ],
        ],
        [
            'titulo' => '2. Conceptos que hay que manejar juntos',
            'parrafos' => [
                'En Ferli el stock no es solo «cuántos pares del artículo». Cada movimiento lleva artículo, combinación (color), depósito, lote/OT y, casi siempre, una curva de talles. Si se mezcla mal el módulo o el lote, el total de pares puede coincidir y la curva no.',
            ],
            'tabla' => [
                'caption' => 'Piezas del circuito',
                'headers' => ['Concepto', 'Qué es', 'Ejemplo'],
                'rows' => [
                    ['Artículo (SKU)', 'Modelo / línea', '83500104 CAPRI 04 (en Excel: 83-5001-04)'],
                    ['Combinación', 'Color / variante', '1-NEGRO'],
                    ['Módulo', 'Curva de talles de un «cajón» de N pares', '12 Pares (40-44) 2-2-3-3-2'],
                    ['Módulo Abierto', 'Sin curva fija: se tipean talles a mano', 'Código 99 / id 30'],
                    ['Lote / OT', 'Número de orden o lote de stock', '505342'],
                    ['Depósito', 'Ubicación física', 'Tal-E1 (fábrica / entrega)'],
                    ['PS / TT.PS.', 'Pares de la fila (suma de talles)', '48'],
                ],
            ],
        ],
        [
            'titulo' => '3. Módulos cerrados vs Abierto',
            'parrafos' => [
                'Un módulo cerrado del catálogo (Stock → Módulos) define cuántos pares van en cada talle. El más usado en adultos es el de 12 pares. Hay varias curvas de 12: no son intercambiables. Por ejemplo 2-2-3-3-2 (talles 40 a 44) no es lo mismo que 2-3-3-2-2.',
                'El módulo Abierto no tiene cantidades en el catálogo. Sirve para cargar una curva libre o un remanente que ya no arma un módulo cerrado. En el modal de medidas, «Cantidad módulos» multiplica lo que hay en las celdas al cambiar el número; al aceptar solo se guardan los talles finales. No queda grabado «eran 6 módulos».',
            ],
            'tabla' => [
                'caption' => 'Cómo se comporta el modal de medidas',
                'headers' => ['Situación', 'Qué se guarda', 'Al reabrir el movimiento'],
                'rows' => [
                    ['Módulo cerrado + Cantidad módulos = 6', 'Curva del módulo × 6 en cada talle', 'Cantidad módulos vuelve a calcularse (ej. 6)'],
                    ['Abierto + curva base × 6', 'Solo los talles ya multiplicados (ej. 12-18-18-12-12 = 72)', 'Cantidad módulos muestra 1 y la curva total'],
                    ['Abierto tipeando el total a mano', 'Los talles tipados', 'Cantidad módulos = 1'],
                ],
            ],
            'items' => [
                'Si Fernando carga 6 módulos Abierto de curva 2-3-3-2-2, el stock queda en 72 pares: está bien. Al consultar el ENT se ve «Cantidad módulos = 1» con 12-18-18-12-12; eso es presentación, no un error de stock.',
                'Para que al reabrir se vea «6», conviene elegir el módulo cerrado equivalente (ej. 12 PARES 2-3-3-2-2) y poner 6 en Cantidad módulos.',
                'No mezclar en el mismo lote un alta con una curva y un consumo con otra curva distinta: el remanente deja de armar módulos limpios.',
            ],
        ],
        [
            'titulo' => '4. Movimientos que usa el circuito',
            'parrafos' => [
                'Los movimientos viven en Stock → Movimientos de stock. Cada uno genera renglones en articulo_movimiento (cantidad firmada) y el detalle por talle. El saldo del depósito es la suma de esos movimientos; el saldo por lote es la misma suma filtrando el número de OT.',
            ],
            'tabla' => [
                'caption' => 'Tipos frecuentes en fábrica / picking',
                'headers' => ['Abreviatura', 'Nombre', 'Efecto'],
                'rows' => [
                    ['ENT', 'Entrada de mercadería', 'Suma pares al depósito y al lote indicado'],
                    ['ALTAP', 'Alta de producción', 'Igual idea: alta de stock de fábrica'],
                    ['CONOT', 'Consumo de OT', 'Resta pares del lote (picking facturado, baja manual, reasignación)'],
                    ['TRA', 'Transferencia', 'Sale de un depósito y entra en otro'],
                    ['FAC / CONOT al facturar', 'Factura desde picking', 'Descuenta el lote elegido en el picking'],
                ],
            ],
            'items' => [
                'Entrada y salida en el mismo depósito con el mismo total de pares no cambia el saldo del depósito, pero sí cambia el lote. Ejemplo: CONOT −84 del lote viejo + ENT +72 y +12 a lotes nuevos = neto 0 en Tal-E1.',
                'El reporte Stock por OT mira el neto por lote (y depósito). El kardex por depósito mira el neto del depósito sin importar el número de lote.',
            ],
        ],
        [
            'titulo' => '5. Cómo cargar un ENT / alta a un lote',
            'parrafos' => [
                'En Movimientos de stock se elige el tipo ENT (o ALTAP), el depósito, el artículo, la combinación, el módulo y el número de lote. En el modal de medidas se completa la curva. El total de pares del renglón debe coincidir con la suma de talles.',
            ],
            'tabla' => [
                'caption' => 'Checklist de carga',
                'headers' => ['Paso', 'Detalle'],
                'rows' => [
                    ['1', 'Confirmar depósito (ej. Tal-E1) y que el usuario esté autorizado.'],
                    ['2', 'SKU + combinación correctos.'],
                    ['3', 'Preferir módulo cerrado si la curva es de catálogo; Abierto solo si es remanente o curva excepcional.'],
                    ['4', 'Indicar el lote/OT (número que después verá Stock por OT y el picking).'],
                    ['5', 'En Cantidad módulos poner cuántos cajones (si es cerrado) o tipiar/multiplicar en Abierto.'],
                    ['6', 'Controlar Total pares antes de Aceptar y grabar.'],
                ],
            ],
            'items' => [
                'Si se parte un lote viejo en dos números nuevos: primero CONOT (o consumo) del lote origen por la curva completa, después un ENT por cada lote destino con la misma curva partida. Las sumas por talle de los ENT deben igualar el CONOT.',
                'Ejemplo real: del lote 503076 salieron 84 pares (40:14 41:23 42:21 43:12 44:14); entraron 72 al 505342 y 12 al 505343 con la misma curva repartida.',
            ],
        ],
        [
            'titulo' => '6. Stock por OT',
            'parrafos' => [
                'Stock → Stock por OT lista el saldo pendiente por artículo, combinación, lote y depósito. Filtra por marca (Boaonda, etc.), género, ámbito de depósito, rango de lote y estado de la OT. Exporta Excel (el archivo suele llamarse stockot.xlsx).',
            ],
            'tabla' => [
                'caption' => 'Columnas que más se miran',
                'headers' => ['Columna', 'Significado'],
                'rows' => [
                    ['ART. / DESCRIPCION', 'SKU con guiones y combinación (ej. 1-NEGRO)'],
                    ['Talles (40, 41, …)', 'Saldo neto por talle del lote'],
                    ['PS. / TT.PS.', 'Total de pares de la fila'],
                    ['Q / M / N', 'Presentación en módulos: si la curva coincide con el catálogo, muestra la curva unitaria y N = cantidad de módulos; si no arma módulo, Q=X y N=1 con los talles reales'],
                    ['SITUACION', 'Estado comercial / entrega (ej. ENTREGA INMEDIATA)'],
                    ['NUMERO OT DEF', 'Lote / OT y a veces el depósito'],
                ],
            ],
            'items' => [
                'Si el remanente es 8-14-12-6-8 (= 48 pares), el Excel no muestra «12 × 4»: esa curva no es múltiplo exacto de un módulo del catálogo. Igual el stock de 48 es el neto correcto.',
                'Comparar siempre total de pares y curva. Contar solo «cajones de 12» sin mirar talles puede ocultar un desvío de curva.',
            ],
        ],
        [
            'titulo' => '7. Picking de pedidos',
            'parrafos' => [
                'Stock → Picking pedidos prepara líneas de pedidos para facturar. Se crea o elige un número de picking, se cargan líneas del pedido, se indica de qué lote/OT y depósito salen los pares, y al facturar el sistema genera el consumo (CONOT) sobre ese lote.',
            ],
            'tabla' => [
                'caption' => 'Circuito resumido',
                'headers' => ['Paso', 'Qué hace el operador'],
                'rows' => [
                    ['1. Nuevo picking / elegir actual', 'Queda un número de picking activo en la sesión.'],
                    ['2. Traer líneas del pedido', 'Artículo, combinación, módulo del pedido y cantidades por talle.'],
                    ['3. Elegir lote con saldo', 'Modal de lotes pendientes: muestra saldo y, si hay, la curva. Un consumo Abierto no debe esconder el remanente de un lote cargado en módulo cerrado.'],
                    ['4. Confirmar depósito', 'El stock se descuenta del depósito indicado en el picking.'],
                    ['5. Facturar', 'Emite la factura y graba CONOT por los pares del picking.'],
                ],
            ],
            'items' => [
                'El módulo del pedido (ej. 12 pares 2-2-3-3-2) define cómo se consume. Si el lote se había cargado con otra curva (o Abierto), el neto del lote puede quedar «roto» aunque el total de pares cierre.',
                'Consultar pickings del día: pendientes, facturados o todos. Desde el modal se puede abrir un picking o crear uno nuevo.',
                'Al facturar se usa el precio de los talles del pedido (el mismo que debe verse en la grilla del picking).',
            ],
        ],
        [
            'titulo' => '8. Cómo leer un caso de diferencia físico vs sistema',
            'parrafos' => [
                'Cuando en depósito «hay 3 módulos de 12» y Stock por OT muestra 48 pares, el sistema puede estar bien y el conteo físico hablar de cajones, o al revés. El orden de chequeo evita pelearse con el Excel.',
            ],
            'tabla' => [
                'caption' => 'Orden de análisis',
                'headers' => ['Orden', 'Pregunta'],
                'rows' => [
                    ['1', '¿Cuál es el lote/OT y el depósito? (ej. 505342 en Tal-E1)'],
                    ['2', '¿Cuál fue el alta (ENT/ALTAP) y con qué curva y módulo?'],
                    ['3', '¿Qué consumos (CONOT / facturas) hubo y con qué curva?'],
                    ['4', '¿El neto por talle del lote coincide con Stock por OT?'],
                    ['5', '¿El físico son cajones cerrados de qué curva (2-2-3-3-2 u otra)?'],
                    ['6', '¿Hubo reasignación de lote el mismo día (CONOT + ENT neto 0 en el depósito)?'],
                ],
            ],
            'tabla2' => [
                'caption' => 'Ejemplo CAPRI 04 NEGRO (resumen didáctico)',
                'headers' => ['Hecho', 'Pares'],
                'rows' => [
                    ['Saldo del lote 503076 después de una factura', '84'],
                    ['Reasignación: −84 del 503076; +72 al 505342; +12 al 505343', 'Neto depósito 0'],
                    ['Factura desde 505342 (2 módulos 2-2-3-3-2)', '−24 → quedan 48 en 505342'],
                    ['Consumo del 505343', '−12 → lote en 0'],
                    ['Stock por OT (505342)', '48 (curva 8-14-12-6-8)'],
                    ['Si el físico son 3×12', '36 → faltan 12 respecto del sistema (o sobra 1 módulo en el ERP)'],
                ],
            ],
        ],
        [
            'titulo' => '9. Buenas prácticas',
            'items' => [
                'Cargar altas con el módulo cerrado correcto siempre que la curva sea de catálogo.',
                'No renumerar lotes «a ojo»: documentar CONOT del origen + ENT de los destinos con la misma curva partida.',
                'Antes de picking, mirar Stock por OT o el modal de lotes: saldo y curva.',
                'Al facturar, el módulo del pedido debe ser coherente con cómo está armado el stock del lote.',
                'Si Abierto muestra Cantidad módulos = 1 al reabrir, mirar el Total pares y la curva: ahí está lo grabado.',
                'Para diferencias físicas, cruzar talles; no solo el múltiplo de 12.',
            ],
        ],
        [
            'titulo' => '10. Pantallas y permisos',
            'tabla' => [
                'caption' => 'Dónde operar',
                'headers' => ['Menú', 'Para qué'],
                'rows' => [
                    ['Stock → Módulos', 'Alta/consulta de curvas de módulo'],
                    ['Stock → Movimientos de stock', 'ENT, ALTAP, CONOT, TRA, ajustes'],
                    ['Stock → Stock por OT', 'Consulta y Excel de saldos por lote'],
                    ['Stock → Picking pedidos', 'Preparar y facturar contra lote'],
                    ['Ventas → Pedidos', 'Pedido con módulo y talles (origen del picking)'],
                    ['Centro de ayuda', 'Este manual (solo Ferli) y el de recepción/movimientos'],
                ],
            ],
            'parrafos' => [
                'Hace falta permiso de listar/crear movimientos, listar Stock por OT y listar/facturar picking según la tarea. Si una pantalla no aparece en el menú, pedir el ítem de menú y el permiso al administrador.',
            ],
        ],
        [
            'titulo' => '11. Preguntas frecuentes',
            'tabla' => [
                'caption' => 'FAQ',
                'headers' => ['Pregunta', 'Respuesta corta'],
                'rows' => [
                    ['¿Por qué el ENT de 72 muestra 1 módulo al abrirlo?', 'Se cargó como Abierto; solo quedan los talles totales. 72 = 6×12 si la curva es 2-3-3-2-2.'],
                    ['¿ENT +72 y +12 «no tocan» el saldo del depósito?', 'Si antes hubo CONOT −84 del mismo depósito, el neto de la reasignación es 0. Sí mueven el saldo por lote.'],
                    ['¿Stock por OT muestra Q=X?', 'La curva neta no coincide con un módulo del catálogo (remanente «roto»).'],
                    ['¿Puedo consumir 2-2-3-3-2 de un lote cargado 2-3-3-2-2?', 'Sí se puede facturar, pero el remanente deja de ser módulos limpios. Mejor alinear curvas.'],
                    ['¿Dónde veo el historial del lote?', 'Movimientos de stock filtrando artículo/lote, o el detalle detrás de Stock por OT / kardex.'],
                ],
            ],
        ],
    ],
];
