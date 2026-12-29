{{-- Buscador de adentro de un manual. Usa el #mc-search, .mc-chapter y .mc-nav de la vista. --}}
@php
    $mcBuscador = [
        'urlTodos' => route('ayuda'),
        'vacias' => \App\Support\Ayuda\ManualBusquedaSupport::VACIAS,
        'terminaciones' => \App\Support\Ayuda\ManualBusquedaSupport::TERMINACIONES,
    ];
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/manual-buscador.css') }}?v={{ @filemtime(public_path('assets/css/manual-buscador.css')) ?: time() }}">
<script>window.mcBuscador = @json($mcBuscador);</script>
<script src="{{ asset('assets/js/manual-buscador.js') }}?v={{ @filemtime(public_path('assets/js/manual-buscador.js')) ?: time() }}"></script>
