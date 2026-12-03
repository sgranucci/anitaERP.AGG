@php
    $presentacion = $presentacion ?? 'pantalla';
    $filas = $datas ?? [];
@endphp
<thead>
    @if ($presentacion === 'pdf')
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => 'Motivos de devolución',
            'subtitulo' => $subtitulo ?? '',
            'colspan' => 7,
            'logosCabecera' => $logosCabecera ?? [],
            'totalFilas' => $totalFilas ?? (is_countable($filas) ? count($filas) : 0),
        ])
    @endif
    <tr @class(['columnas' => $presentacion === 'pdf']) @if ($presentacion === 'pantalla') style="background:#85C1E9;color:#17202A;" @endif>
        <th>Código</th>
        <th>Nombre</th>
        <th>Stock</th>
        <th>Fábrica</th>
        <th>Depósito NC</th>
        <th>Orden</th>
        <th>Activo</th>
        @if ($presentacion === 'pantalla')
            <th>Acciones</th>
        @endif
    </tr>
</thead>
<tbody>
    @forelse ($filas as $data)
        <tr>
            <td>{{ $data->codigo }}</td>
            <td>{{ $data->nombre }}</td>
            <td>{{ $data->vuelve_stock ? 'Vuelve al stock' : 'No entra al stock' }}</td>
            <td>{{ ! empty($data->aplica_fabrica) ? 'Sí' : 'No' }}</td>
            <td>
                @if (! empty($data->deposito_id) && $data->relationLoaded('deposito') && $data->deposito)
                    {{ $data->deposito->codigo }} — {{ $data->deposito->nombre }}
                @elseif (! empty($data->deposito_id))
                    #{{ $data->deposito_id }}
                @else
                    STOCK
                @endif
            </td>
            <td>{{ $data->orden }}</td>
            <td>{{ $data->activo ? 'Sí' : 'No' }}</td>
            @if ($presentacion === 'pantalla')
                <td class="text-nowrap">
                    @if (can('editar-motivo-devolucion-facturacion-local', false))
                        <a href="{{ route('editar_motivo_devolucion', $data->id) }}" class="btn-accion-tabla tooltipsC" title="Editar">
                            <i class="fa fa-edit"></i>
                        </a>
                    @endif
                    @if (can('eliminar-motivo-devolucion-facturacion-local', false))
                        <a href="{{ route('eliminar_motivo_devolucion', $data->id) }}" class="btn-accion-tabla tooltipsC eliminar-registro" title="Eliminar">
                            <i class="fa fa-times-circle text-danger"></i>
                        </a>
                    @endif
                </td>
            @endif
        </tr>
    @empty
        @if ($presentacion === 'pantalla')
            <tr>
                <td colspan="8" class="text-center text-muted">No hay motivos.</td>
            </tr>
        @endif
    @endforelse
</tbody>
