var ptractividad_uif_id;
var ptrnombreactividad_uif;

function buscar_datos_actividad_uif(consulta) {
    $.ajax({
        url: carpetaBase+'/uif/consultaactividad_uif',
        type: 'POST',
        dataType: 'HTML',
	    headers: {
        	'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    	},
        data: {
            consulta: consulta
        },
    })
    .done (function(respuesta) {
		const resp = respuesta.replace(/\\/g, '');
        $("#datosactividad_uif").html("");
        $("#datosactividad_uif").html(resp);
    })
    .fail (function() {
        console.log("error");
    });
}

// Si pulsamos tecla enter en un Input no envia formulario
$("input").keydown(function (e){
    // Capturamos qué tecla ha sido
    var keyCode= e.which;
    // Si la tecla es el Intro/Enter
    if (keyCode == 13){
      // Evitamos que se ejecute eventos
      e.preventDefault();
      // Devolvemos falso
      return false;
    }
  });

function activa_eventos_consultaactividad_uif()
{
    // Consulta de servicios
    $('.consultaactividad_uif').on('click', function (event) {
        let actividad_uif_id = $("#actividad_uif_id").val();

        ptractividad_uif_id = $(this).parents("tr").find(".actividad_uif_id");
		ptrnombreactividad_uif = $(this).parents("tr").find(".nombreactividad_uif");

        // Abre modal de consulta
        $("#consultaactividad_uifModal").modal('show');

        // Si tiene algo en el filtro de categorias abre directo la consulta
        ($.isNumeric(actividad_uif_id))
            buscar_datos_actividad_uif();
    });

    // UX compartida: click fila = Elegir, Enter/Acepta = primero (si no hay, busca/cierra), foco y live search.
    if (window.ConsultaModalUx && typeof window.ConsultaModalUx.activar === 'function') {
        window.ConsultaModalUx.activar({
            ns: 'actividad_uif',
            modalSelector: '#consultaactividad_uifModal',
            buscadorSelector: '#consultaactividad_uif',
            tbodySelector: '#datosactividad_uif',
            eligeSelector: '.eligeconsultaactividad_uif',
            aceptaSelector: '#aceptaconsultaactividad_uifModal',
            buscar: function (termino) {
                buscar_datos_actividad_uif(termino);
            },
            liveSearch: true,
        });
    }

    $(document).on('click', '.eligeconsultaactividad_uif', function () {
        let seleccion = $(this).parents("tr").children().html();
        let nombre = $(this).parents("tr").find(".nombre").html();

        $(ptractividad_uif_id).val(seleccion);
        $(ptrnombreactividad_uif).val(nombre);

        $("#actividad_uif_id").val(seleccion);
        $("#nombreactividad_uif").val(nombre);

        $('#consultaactividad_uifModal').modal('hide');
    });

    $('#actividad_uif_id').on('change', function (event) {
        event.preventDefault();
        let actividad_uif_id = $("#actividad_uif_id").val();

        if ($.isNumeric(actividad_uif_id))
        {
            let url_res = carpetaBase+'/uif/leerunaactividad_uif/'+actividad_uif_id;

            $("#actividad_uif_id").val("");
            $("#nombreactividad_uif").val("");
            
            $.get(url_res, function(data){
                if (data)
                {
                    $("#actividad_uif_id").val(data.id);
                    $("#nombreactividad_uif").val(data.nombre);
                }
            });

            setTimeout(() => {
            }, 1000);
        } 
        else
            $("#nombreactividad_uif").val("");
    });

    $('.actividad_uif_id').on('change', function (event) {
        event.preventDefault();
        var ptrrenglon = this;

        // Lee concepto gasto
        let actividad_uif_id = $(this).val();
        let url_res = carpetaBase+'/uif/leerunaactividad_uif/'+actividad_uif_id;

        $.get(url_res, function(data){
            if (data)
            {
                $(ptrrenglon).parents("tr").find(".actividad_uif_id").val(data.id);
			    $(ptrrenglon).parents("tr").find(".nombreactividad_uif").val(data.nombre);

                $("#actividad_uif_id").val(data.id);
                $("#nombreactividad_uif").val(data.nombre);
            }
        });

        setTimeout(() => {
        }, 1000);

    });

}




