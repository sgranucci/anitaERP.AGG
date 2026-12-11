@php
    use App\Support\Contable\CalendarioImpositivoAccessSupport as Access;
    $ruta = request()->route()?->getName();
@endphp
<ul class="nav nav-pills mb-3">
    @if (Access::puedeVerMisTareas())
        <li class="nav-item">
            <a class="nav-link {{ $ruta === 'calendario_impositivo_mis_tareas' ? 'active' : '' }}"
               href="{{ route('calendario_impositivo_mis_tareas') }}">Mis tareas</a>
        </li>
    @endif
    @if (Access::puedeCargar())
        <li class="nav-item">
            <a class="nav-link {{ $ruta === 'calendario_impositivo_cargar' ? 'active' : '' }}"
               href="{{ route('calendario_impositivo_cargar') }}">Cargar calendario</a>
        </li>
    @endif
    @if (Access::puedeVerTablero())
        <li class="nav-item">
            <a class="nav-link {{ $ruta === 'calendario_impositivo_tablero' ? 'active' : '' }}"
               href="{{ route('calendario_impositivo_tablero') }}">Tablero KPI</a>
        </li>
    @endif
    @if (Access::puedeVerPresencialidad())
        <li class="nav-item">
            <a class="nav-link {{ $ruta === 'calendario_impositivo_presencialidad' ? 'active' : '' }}"
               href="{{ route('calendario_impositivo_presencialidad') }}">Presencialidad</a>
        </li>
    @endif
    @if (Access::puedeVerImpuestos())
        <li class="nav-item">
            <a class="nav-link {{ in_array($ruta, ['calendario_impositivo_impuestos', 'calendario_impositivo_impuestos_nivel', 'calendario_impositivo_impuestos_carga'], true) ? 'active' : '' }}"
               href="{{ route('calendario_impositivo_impuestos') }}">Impuestos</a>
        </li>
    @endif
</ul>
