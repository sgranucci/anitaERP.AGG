<!-- CSRF Token -->
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="modal fade" id="consultaclienteModal" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="exampleModalLabel">Clientes</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <form action="" method="post">
			      <div class="form-group row align-items-center mb-2" style="gap: 8px;">
   				    <label for="consultacliente" class="col-form-label mb-0">Buscar:</label>
              {{-- Sin autofocus HTML: en la factura robaba el foco del código de cliente. El foco lo pone shown.bs.modal sobre #consultacliente. --}}
              <input type="text" name="consultacliente" id="consultacliente" class="form-control form-control-sm" style="max-width: 18rem;" autocomplete="off">
              @include('includes.consulta_modal_modalidad', [
                  'selectId' => 'consulta_cliente_modalidad',
                  'nombreCampo' => 'Nombre',
              ])
              <input type="hidden" name="consultacliente_id" id="consultacliente_id">
			      </div>
        <table class="table table-striped table-bordered table-hover" id="tabla-data">
          <thead>
              <th>ID</th>
              <th>Nombre</th>
              <th>Código Anita</th>
              <th>Domicilio</th>
              <th>C.U.I.T.</th>
              <th>Provincia</th>
              <th>Localidad</th>
              <th>Acciones</th>
          </thead>
          <tbody id="datoscliente"></tbody>
        </table>
      </div>
      <div class="modal-footer">
        <button type="button" id="cierraconsultaclienteModal" class="btn btn-secondary" data-dismiss="modal">Cierra</button>
        <button type="button" id="aceptaconsultaclienteModal" class="btn btn-primary">Acepta</button>
      </div>
    </div>
  </div>
</div>
