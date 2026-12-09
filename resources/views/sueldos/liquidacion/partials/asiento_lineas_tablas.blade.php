@php
    /** @var list<array<string, mixed>> $tablasAsiento */
    $tablasAsiento = $tablasAsiento ?? [];
    $mostrarEtiquetaGrupo = ! empty($mostrarEtiquetaGrupo);
@endphp
@foreach ($tablasAsiento as $grupoVista)
    @if ($mostrarEtiquetaGrupo && ! empty($grupoVista['etiqueta']))
        <p class="small font-weight-bold mb-1 mt-2">{{ $grupoVista['etiqueta'] }}</p>
    @endif
    <div class="table-responsive {{ ! $loop->last ? 'mb-2' : '' }}">
        <table class="table table-sm table-bordered mb-0">
            <thead style="background:#85C1E9;color:#17202A;">
                <tr>
                    <th>Cuenta</th>
                    <th>Nombre</th>
                    <th>Centro de costo</th>
                    <th class="text-right">Debe</th>
                    <th class="text-right">Haber</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($grupoVista['lineas'] ?? [] as $linea)
                    <tr>
                        <td>{{ $linea['cuenta_codigo'] }}</td>
                        <td>{{ $linea['cuenta_nombre'] }}</td>
                        <td>
                            @if (($linea['centrocosto_codigo'] ?? '') !== '')
                                {{ $linea['centrocosto_codigo'] }} {{ $linea['centrocosto_nombre'] }}
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="text-right">{{ $linea['debe'] > 0 ? number_format($linea['debe'], 2, ',', '.') : '' }}</td>
                        <td class="text-right">{{ $linea['haber'] > 0 ? number_format($linea['haber'], 2, ',', '.') : '' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted">
                            No hay conceptos AS con importe en esta corrida. Recalcule o verifique el mapeo.
                        </td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="font-weight-bold">
                    <td colspan="3" class="text-right">Totales</td>
                    <td class="text-right">{{ number_format((float) ($grupoVista['total_debe'] ?? 0), 2, ',', '.') }}</td>
                    <td class="text-right">{{ number_format((float) ($grupoVista['total_haber'] ?? 0), 2, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
@endforeach
