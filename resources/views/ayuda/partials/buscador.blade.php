<form method="get" action="{{ route('ayuda') }}" class="ab-form" id="ayuda-buscador" role="search"
      data-url="{{ route('ayuda_buscar') }}" autocomplete="off">
    <div class="ab-caja">
        <i class="fas fa-search ab-lupa" aria-hidden="true"></i>
        <input type="search" name="q" id="ayuda-buscador-q" class="ab-input" value="{{ $consulta }}"
               maxlength="{{ \App\Support\Ayuda\ManualBusquedaSupport::LARGO_MAXIMO }}"
               placeholder="¿Qué necesita hacer? Ej.: anular un cheque"
               aria-label="Buscar en los manuales" aria-controls="ayuda-buscador-lista" aria-autocomplete="list"
               {{ $consulta === '' ? 'autofocus' : '' }}>
        <button type="submit" class="btn btn-primary btn-sm ab-boton">Buscar</button>
    </div>
    <div class="ab-lista" id="ayuda-buscador-lista" role="listbox" hidden></div>
</form>
