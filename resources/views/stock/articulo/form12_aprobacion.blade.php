<div id="tab12" class="form12 tab-content" style="display: none">
    @php
        $circuito = $aprobacionCircuito ?? [];
        $niveles = $circuito['niveles'] ?? [];
        $arbolCircuito = $circuito['arbol'] ?? null;
        $estadoCircuito = $circuito['estado'] ?? '';
    @endphp
    <div class="card-body">
        <h5 class="mb-3"><i class="fa fa-sitemap"></i> Circuito de aprobación</h5>

        @if (empty($circuito['habilitado']))
            <div class="alert alert-secondary py-2">
                El circuito de aprobación de artículos está desactivado. Se muestra el historial de los movimientos que existan.
            </div>
        @endif

        <div class="mb-2">
            <strong>Estado del artículo:</strong> {{ $estadoCircuito !== '' ? $estadoCircuito : '—' }}
            @if ($arbolCircuito)
                &nbsp;·&nbsp; <strong>Árbol:</strong> {{ $arbolCircuito['nombre'] }}
            @endif
        </div>

        @if (! empty($circuito['resumen']))
            <div class="alert alert-info py-2">{{ $circuito['resumen'] }}</div>
        @endif

        @if (! empty($circuito['alerta']))
            <div class="alert alert-warning py-2">{{ $circuito['alerta'] }}</div>
        @endif

        @if (count($niveles) > 0)
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0" id="tabla-aprobacion-articulo">
                <thead style="background:#85C1E9;color:#17202A;">
                    <tr>
                        <th style="width: 8%;">Nivel</th>
                        <th style="width: 14%;">Estado</th>
                        <th>Firmantes del nivel</th>
                        <th>Quién / cuándo</th>
                        <th>Observación</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($niveles as $nivel)
                        @php
                            $claseEstado = match ($nivel['estado']) {
                                'Aprobado' => 'badge-success',
                                'Pendiente' => 'badge-warning',
                                'Rechazado' => 'badge-danger',
                                default => 'badge-secondary',
                            };
                        @endphp
                        <tr class="{{ $nivel['aqui'] ? 'table-warning' : '' }}">
                            <td class="text-center">
                                {{ $nivel['nivel'] }}
                                @if ($nivel['aqui'])
                                    <br><span class="badge badge-dark">Aquí</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $claseEstado }}">{{ $nivel['estado'] }}</span>
                            </td>
                            <td>
                                @forelse ($nivel['firmantes'] as $firmante)
                                    <div>
                                        {{ $firmante['nombre'] }}
                                        @if (! empty($firmante['suplente_de']))
                                            <small class="text-muted">(suplente de {{ $firmante['suplente_de'] }})</small>
                                        @endif
                                        @if ($firmante['suspendido'])
                                            <span class="badge badge-light border">suspendido</span>
                                        @endif
                                    </div>
                                @empty
                                    <span class="text-muted">Sin firmantes configurados</span>
                                @endforelse
                            </td>
                            <td>
                                @if (! empty($nivel['quien']))
                                    {{ $nivel['quien'] }}
                                @endif
                                @if (! empty($nivel['fecha']))
                                    <div><small class="text-muted">{{ $nivel['fecha'] }}</small></div>
                                @endif
                            </td>
                            <td>{{ $nivel['observacion'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>
