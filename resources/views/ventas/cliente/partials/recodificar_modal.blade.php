@php
    use App\Support\Ventas\ClienteCodigoRecodificarSupport;
    use App\Support\Ventas\ClienteCodigoSecuenciaSupport;

    $mostrarRecodificar = isset($data)
        && ClienteCodigoRecodificarSupport::habilitada()
        && empty($soloLecturaConsulta)
        && can('actualizar-clientes', false);
    $proximoGastro = $mostrarRecodificar && ClienteCodigoSecuenciaSupport::habilitada()
        ? ClienteCodigoSecuenciaSupport::proximoGastronomia()
        : '';
    $proximoGastro2500 = $mostrarRecodificar && ClienteCodigoSecuenciaSupport::habilitada2500()
        ? ClienteCodigoSecuenciaSupport::proximoGastronomia2500()
        : '';
@endphp
@if ($mostrarRecodificar)
<div class="modal fade" id="modal-recodificar-cliente" tabindex="-1" role="dialog" aria-labelledby="modal-recodificar-cliente-titulo" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-recodificar-cliente-titulo">Recodificar cliente</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="mb-2">
                    Código actual: <strong id="recodificar-codigo-actual">{{ $data->codigo }}</strong>
                </p>
                <p class="small text-muted">
                    El código queda solo en el ERP. No se graba en Anita.
                </p>
                <div class="form-group">
                    <label for="recodificar-modo">Cómo asignar</label>
                    <select id="recodificar-modo" class="form-control">
                        <option value="secuencia">Siguiente de una secuencia</option>
                        <option value="manual">Código manual</option>
                    </select>
                </div>
                <div class="form-group" id="recodificar-bloque-secuencia">
                    <label for="recodificar-secuencia">Secuencia</label>
                    <select id="recodificar-secuencia" class="form-control">
                        <option value="{{ ClienteCodigoSecuenciaSupport::ADMINISTRACION }}">Administración (ERP)</option>
                        @if (ClienteCodigoSecuenciaSupport::habilitada())
                            <option value="{{ ClienteCodigoSecuenciaSupport::GASTRONOMIA }}">
                                Gastronomía (7000+){{ $proximoGastro !== '' ? ' · próximo '.$proximoGastro : '' }}
                            </option>
                        @endif
                        @if (ClienteCodigoSecuenciaSupport::habilitada2500())
                            <option value="{{ ClienteCodigoSecuenciaSupport::GASTRONOMIA_2500 }}">
                                Gastronomía (2500+){{ $proximoGastro2500 !== '' ? ' · próximo '.$proximoGastro2500 : '' }}
                            </option>
                        @endif
                    </select>
                </div>
                <div class="form-group d-none" id="recodificar-bloque-manual">
                    <label for="recodificar-codigo-manual">Código nuevo</label>
                    <input type="text" id="recodificar-codigo-manual" class="form-control" maxlength="20" autocomplete="off">
                </div>
                <div class="alert alert-danger d-none mb-0" id="recodificar-error"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btn-confirmar-recodificar-cliente">Recodificar</button>
            </div>
        </div>
    </div>
</div>
@endif
