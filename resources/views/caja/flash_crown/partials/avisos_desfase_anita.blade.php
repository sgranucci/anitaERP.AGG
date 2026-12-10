@php
    $avisosDesfaseAnita = $avisosDesfaseAnita ?? [];
    $puedeRevertirJuego = can('revertir-facturacion-juego', false);
@endphp
@if (! empty($avisosDesfaseAnita))
    @foreach ($avisosDesfaseAnita as $avisoDesfase)
        @php
            $esEstructura = is_array($avisoDesfase);
            $mensaje = $esEstructura ? (string) ($avisoDesfase['mensaje'] ?? '') : (string) $avisoDesfase;
            $flashId = $esEstructura ? (int) ($avisoDesfase['flash_id'] ?? 0) : 0;
            $rubro = $esEstructura ? (string) ($avisoDesfase['rubro'] ?? '') : '';
            $rubroLabel = $esEstructura ? (string) ($avisoDesfase['rubro_label'] ?? $rubro) : '';
            $fechaAviso = $esEstructura ? (string) ($avisoDesfase['fecha'] ?? '') : '';
            $salaIdAviso = (int) ($sala->id ?? ($flash->sala_id ?? 0));
        @endphp
        <div class="alert alert-danger py-2 mb-2" role="alert">
            <div class="d-flex flex-wrap align-items-start justify-content-between" style="gap:.5rem;">
                <div>
                    <i class="fa fa-exclamation-triangle mr-1"></i>
                    <strong>Desfase Anita ↔ ERP</strong>
                    — {{ $mensaje }}
                </div>
                @if ($puedeRevertirJuego && $flashId > 0 && $rubro !== '')
                    <form method="post" action="{{ route('revertir_facturacion_juego') }}" class="mb-0"
                        onsubmit="return confirm('¿Revertir {{ $rubroLabel }}? Se borra la venta y el asiento ERP, se libera el flash y se reimporta Anita.');">
                        @csrf
                        <input type="hidden" name="flash_id" value="{{ $flashId }}">
                        <input type="hidden" name="rubro" value="{{ $rubro }}">
                        <input type="hidden" name="fecha" value="{{ $fechaAviso }}">
                        <input type="hidden" name="sala_id" value="{{ $salaIdAviso }}">
                        <input type="hidden" name="retorno" value="flash">
                        <button type="submit" class="btn btn-danger btn-sm">
                            <i class="fa fa-undo"></i> Revertir {{ $rubroLabel }}
                        </button>
                    </form>
                @endif
            </div>
        </div>
    @endforeach
@endif
