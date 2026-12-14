<?php

/**
 * Manual de usuario — Facturación, remitos, COT y certificados sanitarios.
 * Solo El Bierzo. Operatoria de planta y administración.
 */
return [
    'titulo' => 'Manual de Usuario',
    'subtitulo' => 'Anita ERP — Facturación, remitos, COT y certificados sanitarios',
    'version' => '1.3',
    'fecha' => null,
    'empresa' => 'EL BIERZO',
    'url_base' => null,
    'secciones' => [
        [
            'titulo' => '1. Para qué es este manual',
            'parrafos' => [
                'Este manual es la operatoria de facturación de El Bierzo en Anita ERP: factura a mano, factura desde un pedido, factura desde un remito, remito (incluido el remito Z), código de operación de traslado (COT) ante ARBA y certificado sanitario SENASA. Incluye la réplica a Anita, el numerador de remito, el programa de impresión (pedido solo con coeficiente, salidas sin cola y por mail), el origen de pedido ERP vs Anita, el redondeo de bonificaciones a cuatro decimales, Emite NC, el ajuste fiscal de percepción (NC para devolver / ND para cobrar solo percepción), la cobranza al contado en mostrador, el reporte de facturación y cobranzas, SIRCIP y la compensación cliente–proveedor.',
                'Está en el Centro de ayuda, junto al manual de pedidos. El de pedidos explica la carga, la pesada y la política comercial del cliente. Este empieza cuando ya hay mercadería para documentar, trasladar o facturar.',
                'La letra del comprobante fiscal no se elige a mano. Sale de la condición de IVA del cliente: A, B u otra. El código visible queda así: FAC A-00010-00001234 (tipo, letra, punto de venta de cinco dígitos y número de ocho).',
                'Multicheque (cheques de varios clientes en un solo ingreso) se documenta en el manual de Caja → Ingresos y egresos. Este manual solo remite a esa pantalla. La división Villafranca (segunda pata de la factura) tiene ejemplar interno aparte hacia /NAS/bierzo/manuales.',
            ],
            'tabla' => [
                'caption' => 'Pantallas de este manual',
                'headers' => ['Pantalla', 'Menú', 'Ruta'],
                'rows' => [
                    ['Facturas', 'Ventas → Facturas', 'ventas/factura'],
                    ['Ajuste de percepción', 'Desde el listado de facturas (acción de fila)', 'ventas/factura/ajuste-percepcion/{id}'],
                    ['Pedidos', 'Ventas → Pedidos', 'ventas/pedido'],
                    ['Remitos', 'Ventas → Remitos', 'ventas/remito'],
                    ['Asignar remitos a facturas', 'Ventas, al lado de Remitos', 'ventas/asignacion-remito-factura'],
                    ['Facturación y cobranzas', 'Ventas → Facturación y cobranzas', 'ventas/facturacion-cobranzas'],
                    ['COT electrónico ARBA', 'Ventas → COT electrónico ARBA', 'ventas/cot-electronico'],
                    ['Certificados sanitarios', 'Ventas → Certificados sanitarios', 'ventas/certificado-sanitario'],
                    ['Programas de impresión', 'Ventas → Programas de impresión', 'ventas/programa-impresion'],
                    ['Configura salida', 'Configuración → Configura salida', 'configuracion/salida'],
                    ['Configuración COT', 'Configuración → Configuración por módulo → Ventas', 'ventas/cot-configuracion'],
                    ['Configuración mostrador', 'Configuración → por módulo → Ventas', 'ventas/facturacion-mostrador-configuracion'],
                    ['SIRCIP DDJJ', 'Contable → SIRCIP DDJJ', 'contable/sircip-ddjj'],
                    ['Compensación cliente–proveedor', 'Caja / Cuentas a pagar → Compensación', 'caja/compensacion'],
                    ['Multicheque (remisión)', 'Caja → Ingresos y egresos', 'caja/ingresoegreso'],
                ],
            ],
        ],
        [
            'titulo' => '2. Antes de facturar: el cliente',
            'parrafos' => [
                'La política comercial del cliente define hasta dónde llega el circuito. El nombre del tipo de suspensión es el motivo (deuda, proforma, etc.). La cobranza sigue disponible en todos los casos. La nota de crédito sí se puede emitir aunque el cliente sea moroso, proforma o suspendido, si tiene «Emite NC» (capítulo 16).',
            ],
            'tabla' => [
                'caption' => 'Qué se puede hacer',
                'headers' => ['Política', 'Pedido', 'Remito', 'Factura'],
                'rows' => [
                    ['Normal', 'Sí', 'Sí', 'Sí'],
                    ['Moroso', 'Sí', 'No', 'No'],
                    ['Proforma', 'Sí', 'Sí', 'No, hasta el cobro'],
                    ['Suspendido', 'No aparece para un alta nueva', 'No', 'No'],
                ],
            ],
            'parrafos2' => [
                'Mensajes habituales: «El cliente está suspendido: no se puede facturar.», «es moroso: no se puede facturar.», «es proforma: se puede pedir y boletar, no se puede facturar hasta el cobro.». El cliente DESPACHO no se factura ni se remite: el pedido se cumple con Transferir al despacho (capítulo del stock del depósito). Si ARCA marca problemas de padrón, el sistema corta con «Problemas en ARCA: no puede operar con este cliente.». Clientes regularizados (APOC) pueden operar según el control ARCA vigente.',
                'Un pedido o un remito ya grabado se puede abrir aunque el cliente haya pasado a suspendido después. Facturar ese documento sigue bloqueado.',
            ],
        ],
        [
            'titulo' => '3. Factura a mano',
            'parrafos' => [
                'Ventas → Facturas → Nuevo. Sirve para un comprobante que no nace de un pedido ni de un remito ya cargado. En El Bierzo, guardar esta factura no crea un remito. El remito nace al facturar un pedido o al facturar un remito que ya existe.',
                'El alta usa la grilla de cajas, piezas y kilos. La cantidad que se factura es el kilo del renglón. La pesada de planta no interviene en esta pantalla: eso es del pedido.',
                'El listado de facturas es un workbench (QBE, vistas, columnas). Hay acción de enviar por mail (permiso enviar-factura-mail), ajuste de percepción (capítulo 17) y reimpresión. Artículos con suma_kilos apagado (flete) entran en importe pero no en el total de kilos ni en abasto.',
            ],
            'items' => [
                'Elegí el tipo de transacción (código, Enter, F1 o lupa). Por defecto queda el tipo de factura del usuario. Si el total supera el tope de factura de crédito electrónica ($ 5.549.862), el sistema puede sugerir FCE.',
                'Elegí el cliente. En esta pantalla solo aparecen clientes a los que se puede facturar.',
                'Completá vendedor, lugar de entrega, fecha, moneda, reparto, punto de venta, actividad ARCA, depósito y punto de venta del remito. El punto de venta del remito es obligatorio en pantalla aunque esta factura a mano no emita remito.',
                'Agregá renglones. Artículo facturable con F1 o lupa, o un concepto sin artículo. Cargá cajas, piezas y kilos. El precio de mercadería viene de la lista y no se tipea.',
                'Revisá el pie: total de cajas, unidades, kilos y la tabla Concepto / Tasa / Importe.',
                'Guardar. Si ARCA responde, el mensaje es «Comprobante {código} generado con éxito» y vuelve al listado.',
            ],
            'tabla' => [
                'caption' => 'Campos de cabecera',
                'headers' => ['Campo', 'Qué cargar'],
                'rows' => [
                    ['Tipo de transacción', 'FAC, FCE, NC, ND u otro. La letra la pone el IVA del cliente.'],
                    ['Comprobante ref.', 'Solo en nota de crédito o débito electrónica. Ejemplo: FCE A-00008-00001234.'],
                    ['Punto de venta', 'Punto fiscal. El sistema lo recuerda por usuario.'],
                    ['Vendedor', 'Obligatorio. Código y lupa.'],
                    ['Lugar de entrega', 'Si el cliente tiene lugares cargados, hay que elegir uno.'],
                    ['Dto. línea / Dto. pie', 'Porcentajes. En El Bierzo el precio de lista queda en el renglón y el descuento va al pie.'],
                    ['Reparto', 'Código de transporte. Vacío no corta la factura a mano.'],
                    ['Depósito', 'Código de depósito, con consulta. No es un desplegable de tabla.'],
                    ['Leyendas', 'Texto libre del comprobante.'],
                ],
            ],
            'parrafos2' => [
                'La primera vez el sistema propone puntos de venta y después recuerda lo que el usuario eligió. Preferencia de producción (clarisad, cdacurso): factura 00010 y remito 00001. Si todavía no hay preferencia, el default de factura sale de FACTURACION_PUNTOVENTA_DEFAULT_CODIGO (producción: 00010; prueba histórica 00008). Remito: 00001 / 00099 según perfil. La pata Villafranca de una factura dividida no pisa esa preferencia: su PV lo fija el plan de división.',
                'Sin artículo hay que indicar alícuota (Exento, 10,5 % o 21 %) y un concepto: en El Bierzo el concepto es obligatorio en ese renglón. El ícono de regalo deja el ítem sin cargo si el usuario tiene el permiso. En pantalla las cajas, piezas y kilos se muestran con dos decimales; al aplicar un descuento por cantidad (bonificación) el recálculo de cajas usa cuatro decimales para no perder fracción (igual en pedido y remito).',
                'Abrir un comprobante ya emitido sirve para verlo, reimprimirlo, enviarlo por mail o generar una nota de crédito. El botón Actualizar de esa pantalla no reescribe la factura fiscal. Se pueden copiar ítems entre facturas cuando la pantalla lo ofrece.',
            ],
        ],
        [
            'titulo' => '4. Qué pasa al guardar la factura',
            'parrafos' => [
                'Al guardar, el sistema vuelve a calcular impuestos, pide número y graba la venta, los ítems, el asiento y la cuenta corriente. ARCA responde antes de volver al listado. La copia a Anita (comprobante y cuenta corriente) sale después, en segundo plano, para no hacer esperar al operador. Si Anita falla, la factura ya está numerada en ARCA y el sistema reintenta.',
                'En El Bierzo la réplica a Anita se enciende o apaga con el flag del servidor BIERZO_FACTURACION_GRABA_ANITA. Encendido (true) es el modo de operación: escribe el bridge (venta, vencae, ctamov, pendmae y numerador). Apagado deja la factura en el ERP y en ARCA sin tocar Anita. Tras cambiar el flag hay que limpiar la config y reiniciar los workers de cola.',
            ],
            'tabla' => [
                'caption' => 'De dónde sale el número',
                'headers' => ['Modo del punto de venta', 'Quién numera'],
                'rows' => [
                    ['Electrónico (CAE)', 'ARCA entrega el número y el CAE.'],
                    ['CAEA o manual', 'El ERP numera. En CAEA, Anita también avanza su numerador al cerrar.'],
                    ['Remito (REM R)', 'Al facturar el pedido o el remito, el ERP reserva el número con Anita (último REM de ese punto de venta más uno) y lo graba en el remito. La cola diferida no vuelve a avanzar el numerador.'],
                ],
            ],
            'items' => [
                'Si ARCA no responde por un corte, el punto 00010 y el punto 00009 reintentan solos en el punto CAEA 00005. El aviso dice «Comprobante emitido con CAEA por contingencia ARCA.». La espera de ARCA en este circuito es de 18 segundos.',
                'El punto 00008 es de prueba: no tiene numerador en Anita. El último número CAEA forzado es 43; el próximo sale 44.',
                'La impresión no es automática por el solo hecho de guardar. Si hay un programa de impresión marcado para dispararse al facturar, se abre la sesión (PDF y/o impresora, según ese programa).',
                'Si la grabación Anita está apagada y el circuito pide numerar remito: «No se puede numerar el remito: la grabación Anita está apagada (BIERZO_FACTURACION_GRABA_ANITA=false).…».',
            ],
            'parrafos2' => [
                'Toda factura, nota de débito o nota de crédito letra B calcula percepción de ingresos brutos de CABA, aunque la letra B apague el resto de las percepciones de otras provincias. La alícuota sale del padrón AGIP si está cargado; si no, de la tasa de la provincia. Si el importe no llega al mínimo de percepción, no se percibe. Siguen vigentes el certificado de no retención y las exclusiones de la ficha del cliente. La percepción de IVA del 3 % en letra B no se cobra. La de no categorizado sí, cuando corresponde. En jurisdicción SIRCIP habilitada rige el capítulo 20.',
            ],
        ],
        [
            'titulo' => '5. Facturar un pedido',
            'parrafos' => [
                'El botón Factura está en el pedido (ventas/pedido/{id}/editar) si el pedido no está Facturado, Generó remito ni Suspendido y no fue transferido al despacho. También está en el listado, en la fila, cuando el pedido está Pendiente, no fue al despacho y hay al menos un ítem pendiente con pesada. Si no cumple, el mensaje es «El pedido no está pesado o no se puede facturar.».',
                'Se factura la pesada, no los kilos teóricos del pedido. Entran solo ítems pendientes con pesada mayor a cero. Cajas y piezas van las del pedido. El precio es el del pedido; si el renglón tiene descuento, la factura toma el precio de lista menos ese porcentaje. En El Bierzo los descuentos de pie del modal están ocultos: vale el descuento del pedido. Si hay descuento de línea, los kilos bonificados se redondean a un decimal.',
                'Un renglón sin cargo (precio 0, permiso de regalo o importado desde Anita) no se factura por importe. Si el regalo es del mismo artículo que el renglón con cargo, unid/kg/cajas se acumulan en la columna PEDIDO de esa línea y la pesada del regalo (si hay) va a P.BONIF. del remito. Si es otro SKU, el PDF del remito muestra esa línea con Pesada en 0 y los kilos en Bonificación. En la orden de pedido impresa no hay columna P.BONIF.: el regalo sale como renglón propio a precio 0.',
                'Desde el listado, el ícono Factura de la fila abre el mismo modal y arrastra el transporte/reparto del pedido. Un pedido de origen Anita se factura igual (con pesada); la edición previa de ese pedido en el ERP está limitada (capítulo 25).',
            ],
            'items' => [
                'Con la pesada cargada, pulsá Factura (edición o listado). Se abre Facturación de Pedido.',
                'La fecha es la del día y es solo lectura. Revisá tipo de transacción, punto de venta, cliente, lugar de entrega, punto de venta del remito, actividad ARCA y reparto.',
                'La grilla muestra artículo, descripción, unidad, cajas, piezas, Pesada, Bonificación y precio. Podés cargar bultos y leyenda.',
                'El sistema calcula un preview. Si hay error, lo muestra en el aviso del cuadro.',
                'Genera Factura.',
            ],
            'tabla' => [
                'caption' => 'Qué queda grabado',
                'headers' => ['Documento', 'Resultado'],
                'rows' => [
                    ['Factura', 'Número y CAE o CAEA. Impuestos iguales a la factura a mano, incluida la percepción de CABA en letra B.'],
                    ['Remito', 'REM letra R. El número se reserva en Anita al facturar (último REM del punto de venta más uno) y queda Facturado y vinculado a la factura.'],
                    ['Pedido', 'Pasa a Facturado. Los ítems sin pesada se cierran como falta de stock.'],
                    ['Remito que ya existía', 'Si el pedido ya tenía un remito pendiente sin factura, no se crea otro: se marca facturado y se engancha a la factura.'],
                    ['Impresión Pedido', 'Si el programa tiene «Solo imprimir el pedido con cliente con coeficiente», el Pedido entra en la sesión solo cuando el cliente tiene coeficiente de división. Factura y remito sí salen igual. Una impresión explícita solo del Pedido no se filtra.'],
                ],
            ],
            'parrafos2' => [
                'No se emite una nota de crédito desde este botón: «No se puede generar una nota de crédito desde un pedido. Use un tipo de factura.». Si el total da cero, no emite. Un doble clic queda trabado 180 segundos: «Ya hay una facturación en curso de este pedido. Espere a que termine.».',
                'Después de facturar, si el programa de impresión está en automático, entra a la sesión con factura y remito (y el pedido solo si corresponde por el coeficiente). Desde el pedido también se reimprime cada comprobante por su código, y el pedido con Listar Pedido o Mi impresora.',
            ],
        ],
        [
            'titulo' => '6. Facturar el reparto desde el listado',
            'parrafos' => [
                'En el subtotal del reparto del listado de pedidos hay un ícono de factura. Factura, uno por uno, los pedidos pesados de ese reparto que entran en los filtros del listado. Hace falta el permiso facturar-reparto-pedidos.',
            ],
            'items' => [
                'Se abre Facturar reparto, con pedido, cliente, cajas, unidades, kilos y kilos pesados.',
                'Elegí tipo de transacción, punto de venta de la factura y el punto de venta del remito (en pantalla figura como punto de venta del pedido). La actividad ARCA se completa sola.',
                'Genera facturas. Cada pedido sigue el mismo circuito del capítulo anterior. Si uno falla, los demás pueden salir igual.',
                'Al terminar, Facturas emitidas permite imprimir las copias del programa de impresión.',
            ],
            'parrafos2' => [
                'Si no hay nada pesado: «No hay pedidos pesados para facturar en este reparto.». Si falta un dato de cabecera: «Debe indicar tipo de transacción, punto de venta de factura y punto de venta del remito.» o «Debe asignar actividad ARCA.». Si ninguno salió: «No se pudo facturar ningún pedido del reparto.».',
            ],
        ],
        [
            'titulo' => '7. Pedido del cliente DESPACHO y stock del depósito',
            'parrafos' => [
                'El cliente DESPACHO es interno. El pedido sirve para reponer el depósito del reparto. No se factura, no se le hace remito y no entra en Facturar reparto. El cumplimiento no es otra pantalla: es el botón Transferir al despacho.',
                'La venta de un cliente normal descuenta el stock del depósito asignado al reparto. Si ese reparto no tiene depósito, descuenta el depósito de ventas. El pedido DESPACHO hace el camino inverso de la reposición: saca la mercadería del depósito de ventas y la entra en el depósito del reparto, para que después las ventas de ese reparto tengan saldo.',
            ],
            'items' => [
                'Cargá el pedido con el cliente DESPACHO, el reparto que se repone y los artículos. Guardá.',
                'Pesá y guardá la pesada. La transferencia usa la pesada de cada ítem. Si un ítem no tiene pesada, usa los kilos del pedido. Un ítem en cero no viaja.',
                'Transferir al despacho. La confirmación dice: «¿Transferir la pesada guardada al depósito del despacho? No se factura este pedido. Guarde la pesada antes si acaba de pesarla.»',
                'Se genera una transferencia de mercadería (tipo TRA) desde el depósito de ventas hacia el depósito del reparto. El pedido queda Transferido. Los ítems que viajaron quedan Entregados.',
                'Si el tipo de transferencia pide aprobación, la TM queda pendiente de aprobación. El pedido igual queda Transferido.',
                'En el pedido aparece el enlace a esa transferencia. Si el pedido existía en Anita, se cierra ahí como entregado: a partir de ese momento el circuito vive solo en el ERP.',
            ],
            'tabla' => [
                'caption' => 'Depósito y cortes',
                'headers' => ['Situación', 'Qué pasa'],
                'rows' => [
                    ['Repartos 1 y 90', 'Tienen asignado el depósito código 2 (DESPACHO).'],
                    ['Otro reparto', 'Se repone igual si en el transporte tiene un depósito asignado.'],
                    ['Depósito de Surmar', 'Si el depósito del reparto es de la otra empresa, se usa el del mismo código en la empresa del pedido.'],
                    ['Reparto sin depósito', '«El reparto no tiene depósito de despacho asignado.»'],
                    ['Sin pesada ni kilos', '«No hay ítems con pesada o kilos para transferir. Guarde la pesada antes de transferir.»'],
                    ['Ya transferido', '«El pedido ya fue transferido al despacho.» No se vuelve a mover el stock.'],
                    ['Cliente que no es DESPACHO', '«Solo el pedido del cliente DESPACHO se transfiere. El resto se factura.»'],
                    ['Importar remito Anita', 'El cliente DESPACHO no se importa. Ese circuito es solo del ERP.'],
                ],
            ],
            'parrafos2' => [
                'El botón está en la edición del pedido, con el permiso transferir-pedido-despacho (administrador, encargado de administración, despacho y facturación). Un segundo clic mientras corre dice «Ya hay una transferencia en curso de este pedido. Espere a que termine.». El mensaje de éxito nombra el código de la transferencia y avisa si Anita se cerró.',
            ],
        ],
        [
            'titulo' => '8. Remito',
            'parrafos' => [
                'Ventas → Remitos. El alta siempre graba tipo REM, letra R. El código queda REM R {punto de venta}-{número}. El número lo pide Anita. El estado inicial es Pendiente. También se puede generar un remito desde el pedido, con el botón Remito, sin facturar: copia los ítems; el remito queda Pendiente y el pedido pasa a Generó remito (en la pantalla del pedido se comporta como Facturado: no se vuelve a pesada/factura/remito; la factura sale después desde el remito).',
                'El PDF del remito muestra columnas PEDIDO (Unid/Kg), Pesada y P.BONIF. La bonificación Anita del mismo SKU que no se fusionó al importar se acumula en PEDIDO; la pesada del regalo va a P.BONIF. Un regalo de otro SKU sigue yendo a Bonificación en su propia línea. La orden de pedido impresa no lleva columna P.BONIF.: los regalos salen como renglón propio a precio 0.',
            ],
            'items' => [
                'Crear remito. Cliente (código, Enter o F1). No lista morosos ni suspendidos.',
                'Vendedor y reparto, los dos obligatorios, por código y lupa.',
                'Lugar de entrega. Si el cliente tiene lugares, hay que elegir uno. Fecha del comprobante: hoy, solo lectura. Fecha de entrega: editable y obligatoria.',
                'Zona de venta y, si hace falta, lote de stock.',
                'Renglones: artículo facturable, unidad, cajas, piezas, kilos, descuento y precio. Máximo 42 ítems. Al elegir un descuento por cantidad, el recálculo de cajas usa cuatro decimales (igual que en el pedido). En renglones ya grabados, la abreviatura de UMD se completa sola para que Enter recalcule bien.',
                'Leyenda. El pie muestra totales y el valor asegurado.',
                'Guardar. El mensaje es «Remito {id} {código} creado con exito» y vuelve al listado.',
            ],
            'tabla' => [
                'caption' => 'Datos que conviene revisar',
                'headers' => ['Dato', 'Regla'],
                'rows' => [
                    ['Valor asegurado', 'Neto de los renglones no anulados menos 15 %. Es solo lectura. Anita lo usa como seguro.'],
                    ['Precio', 'Solo lectura, salvo el caso del capítulo 10.'],
                    ['Bonificación (PDF)', 'Kilos sin cargo: mismo SKU se suma a la línea paga; otro SKU se imprime con Pesada 0 y kilos en Bonificación.'],
                    ['Listado', 'Código, fechas, cliente, cajas, piezas, kilos, reparto y estado. Si no tiene factura, badge Sin factura. Los remitos Z no entran en la vista de huérfanos del COT ni en la asignación como si fueran remitos normales de traslado (capítulo 9).'],
                    ['Borrar', 'Solo si está Pendiente. Pregunta «Desea eliminar el remito?».'],
                    ['Traer remito', 'Busca por número, sin el resto de filtros. Si no está: «No se encontró ningún remito con ese número.».'],
                ],
            ],
        ],
        [
            'titulo' => '9. Remito Z (asignar kilos con F5)',
            'parrafos' => [
                'En planta, el remito Z es el alta de remito que se arma con Asignar kilos (F5). No es otro tipo de comprobante: lo que se guarda sigue siendo un REM letra R. En Anita queda marcado penm_ref_tipo Z (origen asignakilos). F5 está en el alta del remito. También se abre con la tecla F5 (Ctrl+F5 sigue siendo recargar el navegador). Hace falta el permiso de crear remitos.',
                'El cuadro toma los kilos facturados hoy de ese reparto en el ERP (comprobantes Villafranca). Suman facturas y notas de débito. Restan las notas de crédito. Remitos y cobranzas no entran. El porcentaje, de 0 a 100, es la parte que se deja afuera: 0 deja el total de esos kilos y 100 no deja kilos.',
                'Un remito Z no se presenta en el COT electrónico ni se importa como remito Anita «normal», ni aparece como huérfano a asignar a una factura del mismo modo que un remito de traslado. Sirve para documentar kilos de planta; la factura Villafranca (si corresponde) ya está del otro lado.',
            ],
            'items' => [
                'En el alta, pulsá Asignar kilos (F5).',
                'Confirmá el reparto (código, Enter o F1). Si el formulario ya tiene reparto, lo usa.',
                'Cargá el porcentaje y Acepta.',
                'La grilla se reemplaza con los renglones (kilos, piezas y precio). La fecha del remito pasa a ser hoy.',
                'Revisá y Guardar. F5 no graba solo.',
            ],
            'parrafos2' => [
                'El aviso de éxito nombra la cantidad de ítems y de comprobantes leídos, y pide revisar antes de guardar. Si un código no existe en el ERP, lo lista como «Sin artículo ERP». Errores habituales: «Reparto inválido», «Porcentaje inválido», «Reparto sin código», «No hay comprobantes del día en Villafranca para ese reparto», «Ningún SKU existe en el ERP» y «Sin kilos resultantes tras aplicar el porcentaje».',
            ],
        ],
        [
            'titulo' => '10. Precio del remito e importar desde Anita',
            'parrafos' => [
                'El precio del renglón es solo lectura. Se puede tipear solo si se cumplen las tres condiciones: el usuario tiene el permiso modificar-precio-remito, el punto de venta del remito es el 00006 y ese punto es de Surmar. Si no, al guardar se conserva el precio de la lista o el que vino importado.',
                'En el listado, Importar Anita trae remitos que ya están en Anita y todavía no están en el ERP. El modo operativo es solo-nuevos: no pisa remitos ya facturados ni reescribe los nacidos en el ERP. Hace falta el permiso ejecutar-importar-remito-anita. Los remitos Z de Anita no se importan por este circuito.',
            ],
            'tabla' => [
                'caption' => 'Importar Anita',
                'headers' => ['Dato', 'Cómo se carga'],
                'rows' => [
                    ['Origen', 'Bierzo (REM R 1) o Surmar (REM R 6). En Surmar el cliente se busca por CUIT.'],
                    ['Fecha', 'Obligatoria. No trae remitos anteriores a 2023.'],
                    ['Repartos', 'Lista (por ejemplo 95,12), rango (10/20) o vacío para todos.'],
                    ['Ya facturado en el ERP', 'No se pisa. El mensaje lo dice.'],
                    ['Cliente DESPACHO', 'No se importa. Ese circuito es solo del ERP.'],
                    ['Remito Z (penm_ref_tipo Z)', 'No se importa.'],
                ],
            ],
            'parrafos2' => [
                'El PDF del remito sale por la sesión de impresión, formulario REMITO, desde el listado o con Listar Remito en la edición. Al facturar desde el pedido o desde el remito, el número se reserva en Anita en ese momento (último REM R del punto de venta más uno) y queda grabado en el remito del ERP; la cola que replica la factura a Anita no vuelve a pedir otro número. Si Anita no responde o la grabación está apagada: el mensaje de numerador del capítulo 4.',
            ],
        ],
        [
            'titulo' => '11. Facturar un remito ya emitido',
            'parrafos' => [
                'Esto es distinto de asignar un remito a una factura que ya existe (capítulo 12). Acá se emite la factura fiscal del remito que todavía no tiene factura.',
                'Abrí el remito. El botón Factura aparece si no tiene factura asociada y el estado no es Facturado, Suspendido ni Anulado. Pendiente y Entregado sí se pueden facturar. La fuente de verdad es si tiene factura vinculada. El botón no sale si el cliente es el de despacho interno.',
            ],
            'items' => [
                'Pulsá Factura. Se abre Facturación de Remito, con la misma cabecera que el pedido: fecha del día solo lectura, tipo, punto de venta, cliente, punto de venta del remito y actividad. Los descuentos de pie están ocultos.',
                'La columna se llama Pesada, pero el número que se factura es el kilo del remito.',
                'Genera Factura.',
            ],
            'tabla' => [
                'caption' => 'Qué queda vinculado',
                'headers' => ['Dato', 'Resultado'],
                'rows' => [
                    ['Número de remito', 'Se conserva. No pide otro número.'],
                    ['Estado del remito', 'Facturado, y queda ligado a la factura en los dos sentidos.'],
                    ['Renglones', 'Cajas y piezas se copian. Precio y descuento, los del remito. Kilos en cero: «Artículo {sku} sin kilos».'],
                    ['Pedido de origen', 'Si el remito nació de un pedido, ese pedido también queda Facturado.'],
                    ['ARCA y Anita', 'CAE o CAEA antes de volver. Anita, después. Impresión por la sesión, igual que desde el pedido.'],
                ],
            ],
            'parrafos2' => [
                'Otros cortes: «Remito ya tiene factura asociada», «Remito ya facturado», «Remito suspendido: no se puede facturar», «Remito anulado: no se puede facturar», «No hay ítems pendientes para facturar del remito.», «El total del comprobante es 0. Revise precios del remito.» y «No se puede generar una nota de crédito desde un remito. Use un tipo de factura.». La política del cliente (moroso, proforma, suspendido) se aplica igual que en la factura a mano.',
            ],
        ],
        [
            'titulo' => '12. Asignar un remito a una factura ya emitida',
            'parrafos' => [
                'Asignar remitos a facturas no emite una factura nueva. Une un remito que quedó sin factura con una factura que quedó sin remito. El remito conserva su número y pasa a ser el remito de esa factura: toma cliente, fecha y artículos de la factura. También se entra desde el botón Asignar a facturas del listado de remitos. Los remitos Z no se ofrecen como candidatos normales de esta pantalla.',
            ],
            'items' => [
                'Elegí la empresa. Es obligatoria. Cada consulta es de una sola empresa, para no mezclar comprobantes de empresas distintas.',
                'Desde es obligatorio (por defecto, hoy). Hasta es opcional. El reparto se puede filtrar por código.',
                'Vista Huérfanos (remitos sin factura y facturas sin remito) o Todos. Consultar.',
                'Marcá un par. La vista previa dice el nivel de coincidencia.',
                'Confirmá.',
            ],
            'tabla' => [
                'caption' => 'Cómo sugiere el par',
                'headers' => ['Nivel', 'Criterio'],
                'rows' => [
                    ['Excelente', 'Mismo cliente y fecha, o mismo cliente y kilos parecidos (diferencia hasta 15 %).'],
                    ['Bueno', 'Mismo cliente.'],
                    ['Regular', 'Misma fecha y distinto cliente. El remito toma los datos de la factura.'],
                    ['Distinto', 'Sin coincidencia de cliente ni de fecha. Igual se puede confirmar: el remito toma los datos de la factura.'],
                ],
            ],
            'parrafos2' => [
                'La sugerencia automática solo arma pares del mismo cliente. No se asignan remitos a facturas de gastronomía ni de estacionamiento, ni a comprobantes que no sean FAC o FCE. Si la factura ya tiene remito, o el remito ya tiene factura, el par se rechaza. Mensaje de éxito: «Se asignó 1 remito a la factura» o «Se asignaron N remitos a facturas».',
            ],
        ],
        [
            'titulo' => '13. COT electrónico (ARBA)',
            'parrafos' => [
                'El COT es el código de ARBA que acompaña el traslado. La pantalla Generación COT electrónico presenta los remitos del día y obtiene un COT por remito. El archivo que viaja se llama TB_{CUIT}_{planta}{puerta}_{fecha}_{secuencia}.txt. ARBA devuelve número de comprobante, número único y COT. El ERP guarda la sesión y permite imprimir la constancia.',
                'En El Bierzo el modo es por reparto: una fecha y uno o más repartos. El modo por guía (grilla de facturas y Excel de otro expreso) es de otra instalación. Si en configuración alguien lo cambia, esta pantalla deja de ser la de reparto. La configuración está en Configuración → Configuración por módulo → Ventas → Configuración COT ARBA. Ahí solo se elige el modo. Usuario, clave y domicilio de origen están en el entorno del servidor (ARBA_COT_*). El aviso de la pantalla lo dice, y también cómo probar la conexión.',
                'Los remitos Z (penm_ref_tipo Z / origen asignakilos) se excluyen: no aparecen para enviar ni se presentan con valor de relleno.',
            ],
            'items' => [
                'Entrá a COT electrónico ARBA. Mirá el badge de ambiente (TEST o PROD) y que diga Modo reparto.',
                'Fecha facturas, obligatoria. Es la fecha de los remitos y facturas.',
                'En Repartos incluidos cargá código (lupa), dominio del camión y CUIT del chofer. El titular del CUIT se completa contra el padrón. Agregar reparto las veces que haga falta.',
                'Consultar remitos. Los pendientes listos salen tildados. Los ya emitidos y los sin importe no se pueden enviar.',
                'Revisá Control COT a enviar y el parcial de cada reparto: cantidad, kilos e importe sin IVA.',
                'Opcional: Imprimir COT al procesar, con la impresora de Mi impresora para el formulario COT.',
                'Procesar envío ARBA y confirmá. La confirmación muestra remitos, kilos e importe sin IVA.',
            ],
            'tabla' => [
                'caption' => 'De dónde salen los remitos',
                'headers' => ['Orden', 'Origen'],
                'rows' => [
                    ['1', 'Remito del día en Anita, del código de reparto elegido (sin remito Z).'],
                    ['2', 'Remito del ERP del mismo día y transporte, si todavía no está en Anita (sin origen asignakilos).'],
                    ['3', 'Factura de Anita que tiene número de remito, solo si no hay remito físico con ese número y ese número no es Z.'],
                ],
            ],
            'parrafos2' => [
                'El COT declara el valor de la mercadería sin IVA. No se presenta un peso de relleno: si la factura o el remito no tienen un importe real, el renglón queda «Sin importe» y no viaja. El aviso lo dice: «No se presenta el COT con $1.». Un remito ya enviado aparece en gris, con badge Ya emitido, el COT y la sesión anterior.',
                'La identidad fiscal que se declara es la de la factura (tipo, letra, punto de venta y número), no la del remito. El CUIT del chofer, si se carga, tiene que cerrar el dígito verificador: «CUIT chofer inválida en reparto {código}». Vacío se acepta. Provincia Buenos Aires se manda como B y CABA como C.',
                'Si el artículo no tiene nomenclador, el archivo usa 160100 (fiambres) y unidad 3. El maestro de transporte conviene tener CUIT del chofer y patente; en la pantalla se pueden corregir para ese envío.',
                'Éxito: «Envío procesado. Comprobante ARBA {número}» y el detalle de la sesión. La constancia es una hoja por remito con COT y tiene que acompañar el traslado. Si la impresión falla después de un envío correcto, el COT ya está: «El envío se procesó, pero no se pudo imprimir el COT».',
                'Abajo, Sesiones de envío COT guarda los últimos 30 días, con filtros de fechas, ambiente y estado (OK o con errores). Una sesión con error también se guarda, para ver qué remito falló. Desde ahí se reimprime, se baja el PDF y se exporta el histórico.',
                'Probar conexión no envía remitos. Textos útiles: «Conexión OK», «Usuario o clave inválidos», «Usuario no habilitado», «Usuario bloqueado» y «No se pudo conectar con ARBA».',
            ],
        ],
        [
            'titulo' => '14. Certificado sanitario SENASA',
            'parrafos' => [
                'Ventas → Certificados sanitarios → Certificado sanitario SENASA. Arma la solicitud WEB de SENASA a partir de los pedidos cuya fecha de entrega es la del filtro, y solo con artículos que tienen código SENASA. Genera el XML (con frío y sin frío) y el PDF para presentar. El ERP no carga el trámite en el sitio de SENASA: se descarga el ZIP y se presenta aparte.',
                'El establecimiento de fábrica es 1154. En el PDF la razón social es Frig. El Bierzo S.A. El maestro Destinos SENASA (Ventas → Certificados sanitarios → Destinos SENASA) es la localidad y la provincia de cada zona de venta. El lugar del XML sale de ese maestro, no del domicilio libre tipeado en el cliente.',
            ],
            'items' => [
                'Generar certificado WEB.',
                'Fecha de entrega, obligatoria. Es la fecha de entrega del pedido, no la fecha de carga.',
                'Reparto, zona y cliente son opcionales. Vacío significa todos. El reparto se carga por código, Enter o F1.',
                'Dejá tildado «Si el pedido aún no está en el ERP, leerlo de Anita» si hace falta. Ese fallback no cambia el reparto de un pedido que ya está en el ERP: el reparto se cambia en Ventas → Pedido.',
                'Consultar pedidos.',
            ],
            'tabla' => [
                'caption' => 'Avisos antes de generar',
                'headers' => ['Aviso', 'Qué hacer'],
                'rows' => [
                    ['Artículos sin código SENASA (card roja)', 'Bloquea el botón. Abrí el ABM del artículo, cargá el SENASA y volvé a consultar. Si el artículo no está en el ERP, primero dalo de alta.'],
                    ['Desfasaje de reparto (card amarilla)', 'No bloquea. El pedido ya está en el ERP y Anita tiene otro expreso. Cambiá el transporte en el pedido del ERP y volvé a consultar.'],
                    ['Sin líneas SENASA', '«No hay pedidos con artículos SENASA para la fecha/filtros indicados.»'],
                    ['Producto de otro establecimiento sin amparo', 'Hay que cargar el certificado de origen. El jamón crudo de prefijo 9066 no exige ese amparo.'],
                ],
            ],
            'parrafos2' => [
                'El preview lista origen (ERP o Anita), pedido, cliente, transporte, SKU, kilos, cajas, piezas, frío y registro SENASA, con subtotal por pedido. Esas cantidades son las que van al certificado: revisalas antes de generar.',
                'Un cliente marcado para no emitir certificado no entra. Los pedidos suspendidos o anulados tampoco. Los ítems anulados y los SKU que empiezan con «texto» se saltean.',
            ],
        ],
        [
            'titulo' => '15. Datos del certificado, PDF y borrado',
            'parrafos' => [
                'Los datos del certificado aparecen cuando hay líneas y no quedan artículos sin SENASA.',
            ],
            'tabla' => [
                'caption' => 'Cabecera al generar',
                'headers' => ['Campo', 'Regla'],
                'rows' => [
                    ['Camión', 'Obligatorio. Código y lupa. Dominio y habilitación van al XML.'],
                    ['Temperatura', 'Por defecto 7.'],
                    ['Nro. remito', 'Opcional. Si es mayor a cero, entra al XML.'],
                    ['Precintos', 'Cantidad de 0 a 99, tomada del camión, y texto de hasta 15 caracteres.'],
                    ['Establ. destino', 'De 0 a 9999. En cero, el XML lleva las localidades SENASA. Si es mayor a cero, lleva el establecimiento destino y no las localidades.'],
                    ['Abrir por localidad', 'Un certificado por reparto y zona. Sin tilde: un certificado por reparto, aunque mezcle zonas.'],
                    ['Generar archivo WEB', 'Tildado, graba el XML. Destildado, graba el certificado sin archivo.'],
                ],
            ],
            'items' => [
                'Confirmá «¿Generar certificado(s) WEB?».',
                'Al volver al listado: «Certificado A-000123 generado.» o «N certificados sanitarios generados.».',
                'El listado muestra número, serie, fecha, camión, reparto, precinto, establecimiento destino, kilos y cajas. El pie suma el filtro completo, no solo la página.',
                'ZIP frío y ZIP sin frío son dos archivos del mismo certificado. SENASA no acepta el XML suelto: la descarga es el ZIP. El PDF es la solicitud para emitir y abre en otra pestaña.',
                'El ojo abre la ficha. Si faltaba el XML, el amparo o el destino, al abrir la ficha el sistema regenera los archivos.',
            ],
            'parrafos2' => [
                'La numeración la reserva Anita: serie A, B, C y siguientes, número de solicitud, y número interno o patagónico. Patagonia sale del destino o de las provincias del sur. En el PDF, tránsito o tránsito restringido depende de esa marca. Borrar un certificado no hace retroceder el numerador: el próximo sigue.',
                'No hay anulación ni edición. Se borra el registro, las líneas y los XML. El ícono rojo borra uno. Borrar historial pide un rango de fechas inclusive, muestra un preview y pide confirmación. «Se borraron N certificados sanitarios.» La acción queda en auditoría y no se deshace.',
                'Peso neto del XML = kilos. La cantidad del XML = piezas. Peso bruto = kilos más cajas (si las cajas redondean a cero, usa 1). Elaborado = fecha del certificado menos dos días. Vencimiento = elaborado más los días del artículo, o 45 si el artículo no los tiene.',
            ],
        ],
        [
            'titulo' => '16. Emite NC y nota de crédito de mostrador',
            'parrafos' => [
                'La ficha del cliente tiene la marca «Emite NC». Si está apagada, el sistema avisa al cargar el cliente o al intentar emitir una nota de crédito / ajuste de percepción, y abre la ficha para habilitarla. En El Bierzo, después de emitir una NC de mostrador o de cobranza, la marca se apaga sola en ERP y en Anita: hay que volver a tildarla si el cliente necesita otra NC.',
                'En facturación mostrador (Ventas → Facturas), la NC de mercadería no recalcula percepciones IIBB como una venta nueva. Hereda las de la factura origen y las prorratea por neto gravado. Vale en todas las instalaciones del ERP (no solo El Bierzo). El precio del renglón viene de la factura origen y es solo lectura, salvo el permiso modificar-precio-nota-credito (Enc-admin y administrador en El Bierzo).',
            ],
            'tabla' => [
                'caption' => 'Qué percepción lleva la NC de mostrador',
                'headers' => ['Caso', 'Percepción'],
                'rows' => [
                    ['Anulación completa (fce_anulacion=S o casi todo el neto)', 'Hereda IIBB del origen, incluida Buenos Aires (902) y SIRCIP. CABA (901) solo si la NC cae en el período de la factura o en los dos períodos mensuales siguientes.'],
                    ['Parcial / ajuste', 'Sin Buenos Aires, sin CABA y sin SIRCIP. El resto de provincias se prorratea.'],
                    ['NCP (descuento de cobranza)', 'Sin CABA y sin SIRCIP, aunque cubra el neto.'],
                    ['Fuera de plazo CABA', 'Anulación total: sin CABA; Buenos Aires sigue si es anulación completa.'],
                    ['Factura sin percepción', 'La NC no inventa percepción.'],
                ],
            ],
            'parrafos2' => [
                'Para devolver solo mercadería: desde el listado o la edición, generar nota de crédito sobre la factura (panel de artículo / buscar facturas). Para devolver o cobrar solo percepción, sin tocar mercadería: capítulo 17. Una ND que revierte una NC de mostrador copia las percepciones que tenía esa NC.',
            ],
        ],
        [
            'titulo' => '17. Ajuste fiscal de percepción (NC / ND)',
            'parrafos' => [
                'Pantalla dedicada para emitir una nota de crédito (devolver) o una nota de débito (cobrar) vinculada a una factura, solo por percepción de IVA y/o IIBB (y SIRCIP si la fila lo trae). No modifica los ítems de mercadería. Vale en todas las instalaciones; en El Bierzo se usa desde el workbench de facturas.',
                'Menú operativo: Ventas → Facturas → en la fila de una factura ajustable, acción Ajuste de percepción (ruta ventas/factura/ajuste-percepcion/{id}).',
                'Casos típicos: ARCA o AGIP reclama percepción de más → Cobrar (ND). Se cobró de más o hay que devolver al cliente → Devolver (NC). Después de una NC de percepción, si hay que rearmar el cobro → Cobrar otra vez (ND) sobre la misma factura origen.',
            ],
            'items' => [
                'Abrí el ajuste desde la factura origen (no desde una NC/ND, ni desde gastronomía/estacionamiento).',
                'Elegí la acción: Devolver (NC) o Cobrar (ND).',
                'La grilla muestra cada percepción: importe original, ya ajustado y disponible. Las filas en disponible 0 siguen listadas: sirven para Cobrar (revertir una devolución previa).',
                'Marcá las filas e importes. Al Devolver no se supera el disponible. Al Cobrar el sistema propone lo ya devuelto.',
                'Confirmá tipo de comprobante compatible con la letra/código AFIP de la factura.',
                'Si Devolver y el cliente no tiene Emite NC, habilitalo en la ficha, guardá y volvé.',
                'Emitir. Pide CAE. La leyenda queda «Devolución de percepción — {factura}» o «Cobro de percepción — {factura}».',
            ],
            'tabla' => [
                'caption' => 'Reglas del ajuste',
                'headers' => ['Dato', 'Regla'],
                'rows' => [
                    ['Alcance', 'Solo percepciones (PIVA / IIBB / SIRCIP según filas). Ítem técnico a tasa 0.'],
                    ['fce_anulacion', 'Siempre N (ajuste, no anulación total de la factura).'],
                    ['Tipos preferidos NC', 'NCB, NCA, NCC, NCE, NCL (el primero compatible).'],
                    ['Tipos preferidos ND', 'NDB, NDA, NDC, NER, NDE.'],
                    ['Emite NC', 'Obligatorio al devolver.'],
                    ['Tope al devolver', 'No superar la percepción de la factura menos NC de ajuste previas.'],
                    ['Cobrar (ND)', 'Puede usar filas ya agotadas para revertir una NC de percepción; no inventa percepción que la factura nunca tuvo.'],
                ],
            ],
            'parrafos2' => [
                'No confundir con la NC de mercadería del capítulo 16: aquella prorratea percepciones junto con los kilos/artículos; esta emite un comprobante fiscal solo de percepción.',
            ],
        ],
        [
            'titulo' => '18. Facturación mostrador y cobranza al contado',
            'parrafos' => [
                'En Ventas → Facturas (mostrador), si la condición de venta del cliente tiene el tilde abre_cobranza y la empresa tiene cobranza al contado habilitada en Configuración → Ventas → Facturación mostrador, al generar la factura se abre el modal de cobranza antes de cerrar.',
                'En El Bierzo el uso de cuentas «Mostrador» deja solo efectivo de despacho (códigos 101 / 102) y cheques (341). No aparecen otros efectivos del seed viejo. La configuración elige el uso de cuenta de caja y el tipo de transacción de caja del ingreso.',
            ],
            'items' => [
                'Configurá por empresa: cobranza contado habilitada, si genera CC climov, uso de cuenta y tipo de caja.',
                'En Condiciones de venta, tildá abre_cobranza en las que deben abrir el modal (ej. Contado).',
                'Al facturar con esa condición, cargá el medio (efectivo / cheque) y confirmá. La factura queda emitida y la cobranza registrada.',
            ],
            'parrafos2' => [
                'Si la cobranza contado está apagada o la condición no abre cobranza, el circuito de factura a mano sigue igual que el capítulo 3 (sin modal).',
            ],
        ],
        [
            'titulo' => '19. Facturación y cobranzas',
            'parrafos' => [
                'Ventas → Facturación y cobranzas. Informe operativo (equivalente Anita l-factycobr): une comprobantes del ERP y del bridge Anita por clave tipo|letra|sucursal|número, priorizando el ERP para no duplicar. Los depósitos bancarios se agrupan en Valores.',
            ],
            'items' => [
                'Elegí empresa, fechas, orden, fuente (ERP / Anita / ambas) e incluye.',
                'Filtrá por reparto (todos, lista o rango) como en los reportes de kilos.',
                'Consultar. La grilla es ancha (doble scroll). Exportá Pdf / Excel / Csv con los mismos filtros.',
            ],
            'parrafos2' => [
                'Sirve para cruzar lo facturado con lo cobrado del período y detectar diferencias de medios o repartos. No reemplaza el libro de IVA ni el mayor.',
            ],
        ],
        [
            'titulo' => '20. SIRCIP (percepción IIBB COMARB)',
            'parrafos' => [
                'SIRCIP es la percepción unificada de ingresos brutos con padrón mensual COMARB. En El Bierzo arranca con jurisdicción La Pampa (911) desde la fecha cargada en provincia.sircip_desde (1/12/2026) y el tilde SIRCIP en la matriz IIBB de la empresa. Se evalúa en mostrador, facturación de pedidos y facturación de remitos.',
            ],
            'tabla' => [
                'caption' => 'Cuándo percibe',
                'headers' => ['Caso', 'Efecto'],
                'rows' => [
                    ['CUIT en padrón, letra ≠ A', 'Percepción con alícuota de la letra.'],
                    ['CUIT en padrón, letra A', 'Informativo, importe 0.'],
                    ['Adherida sin alta (campo7 estado 2)', 'Sobretasa configurada (parámetro).'],
                    ['CUIT fuera de padrón en jurisdicción adherida', 'Alícuota de no inscripto (parámetro).'],
                    ['Jurisdicción no habilitada / DNI', 'Régimen IIBB anterior.'],
                ],
            ],
            'parrafos2' => [
                'La DDJJ mensual se arma en Contable → SIRCIP DDJJ (listar / exportar TXT). Los renglones se reconocen por el texto «SIRCIP» en el concepto: no cambiar esa palabra en las leyendas. En NC parcial o NCP no se devuelve SIRCIP; sí en anulación completa (capítulo 16). Artículos con tilde sin_percepcion_sircip no entran a la base.',
            ],
        ],
        [
            'titulo' => '21. Compensación cliente–proveedor',
            'parrafos' => [
                'Pantalla Caja / Cuentas a pagar → Compensación (caja/compensacion). Cruza deuda de un cliente con deuda a un proveedor (mismo CUIT o vínculo cargado) y genera los comprobantes de compensación con posteo contable y réplica Anita cuando corresponde.',
            ],
            'items' => [
                'Listado workbench: filtros, QBE, vistas y export.',
                'Nueva compensación: elegí empresa, cliente, proveedor, comprobantes a compensar y preview.',
                'Guardar borrador o postear (según permiso). Puede exigir aprobación.',
                'Consultar: postear, aprobar, anular / revertir, residual, reintentar Anita, PDF del comprobante.',
                'Configuración propia (permiso configurar-compensacion-cliente-proveedor) y cuenta puente automática si está cargada.',
            ],
            'parrafos2' => [
                'No es Multicheque ni un I/E genérico. Multicheque (cheques que pagan varios clientes) está en el manual de Ingresos y egresos.',
            ],
        ],
        [
            'titulo' => '22. Errores frecuentes de facturación',
            'tabla' => [
                'caption' => 'Mensajes y qué revisar',
                'headers' => ['Mensaje', 'Qué revisar'],
                'rows' => [
                    ['Cliente inexistente / No tiene Documento / No tiene CUIT', 'Código de cliente y documento en la ficha.'],
                    ['No se puede facturar: el pedido no tiene ítems pesados', 'Cargá la pesada de al menos un ítem.'],
                    ['El total del comprobante es 0 / Factura en 0', 'Precio de lista del artículo o precio del remito.'],
                    ['El artículo no tiene lista de precios asignada', 'Lista del cliente o del artículo, renglón indicado.'],
                    ['Debe elegir un punto de venta válido', 'Punto de venta de la factura y, si corresponde, el del remito.'],
                    ['No se pudo numerar el comprobante / Error numerador', 'Numerador del punto de venta. Reintentá. Si se repite, avisá a sistemas.'],
                    ['Ya existe un comprobante con ese punto de venta, tipo y número', 'El sistema reintenta. Si vuelve, no fuerces otro alta: avisá a sistemas.'],
                    ['La NCE/NDE requiere un comprobante FCE asociado', 'Referencia con formato FCE A-00008-00001234 y anulación S/N si la pide.'],
                    ['Debe seleccionar un lugar de entrega del cliente', 'El cliente tiene lugares y falta elegir uno.'],
                    ['No puede facturar cliente STOCK', 'Ese cliente no se factura por este circuito.'],
                    ['El envío no aparece en la sesión de impresión', 'Ningún programa de esa empresa tiene el comprobante Envío en la ruta. En la sesión se destilda con Incluir, igual que las otras copias.'],
                    ['No se puede numerar el remito: la grabación Anita está apagada…', 'BIERZO_FACTURACION_GRABA_ANITA=false. Sistemas debe reencenderla, config:clear y queue:restart antes de facturar.'],
                    ['El punto de venta de remito no tiene numerador… / bridge no respondió', 'Anita o el bridge. Revisá numerador REM del PV y conectividad.'],
                    ['El Pedido no sale en la sesión al facturar', 'El programa tiene «Solo imprimir el pedido con cliente con coeficiente» y ese cliente no tiene coeficiente. Factura y remito sí. Para forzar el pedido: Listar Pedido / Mi impresora (formulario solo PEDIDO).'],
                    ['No se encontraron remitos para la fecha y repartos indicados', 'Fecha, código de reparto y que el remito exista ese día (sin remito Z).'],
                    ['Se agotaron las series de certificado SENASA (A-Z)', 'Avisá a sistemas: el numerador de series de Anita llegó al final.'],
                    ['Este cliente no está autorizado a nota de crédito / Emite NC', 'Habilitá Emite NC en la ficha, guardá y reintentá.'],
                    ['La factura no admite ajuste de percepción', 'No es FAC/FCE de mostrador ajustable, o ya es NC/ND / POS.'],
                    ['No hay un tipo de nota de crédito/débito compatible', 'Falta tipo activo alineado al código AFIP de la factura.'],
                    ['Importe de percepción a devolver supera lo disponible', 'Baje el importe; el tope es la percepción de la FAC menos NC de ajuste previas. Para rearmar un cobro use Cobrar (ND).'],
                    ['Pedido del sistema viejo (Anita): no se puede eliminar / editar renglones', 'Correcto. Solo reparto, fecha de entrega y cajas reales en el ERP. Líneas y pesada: Anita + Traer pedidos.'],
                    ['No se pudo recalcular el renglón / unidad vacía', 'Revise la UMD del desplegable y Enter de nuevo; el descuento por cantidad recalcula cajas con 4 decimales.'],
                    ['La copia Mail cliente no imprime / no llega mail', 'Revise salida Mail cliente en el programa, mail del cliente y permiso/cola de envío. Distinto del botón enviar-factura-mail del listado.'],
                ],
            ],
        ],
        [
            'titulo' => '23. Permisos',
            'tabla' => [
                'caption' => 'Permiso y pantalla',
                'headers' => ['Permiso', 'Para qué'],
                'rows' => [
                    ['listar-factura / crear-factura / editar-factura', 'Listado e impresión, alta, y abrir un comprobante emitido.'],
                    ['generar-nota-de-credito', 'Nota de crédito o de débito de reversión / ajuste de percepción.'],
                    ['modificar-precio-nota-credito', 'Precio editable al emitir una nota de crédito de mostrador. Sin el permiso se conserva el de la factura origen.'],
                    ['enviar-factura-mail', 'Enviar la factura por mail desde listado/edición (aparte de la salida Mail cliente del programa).'],
                    ['crear-factura o editar-pedidos', 'Botón Factura del pedido y facturar desde el listado.'],
                    ['facturar-reparto-pedidos', 'Facturar todos los pedidos pesados de un reparto. El pedido DESPACHO no entra.'],
                    ['transferir-pedido-despacho', 'Transferir al despacho: mueve el stock del pedido DESPACHO al depósito del reparto.'],
                    ['listar-remitos / crear-remitos / editar-remitos / actualizar-remitos / borrar-remitos', 'Listado, alta, abrir, guardar y borrar un remito pendiente. Crear remitos también habilita F5.'],
                    ['modificar-precio-remito', 'Precio editable, y solo en el punto de venta 00006 de Surmar.'],
                    ['ejecutar-importar-remito-anita', 'Importar Anita en el listado de remitos.'],
                    ['listar-asignacion-remito-factura / ejecutar-asignacion-remito-factura', 'Consultar la asignación y confirmar el vínculo.'],
                    ['listar-facturacion-cobranzas', 'Reporte Facturación y cobranzas.'],
                    ['procesar-cot-electronico', 'Pantalla COT, envío, constancia y export del histórico.'],
                    ['editar-cot-configuracion / actualizar-cot-configuracion', 'Ver y guardar el modo del COT.'],
                    ['listar-certificado-sanitario / crear-certificado-sanitario / borrar-certificado-sanitario', 'Listado y PDF, generar, y borrar uno o el historial.'],
                    ['listar-programas-de-impresion / crear- / editar- / actualizar-', 'ABM del programa de impresión (coeficiente, salidas sin impresión / mail).'],
                    ['entregar-articulo-sin-cargo-pedido-venta', 'Ítems regalo / sin cargo (precio 0) en el pedido.'],
                    ['listar-sircip-ddjj / exportar-sircip-ddjj', 'DDJJ SIRCIP.'],
                    ['listar / crear / postear / anular / aprobar-compensacion-cliente-proveedor', 'Compensación cliente–proveedor.'],
                    ['configurar-compensacion-cliente-proveedor', 'Configuración de compensación.'],
                ],
            ],
            'parrafos' => [
                'El COT operativo está para administrador, encargado de contaduría y encargado de impuestos. La configuración del modo, para administrador, encargado de sistemas, encargado de contaduría y encargado de administración. El certificado está para administrador, encargado de administración, despacho, facturación y encargado de contaduría. Si un botón no aparece, el permiso de la fila es el que falta.',
            ],
        ],
        [
            'titulo' => '24. Programa de impresión: coeficiente, mail y sin cola',
            'parrafos' => [
                'Ventas → Programas de impresión. En El Bierzo cada programa tiene el tilde «Solo imprimir el pedido con cliente con coeficiente». Por defecto está marcado.',
                'Cuando el tilde está activo y la sesión de impresión sale al facturar (factura + remito + pedido juntos), el formulario Pedido se incluye solo si el cliente tiene coeficiente de división de factura. Sin coeficiente, factura y remito sí salen; el pedido no. Una impresión pedida solo del Pedido (Listar Pedido / Mi impresora con formulario PEDIDO) no se filtra: siempre imprime.',
                'También existen reglas de programa por cliente, por vendedor/reparto y control horario de impresión de altas: si un alta no imprime, revisá el programa asignado y la franja horaria. Ejemplos cargados: Reparto 90 (factura original + dup NAS; remito solo dup NAS; 2 pedidos) y vendedor 38 con copia Mail.',
            ],
            'tabla' => [
                'caption' => 'Qué imprime la sesión al facturar',
                'headers' => ['Situación', 'Pedido', 'Factura / Remito'],
                'rows' => [
                    ['Tilde activo + cliente con coeficiente', 'Sí', 'Sí'],
                    ['Tilde activo + cliente sin coeficiente', 'No', 'Sí'],
                    ['Tilde apagado', 'Sí', 'Sí'],
                    ['Impresión explícita solo Pedido', 'Sí (no filtra)', 'No aplica'],
                ],
            ],
            'tabla2' => [
                'caption' => 'Salidas especiales (Configura salida)',
                'headers' => ['Salida', 'Efecto'],
                'rows' => [
                    ['Sin impresión', 'La copia no va a cola ni a impresora/NAS. Se asigna en Configura salida o en la fila del programa; el código no hardcodea vendedores.'],
                    ['Mail cliente', 'Envía el PDF por mail al cliente (sin cola ni NAS). Requiere mail en la ficha. Se usa como salida de una copia del programa (ej. vendedor 38).'],
                    ['Impresora / NAS / JetDirect', 'Cola normal. Las salidas mail y sin impresión no se ofrecen como fallback de impresora física.'],
                ],
            ],
            'parrafos2' => [
                'El coeficiente es el de la ficha del cliente que habilita la división de factura entre unidades de negocio. No confundir con el descuento de línea ni con la bonificación de kilos del remito. El envío por mail desde el listado/edición de factura (permiso enviar-factura-mail) es independiente de la salida «Mail cliente» del programa.',
            ],
        ],
        [
            'titulo' => '25. Pedido Anita: origen, bonificación y edición acotada',
            'parrafos' => [
                'Cada pedido El Bierzo queda con origen ERP (alta en Anita ERP) o Anita (import del sistema viejo / Traer pedidos). La columna se graba al crear o importar.',
                'Cuando un pedido llega desde Anita con renglones de bonificación (flag de bonificación o precio 0 con piezas), el ERP los trata así:',
            ],
            'tabla' => [
                'caption' => 'Bonificación Anita → ERP',
                'headers' => ['Caso', 'Qué hace el ERP'],
                'rows' => [
                    ['Mismo artículo + ratio del catálogo (10×1, 15×2, etc.)', 'Fusiona en la línea paga: asigna el descuento por cantidad vendida. No deja un segundo renglón de regalo.'],
                    ['Otro artículo, o mismo artículo sin ratio del catálogo', 'Queda como regalo / sin cargo: precio 0, permiso de artículo sin cargo.'],
                    ['PDF remito / listado pedido', 'Kilos del regalo en columna Bonificación. Mismo SKU: se suman a la línea paga. Otro SKU: línea con Pesada 0 y kilos en Bonificación.'],
                ],
            ],
            'tabla2' => [
                'caption' => 'Editar un pedido de origen Anita',
                'headers' => ['Acción', 'Dónde'],
                'rows' => [
                    ['Reparto, fecha de entrega, cajas reales', 'ERP (edición del pedido). Reparto y fecha se empujan a Anita; si Anita falla, no se graba. Cajas reales: si Anita falla, el ERP las guarda y avisa.'],
                    ['Renglones, kilos, precios, pesada, Suspender, Eliminar', 'Sistema viejo (Anita). Después: Traer pedidos de Anita. El ERP muestra aviso amarillo y bloquea pesada/suspender/borrar.'],
                    ['Pedido nacido en el ERP', 'Se edita completo en el ERP. Al guardar puede sincronizar a Anita (flag BIERZO_PEDIDO_ANITA_SYNC_AL_EDITAR); no pisa kilos/piezas reales de Anita con cero del ERP.'],
                    ['Reimportar Anita', 'Solo-nuevos / no pisa pedidos ERP. Los de origen Anita actualizan bonificaciones y líneas.'],
                ],
            ],
            'parrafos2' => [
                'En la factura modal, la columna Bonificación anticipa esos kilos. Al facturar, el remito conserva el número reservado en Anita y la sesión de impresión aplica el filtro del capítulo 24 si el programa lo tiene activo.',
            ],
        ],
    ],
];
