@if (! empty($filas))
    @php
        $totalCantidad = 0;
        $totalMonto = 0.0;
        foreach ($filas as $filaTot) {
            $totalCantidad += (int) $filaTot['cantidad'];
            $totalMonto += (float) $filaTot['monto'];
        }
    @endphp
    <h6 class="mt-3">{{ $titulo }}</h6>
    <div class="table-responsive">
        <table class="table table-sm table-bordered">
            <thead style="background:#85C1E9;color:#17202A;">
                <tr>
                    <th>Valor</th>
                    <th class="text-right">Cantidad</th>
                    <th class="text-right">Monto</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($filas as $fila)
                    <tr>
                        <td>{{ $fila['valor']->descripcion }}</td>
                        <td class="text-right">{{ number_format($fila['cantidad'], 0, ',', '.') }}</td>
                        <td class="text-right">{{ number_format($fila['monto'], 2, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr style="font-weight:bold;background:#f5f5f5;">
                    <td>Total</td>
                    <td class="text-right">{{ number_format($totalCantidad, 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($totalMonto, 2, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
@endif
