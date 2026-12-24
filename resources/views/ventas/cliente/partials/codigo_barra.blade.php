@php
    use App\Models\Ventas\Cliente;
    use App\Support\Ventas\ClienteAnitaNumeracionSupport;
    use App\Support\Ventas\ClienteNumeradorErpSupport;
    use App\Support\Ventas\ClienteCodigoEmpleadoBierzoSupport;
    use App\Support\Ventas\ClienteCodigoSecuenciaSupport;
    use App\Support\Ventas\ClienteCodigoRecodificarSupport;

    $esCliente = isset($data) && $data instanceof Cliente;
    $codigoActual = trim((string) ($esCliente ? ($data->codigo ?? '') : ''));
    $codigoCliente = old('codigo', $codigoActual !== '' ? $codigoActual : ($data->codigo ?? ''));
    $codigoEditable = ClienteAnitaNumeracionSupport::codigoManual();
    $esAlta = ! $esCliente;
    $mostrarSecuencia = ClienteCodigoSecuenciaSupport::muestraSelector($codigoActual, $esAlta);
    $secuenciaSel = old('secuencia_codigo', ClienteCodigoSecuenciaSupport::ADMINISTRACION);
    if (! in_array($secuenciaSel, [
        ClienteCodigoSecuenciaSupport::ADMINISTRACION,
        ClienteCodigoSecuenciaSupport::GASTRONOMIA,
        ClienteCodigoSecuenciaSupport::GASTRONOMIA_2500,
    ], true)) {
        $secuenciaSel = ClienteCodigoSecuenciaSupport::ADMINISTRACION;
    }
    $proximoGastro = $mostrarSecuencia && ClienteCodigoSecuenciaSupport::habilitada()
        ? ClienteCodigoSecuenciaSupport::proximoGastronomia()
        : '';
    $proximoGastro2500 = $mostrarSecuencia && ClienteCodigoSecuenciaSupport::habilitada2500()
        ? ClienteCodigoSecuenciaSupport::proximoGastronomia2500()
        : '';
    if ($mostrarSecuencia && $secuenciaSel === ClienteCodigoSecuenciaSupport::GASTRONOMIA) {
        $codigoCliente = $proximoGastro;
    } elseif ($mostrarSecuencia && $secuenciaSel === ClienteCodigoSecuenciaSupport::GASTRONOMIA_2500) {
        $codigoCliente = $proximoGastro2500;
    } elseif ($esAlta && $mostrarSecuencia) {
        $codigoCliente = '';
    }

    $mostrarSecuenciaEmpleado = ClienteCodigoEmpleadoBierzoSupport::muestraSelector($esAlta);
    $secuenciaEmpleadoSel = old('secuencia_codigo', ClienteCodigoEmpleadoBierzoSupport::CLIENTE);
    if (! in_array($secuenciaEmpleadoSel, [
        ClienteCodigoEmpleadoBierzoSupport::CLIENTE,
        ClienteCodigoEmpleadoBierzoSupport::EMPLEADO,
    ], true)) {
        $secuenciaEmpleadoSel = ClienteCodigoEmpleadoBierzoSupport::CLIENTE;
    }
    $proximoEmpleado = $mostrarSecuenciaEmpleado ? ClienteCodigoEmpleadoBierzoSupport::proximoVisible() : '';
    $desdeEmpleado = ClienteCodigoEmpleadoBierzoSupport::desde();
    $hastaEmpleado = ClienteCodigoEmpleadoBierzoSupport::hasta();
    if ($esAlta && ClienteAnitaNumeracionSupport::estaHabilitada()) {
        $proximoCliente = ClienteAnitaNumeracionSupport::proximoCodigoVisible();
    } elseif ($esAlta && ClienteNumeradorErpSupport::habilitada()) {
        $proximoCliente = ClienteNumeradorErpSupport::proximoVisible();
    } else {
        $proximoCliente = '';
    }
    $serieEmpleado = $mostrarSecuenciaEmpleado
        && $secuenciaEmpleadoSel === ClienteCodigoEmpleadoBierzoSupport::EMPLEADO;
    if ($esAlta && $serieEmpleado && $proximoEmpleado !== '') {
        $codigoCliente = $proximoEmpleado;
    } elseif ($esAlta && $proximoCliente !== '') {
        $codigoCliente = $proximoCliente;
    }
    $codigoIndicativo = $esAlta && ($proximoCliente !== '' || $proximoEmpleado !== '');
    $puedeRecodificar = ! $esAlta
        && ClienteCodigoRecodificarSupport::habilitada()
        && empty($soloLecturaConsulta)
        && can('actualizar-clientes', false);
@endphp
@if ($mostrarSecuencia)
    <div class="d-inline-flex align-items-center ml-2 mr-1">
        <label for="secuencia_codigo" class="mb-0 mr-2 small font-weight-bold text-white">Secuencia</label>
        <select name="secuencia_codigo"
                id="secuencia_codigo"
                form="form-general"
                class="form-control form-control-sm"
                style="width: auto; min-width: 14rem;"
                title="Administración sigue ERP. Gastronomía 7000+ o 2500+ según el tipo de cliente interno."
                data-proximo-gastro="{{ $proximoGastro }}"
                data-proximo-gastro-2500="{{ $proximoGastro2500 }}">
            <option value="{{ ClienteCodigoSecuenciaSupport::ADMINISTRACION }}"
                @if ($secuenciaSel === ClienteCodigoSecuenciaSupport::ADMINISTRACION)
                    selected
                @endif
            >
                Administración (ERP)
            </option>
            @if (ClienteCodigoSecuenciaSupport::habilitada())
                <option value="{{ ClienteCodigoSecuenciaSupport::GASTRONOMIA }}"
                    @if ($secuenciaSel === ClienteCodigoSecuenciaSupport::GASTRONOMIA)
                        selected
                    @endif
                >
                    Gastronomía (7000+)
                </option>
            @endif
            @if (ClienteCodigoSecuenciaSupport::habilitada2500())
                <option value="{{ ClienteCodigoSecuenciaSupport::GASTRONOMIA_2500 }}"
                    @if ($secuenciaSel === ClienteCodigoSecuenciaSupport::GASTRONOMIA_2500)
                        selected
                    @endif
                >
                    Gastronomía (2500+)
                </option>
            @endif
        </select>
    </div>
@endif
@if ($mostrarSecuenciaEmpleado)
    <div class="d-inline-flex align-items-center ml-3">
        <label for="secuencia_codigo" class="mb-0 mr-1 small font-weight-normal text-white" style="opacity:.85;">Secuencia</label>
        <select name="secuencia_codigo"
                id="secuencia_codigo"
                form="form-general"
                class="form-control form-control-sm"
                style="width: auto; min-width: 6.5rem;"
                title="Cliente: numeración habitual, próximo {{ $proximoCliente }}. Empleado: {{ $desdeEmpleado }} a {{ $hastaEmpleado }}, próximo {{ $proximoEmpleado }}. Se confirma al guardar."
                data-proximo-empleado="{{ $proximoEmpleado }}"
                data-proximo-cliente="{{ $proximoCliente }}">
            <option value="{{ ClienteCodigoEmpleadoBierzoSupport::CLIENTE }}"
                @if ($secuenciaEmpleadoSel === ClienteCodigoEmpleadoBierzoSupport::CLIENTE)
                    selected
                @endif
            >
                Cliente
            </option>
            <option value="{{ ClienteCodigoEmpleadoBierzoSupport::EMPLEADO }}"
                @if ($secuenciaEmpleadoSel === ClienteCodigoEmpleadoBierzoSupport::EMPLEADO)
                    selected
                @endif
            >
                Empleado
            </option>
        </select>
    </div>
@endif
<div class="d-inline-flex align-items-center ml-2">
    <label for="codigo" class="mb-0 mr-1 small font-weight-normal text-white" style="opacity:.85;">Código</label>
    <input type="text"
           name="codigo"
           id="codigo"
           form="form-general"
           class="form-control form-control-sm"
           style="width: 5.5rem;"
           value="{{ $codigoCliente }}"
           placeholder="{{ $codigoEditable || $codigoIndicativo ? '' : 'Automático' }}"
           autocomplete="off"
           title="{{ $codigoIndicativo ? 'Indicativo. Se confirma al guardar.' : 'Código del cliente en el ERP' }}"
           @if (! $codigoEditable)
               readonly
           @endif
           @if ($codigoEditable)
               required
           @endif
    >
    @if ($puedeRecodificar)
        <button type="button"
                id="btn-recodificar-cliente"
                class="btn btn-outline-light btn-sm ml-2"
                title="Cambiar el código. En el ERP es un campo propio: ya no se sincroniza con Anita.">
            Recodificar
        </button>
    @endif
</div>
@if ($mostrarSecuenciaEmpleado)
    <script>
    (function () {
        var sel = document.getElementById('secuencia_codigo');
        var cod = document.getElementById('codigo');
        if (!sel || !cod) {
            return;
        }
        var proximoEmpleado = sel.getAttribute('data-proximo-empleado') || '';
        var proximoCliente = sel.getAttribute('data-proximo-cliente') || '';
        sel.addEventListener('change', function () {
            if (sel.value === 'empleado') {
                cod.value = proximoEmpleado;
                return;
            }
            cod.value = proximoCliente;
        });
    })();
    </script>
@endif
@if ($mostrarSecuencia)
    <span class="d-block w-100 small font-weight-normal mt-1" style="opacity:.95;">
        Administración sigue ERP. Gastronomía 7000+ es directorio/internos. Gastronomía 2500+ es invitaciones y eventos
        @if ($proximoGastro !== '')
            (próximo 7000+: {{ $proximoGastro }})
        @endif
        @if ($proximoGastro2500 !== '')
            (próximo 2500+: {{ $proximoGastro2500 }})
        @endif
        .
    </span>
    <script>
    (function () {
        var sel = document.getElementById('secuencia_codigo');
        var cod = document.getElementById('codigo');
        if (!sel || !cod) {
            return;
        }
        var proximoGastro = sel.getAttribute('data-proximo-gastro') || '';
        var proximoGastro2500 = sel.getAttribute('data-proximo-gastro-2500') || '';
        sel.addEventListener('change', function () {
            if (sel.value === 'gastronomia') {
                cod.value = proximoGastro;
                return;
            }
            if (sel.value === 'gastronomia_2500') {
                cod.value = proximoGastro2500;
                return;
            }
            cod.value = '';
        });
    })();
    </script>
@endif
