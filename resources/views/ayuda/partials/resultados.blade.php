<div class="ab-resultados">
    <p class="text-muted small mb-3">
        @if ($busqueda['total'] > 0)
            {{ $busqueda['total'] }} {{ $busqueda['total'] === 1 ? 'resultado' : 'resultados' }}
        @endif
        <a href="{{ route('ayuda') }}" class="ml-2"><i class="fas fa-th-list"></i> Ver todos los manuales</a>
    </p>

    @if ($busqueda['corregida'] !== null)
        <p>No está «{{ $consulta }}» en los manuales. Se muestran resultados de <strong>{{ $busqueda['corregida'] }}</strong>.</p>
    @endif
    @if ($busqueda['parcial'])
        <p>Ninguna sección tiene todas las palabras. Estas tienen algunas:</p>
    @endif

    @forelse ($busqueda['resultados'] as $resultado)
        <div class="ab-resultado">
            <div class="ab-manual"><i class="fas {{ $resultado['icono'] }} mr-1"></i>{{ $resultado['manual'] }}</div>
            <a href="{{ $resultado['url'] }}" class="ab-titulo" target="_blank" rel="noopener">{{ $resultado['titulo'] }}</a>
            {{-- El extracto llega escapado desde ManualBusquedaSupport; solo agrega <mark>. --}}
            <p class="ab-extracto">{!! $resultado['extracto'] !!}</p>
        </div>
    @empty
        <p class="mb-0">No hay resultados para <strong>{{ $consulta }}</strong>. Pruebe con menos palabras o con otro término.</p>
    @endforelse

    {{ $paginador->links() }}
</div>
