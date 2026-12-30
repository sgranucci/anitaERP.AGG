@extends("theme.$theme.layout")
@section('titulo')
    Planificación de producción
@endsection
@section('contenido')
<div class="card card-info">
    <div class="card-header">
        <h3 class="card-title">Organización semanal</h3>
        <div class="card-tools pp-toolbar">
            @if (can('crear-plan-produccion', false))
                <form method="post" action="{{ route('crear_plan_produccion') }}" class="form-inline" data-enter-campos="1">
                    @csrf
                    <input type="date" name="fecha" class="form-control form-control-sm mr-1" value="{{ now()->toDateString() }}">
                    <button class="btn btn-primary btn-sm" type="submit">Nueva semana</button>
                </form>
            @endif
        </div>
    </div>
    <div class="card-body table-responsive p-0">
        @include('includes.mensaje')
        <table class="table table-sm table-bordered mb-0" id="tabla-paginada">
            <thead style="background:#85C1E9;color:#17202A;">
                <tr>
                    <th>Semana</th>
                    <th>Estado</th>
                    <th>Responsable</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($semanas as $semana)
                    <tr>
                        <td>{{ $semana->fecha_desde->format('d/m/Y') }} al {{ $semana->fecha_hasta->format('d/m/Y') }}</td>
                        <td>{{ $semana->estado === 'confirmada' ? 'Confirmada' : 'Borrador' }}</td>
                        <td>{{ $semana->responsable->nombre ?? '' }}</td>
                        <td class="text-nowrap">
                            <a class="btn btn-outline-info btn-sm" href="{{ route('plan_produccion_organizacion', $semana->id) }}">Organización</a>
                            <a class="btn btn-outline-info btn-sm" href="{{ route('plan_produccion_propuesta', $semana->id) }}">Propuesta</a>
                            <a class="btn btn-outline-info btn-sm" href="{{ route('plan_produccion_secos', $semana->id) }}">Secos</a>
                            <a class="btn btn-outline-info btn-sm" href="{{ route('plan_produccion_calculo', $semana->id) }}">Cálculo</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4">No hay semanas cargadas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer">{{ $semanas->links() }}</div>
</div>
@endsection
