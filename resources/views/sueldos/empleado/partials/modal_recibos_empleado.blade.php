{{-- Modal: listar recibos de UN empleado en un rango de fechas. Se abre desde la fila (empleado precargado) o desde el botón general (selector F1). --}}
@php
    $recibosDesdeDefault = old('fecha_desde', now()->startOfMonth()->toDateString());
    $recibosHastaDefault = old('fecha_hasta', now()->toDateString());
@endphp
<div class="modal fade" id="modal-recibos-empleado" tabindex="-1" role="dialog" aria-labelledby="modal-recibos-empleado-titulo" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form method="get" action="{{ route('recibos_empleado_sueldos') }}" id="form-recibos-empleado" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-recibos-empleado-titulo">
                    <i class="fa fa-file-text-o"></i> Recibos de un empleado
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                @include('sueldos.partials.campo_consulta_empleado_sueldos', [
                    'prefix' => 'recibos_emp',
                    'idInputName' => 'empleado_id',
                    'layout' => 'compact',
                    'label' => 'Empleado',
                    'required' => true,
                    'nextFocus' => '#recibos_fecha_tipo',
                ])

                <div class="form-group mt-3">
                    <label for="recibos_fecha_tipo" class="small mb-1">Rango de fechas según</label>
                    <select name="fecha_tipo" id="recibos_fecha_tipo" class="form-control form-control-sm">
                        <option value="liquidacion">Fecha de liquidación</option>
                        <option value="pago">Fecha de pago</option>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="recibos_fecha_desde" class="small mb-1">Desde</label>
                        <input type="date" name="fecha_desde" id="recibos_fecha_desde" class="form-control form-control-sm" value="{{ $recibosDesdeDefault }}" required>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="recibos_fecha_hasta" class="small mb-1">Hasta</label>
                        <input type="date" name="fecha_hasta" id="recibos_fecha_hasta" class="form-control form-control-sm" value="{{ $recibosHastaDefault }}" required>
                    </div>
                </div>
                <div class="alert alert-danger py-2 d-none" id="recibos_emp_error"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> Listar recibos</button>
            </div>
        </form>
    </div>
</div>
<script>
    (function () {
        var modal = document.getElementById('modal-recibos-empleado');
        var form = document.getElementById('form-recibos-empleado');
        if (!modal || !form) { return; }

        function errorEn(mensaje) {
            var err = document.getElementById('recibos_emp_error');
            if (!mensaje) { err.classList.add('d-none'); err.textContent = ''; return; }
            err.textContent = mensaje;
            err.classList.remove('d-none');
        }

        // Acción por fila: precarga el empleado y abre el modal.
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.btn-recibos-empleado');
            if (!btn) { return; }
            e.preventDefault();
            var id = btn.getAttribute('data-empleado-id') || '';
            document.querySelector('#modal-recibos-empleado .empleado_sueldos_id').value = id;
            document.querySelector('#modal-recibos-empleado .codigoempleado_sueldos').value = btn.getAttribute('data-legajo') || '';
            document.querySelector('#modal-recibos-empleado .nombreempleado_sueldos').value = btn.getAttribute('data-nombre') || '';
            errorEn('');
            if (window.jQuery) { window.jQuery(modal).modal('show'); }
        });

        // Abrir desde el botón general: limpia la selección anterior.
        var botonGeneral = document.getElementById('btn-recibos-empleado-general');
        if (botonGeneral) {
            botonGeneral.addEventListener('click', function () {
                document.querySelector('#modal-recibos-empleado .empleado_sueldos_id').value = '';
                document.querySelector('#modal-recibos-empleado .codigoempleado_sueldos').value = '';
                document.querySelector('#modal-recibos-empleado .nombreempleado_sueldos').value = '';
                errorEn('');
            });
        }

        form.addEventListener('submit', function (e) {
            var id = document.querySelector('#modal-recibos-empleado .empleado_sueldos_id').value;
            var desde = document.getElementById('recibos_fecha_desde').value;
            var hasta = document.getElementById('recibos_fecha_hasta').value;
            if (!id) {
                e.preventDefault();
                errorEn('Seleccione un empleado (legajo + Enter o lupa).');
                return;
            }
            if (desde && hasta && hasta < desde) {
                e.preventDefault();
                errorEn('La fecha hasta no puede ser anterior a la fecha desde.');
                return;
            }
            errorEn('');
        });
    })();
</script>
