{{-- Modal consulta clientes congelados UIF --}}
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="modal fade" id="consultacliente_congelado_uifModal" role="dialog" aria-labelledby="consultacliente_congelado_uifModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
      <div class="modal-header bg-info">
        <h5 class="modal-title text-white" id="consultacliente_congelado_uifModalLabel">
          <i class="fa fa-user-slash"></i> Consultar clientes congelados UIF
        </h5>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <div class="form-group row align-items-center mb-2" style="gap: 8px;">
          <label for="consultacliente_congelado_uif" class="col-form-label mb-0">Buscar:</label>
          <input type="text" name="consultacliente_congelado_uif" id="consultacliente_congelado_uif"
            class="form-control form-control-sm" style="max-width: 22rem;"
            placeholder="ID, nombre, documento o resoluci&oacute;n"
            autocomplete="off">
          <small class="text-muted mb-0">Enter elige la primera fila. F1 / lupa abren este modal.</small>
        </div>

        <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
          <table class="table table-sm table-striped table-bordered table-hover mb-0" id="tabla-consulta-cliente-congelado-uif">
            <thead style="background:#85C1E9;color:#17202A; position: sticky; top: 0; z-index: 1;">
              <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Nro. documento</th>
                <th>Resoluci&oacute;n</th>
                <th>Fecha caducidad</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody id="datoscliente_congelado_uif"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" id="cierraconsultacliente_congelado_uifModal" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
        <button type="button" id="aceptaconsultacliente_congelado_uifModal" class="btn btn-primary">Acepta</button>
      </div>
    </div>
  </div>
</div>
