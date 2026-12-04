<div class="tc-mesa-ops d-flex flex-wrap" style="gap:.35rem">
    @foreach (\App\Support\Caja\TesoreriaCrownMesaSupport::TIPOS as $codigoTipo => $nombreTipo)
        @php
            $claseOperacion = match ($codigoTipo) {
                'A' => 'btn-primary',
                'C' => 'btn-outline-warning',
                'F' => 'btn-success',
                'P' => 'btn-outline-secondary',
                default => 'btn-outline-secondary',
            };
            $ayudaOperacion = \App\Support\Caja\TesoreriaCrownMesaSupport::ayuda($codigoTipo);
            // Propina suelta (P) inhabilitada: el billetaje generaba diferencias; usar Estado final (solo monto).
            $propinaInhabilitada = $codigoTipo === 'P';
            if ($propinaInhabilitada) {
                $ayudaOperacion = 'Inhabilitado: la propina se carga en Estado final (solo monto, sin billetaje).';
            }
        @endphp
        @if ($propinaInhabilitada)
            <button type="button" class="btn btn-sm {{ $claseOperacion }}" disabled
                    data-ayuda="{{ $ayudaOperacion }}" title="{{ $ayudaOperacion }}">{{ $nombreTipo }}</button>
        @else
            <button type="submit" name="tipo" value="{{ $codigoTipo }}" class="btn btn-sm {{ $claseOperacion }}"
                    data-ayuda="{{ $ayudaOperacion }}" title="{{ $ayudaOperacion }}">{{ $nombreTipo }}</button>
        @endif
    @endforeach
</div>
<p class="text-muted small tc-mesa-ops-ayuda mb-0">{{ \App\Support\Caja\TesoreriaCrownMesaSupport::ayuda('A') }}</p>
<script>
(function () {
    document.querySelectorAll('.tc-mesa-ops').forEach(function (barra) {
        if (barra.getAttribute('data-listo') === '1') {
            return;
        }
        barra.setAttribute('data-listo', '1');
        var linea = barra.nextElementSibling;
        if (!linea) {
            return;
        }
        barra.querySelectorAll('button[data-ayuda]').forEach(function (boton) {
            function mostrar() {
                linea.textContent = boton.getAttribute('data-ayuda') || '';
            }
            boton.addEventListener('mouseenter', mostrar);
            boton.addEventListener('focus', mostrar);
        });
    });
})();
</script>
