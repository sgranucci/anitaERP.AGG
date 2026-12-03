<div class="alert alert-info mb-3" role="note">
    <div class="font-weight-bold mb-1">C&oacute;mo se elige el programa al imprimir</div>
    <p class="mb-2 small">
        Primero se miran los programas de la <strong>empresa del comprobante</strong>
        (y los de &laquo;todas las empresas&raquo;). Entre esos, gana la regla m&aacute;s espec&iacute;fica:
    </p>
    <ol class="mb-2 small pl-3">
        <li><strong>Cliente</strong> (c&oacute;digos de cliente particulares)</li>
        <li><strong>Vendedor</strong> (vendedores particulares)</li>
        <li><strong>Provincia de entrega</strong></li>
        <li><strong>Transporte / reparto</strong></li>
        <li><strong>Default</strong> (el resto de casos de esa empresa)</li>
    </ol>
    <p class="mb-1 small">
        <strong>Ejemplo El Bierzo:</strong> el programa <em>Est&aacute;ndar</em> lleva empresa El Bierzo + regla Default.
        El de <em>Tucum&aacute;n</em> lleva la misma empresa + provincia Tucum&aacute;n.
        Un recorrete especial lleva la misma empresa + ese reparto.
        Un vendedor puntual lleva la misma empresa + ese vendedor (modal de consulta).
        Un cliente puntual lleva la misma empresa + ese cliente (modal de consulta por c&oacute;digo).
        No hace falta listar todos los repartos en el est&aacute;ndar: Default cubre &laquo;todo lo que no matche&oacute; otra regla&raquo;.
    </p>
    <p class="mb-2 small">
        Si el comprobante es de un cliente con regla propia, gana el cliente (antes que el vendedor).
        Si no, y es de un vendedor con regla propia, gana el vendedor.
        Si no, y un reparto especial entrega en Tucum&aacute;n, gana la provincia.
        En AGG o en la nube, cada empresa (Biyemas, Kandiko, etc.) tiene sus propios programas.
    </p>
    <p class="mb-2 small">
        <strong>Al facturar</strong> (pedido, mostrador y picking) cada usuario decide en su Configura salida,
        con <em>Disparar al grabar</em>, y el papel sale por la impresora de ese usuario.
        <em>Disparar impresión</em> en el programa lo abre para todos.
        <em>Enviar a impresora automáticamente</em> manda el papel o deja la sesión para elegir copias (Envío, etc.).
    </p>
    <p class="mb-0 small">
        <strong>Impresora:</strong> en las copias de papel dej&aacute; <em>Impresora del usuario</em>
        para que cada operador (Omard, Daniela, etc.) imprima en su cola desde la sesi&oacute;n.
        Si fij&aacute;s una impresora en la copia, todos salen por esa misma cola.
        NAS / archivo sigue con salida fija del programa.
    </p>
</div>
