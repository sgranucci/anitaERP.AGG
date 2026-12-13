{{--
  Select de modalidad para modales de consulta grandes.
  Params:
    - selectId (req): id del <select>
    - nombreCampo (opt): etiqueta del modo “empieza con” (default: Nombre)
--}}
@php
    $selectId = $selectId ?? 'consulta_modal_modalidad';
    $nombreCampo = $nombreCampo ?? 'Nombre';
@endphp
<label for="{{ $selectId }}" class="col-form-label mb-0 ml-2">Modalidad:</label>
<select
    name="{{ $selectId }}"
    id="{{ $selectId }}"
    class="form-control form-control-sm"
    style="max-width: 16rem;"
    title="Genérica busca en todos los campos. {{ $nombreCampo }} empieza con filtra solo por ese campo. Se recuerda por usuario en este navegador."
>
    <option value="generica">Genérica (contiene)</option>
    <option value="nombre_empieza">{{ $nombreCampo }} empieza con</option>
</select>
