<!-- CSRF Token -->
<meta name="csrf-token" content="{{ csrf_token() }}">
@php
    $consultaArticuloListaDefaultId = (int) config('precio.listaprecio_default_id', 1);
    $consultaArticuloListaDefaultNombre = $consultaArticuloListaDefaultId > 0
        ? \Illuminate\Support\Facades\DB::table('listaprecio')->where('id', $consultaArticuloListaDefaultId)->value('nombre')
        : null;
@endphp
<script>
    window.consultaArticuloListaprecioDefault = {
        id: {{ $consultaArticuloListaDefaultId }},
        nombre: @json($consultaArticuloListaDefaultNombre)
    };
</script>

<div class="modal fade" id="consultaarticuloModal" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="exampleModalLabel">Art&iacute;culos</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        {{-- Sin form anidado: el partial va dentro de otros forms; HTML cerraría el padre y el submit fallaría. --}}
        <div class="form-group row align-items-center mb-2" style="gap: 8px;">
          <label for="consulta" class="col-form-label mb-0">Buscar:</label>
          <input type="text" name="consulta" id="consulta" class="form-control form-control-sm" style="max-width: 18rem;" autocomplete="off" placeholder="SKU o descripci&oacute;n">
          @include('includes.consulta_modal_modalidad', [
              'selectId' => 'consulta_articulo_modalidad',
              'nombreCampo' => 'Descripción',
          ])
          <input type="hidden" name="consultaarticulo" id="consultaarticulo_id">
        </div>

        <div style="max-height: 60vh; overflow: auto;">
        <table class="table table-striped table-bordered table-hover" id="consultaarticulo-tabla">
          <thead>
            <tr>
              <th>ID</th>
              <th>SKU</th>
              <th>Descripción</th>
              <th>UMD</th>
              <th>Categoría</th>
              <th id="consultaarticulo-th-precio" class="text-right">Precio</th>
              <th></th>
            </tr>
          </thead>
          <tbody id="datos"></tbody>
        </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" id="cierraconsultaarticuloModal" class="btn btn-secondary" data-dismiss="modal">Cierra</button>
        <button type="button" id="aceptaconsultaarticuloModal" class="btn btn-primary">Acepta</button>
      </div>
    </div>
  </div>
</div>
@if (\App\Support\Stock\MovimientosArticuloDepositoSupport::puedeConsultar())
    @include('includes.stock.modal_kardex_deposito')
    @once('anita-movimientos-articulo-js')
        <script src="{{ asset('assets/pages/scripts/stock/recuento/movimientos_articulo.js') }}" type="text/javascript"></script>
    @endonce
@endif
