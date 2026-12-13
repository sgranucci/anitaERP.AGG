function buscar_datos_reserva(consulta) {
    let empresa_id = $("#empresa_id").val();

    $.ajax({
        url: carpetaBase+'/receptivo/reserva/consultareserva',
        type: 'POST',
        dataType: 'HTML',
	    headers: {
        	'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    	},
        data: {
            consulta: consulta,
            empresa_id: empresa_id
        },
    })
    .done (function(respuesta) {
		const resp = respuesta.replace(/\\/g, '');
        $("#datosreserva").html("");
        $("#datosreserva").html(resp);
    })
    .fail (function() {
        console.log("error");
    });
}

// Si pulsamos tecla enter en un Input no envia formulario
$("input").keydown(function (e){
    // Capturamos qué telca ha sido
    var keyCode= e.which;
    // Si la tecla es el Intro/Enter
    if (keyCode == 13){
      // Evitamos que se ejecute eventos
      e.preventDefault();
      // Devolvemos falso
      return false;
    }
  });

// UX del modal (click fila, Enter = primero, Acepta, foco, live search): ConsultaModalUx.
// La apertura y el Elegir (.eligeconsultareserva) viven en caja/voucher/crear.js.
function activa_ux_consultareserva() {
    if (window.ConsultaModalUx && typeof window.ConsultaModalUx.activar === 'function') {
        window.ConsultaModalUx.activar({
            ns: 'reserva',
            modalSelector: '#consultareservaModal',
            buscadorSelector: '#consultareserva',
            tbodySelector: '#datosreserva',
            eligeSelector: '.eligeconsultareserva',
            aceptaSelector: '#aceptaconsultareservaModal',
            buscar: buscar_datos_reserva,
            liveSearch: true,
        });
    }
}

$(function () {
    activa_ux_consultareserva();
});




