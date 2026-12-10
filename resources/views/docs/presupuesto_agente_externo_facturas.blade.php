<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }}</title>
    <style>
        @page { margin: 28px 32px 36px 32px; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #17202A;
            line-height: 1.35;
        }
        .cabecera { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .cabecera td { vertical-align: middle; border: none; padding: 0; }
        .logo { height: 42px; }
        .titulo {
            font-size: 15px;
            font-weight: bold;
            color: #17202A;
            margin: 0 0 2px 0;
        }
        .subtitulo { font-size: 9.5px; color: #555; margin: 0; }
        .meta { font-size: 8.5px; color: #666; margin-top: 4px; }
        .bloque { margin: 10px 0 8px 0; }
        .bloque h2 {
            font-size: 11px;
            margin: 0 0 4px 0;
            color: #17202A;
            border-bottom: 1px solid #85C1E9;
            padding-bottom: 2px;
        }
        .bloque p { margin: 0 0 4px 0; }
        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        table.data th, table.data td {
            border: 1px solid #cccccc;
            padding: 5px 6px;
            vertical-align: top;
        }
        table.data thead tr.columnas th {
            background: #85C1E9;
            color: #17202A;
            font-weight: bold;
            font-size: 9px;
        }
        table.data tbody tr:nth-child(even) { background: #f5f5f5; }
        table.data .num { text-align: right; white-space: nowrap; }
        table.data .fase { width: 8%; text-align: center; font-weight: bold; }
        table.data .periodo { width: 16%; }
        table.data .horas { width: 10%; }
        table.data tfoot td {
            background: #D6EAF8;
            font-weight: bold;
        }
        ul.alcance { margin: 4px 0 0 16px; padding: 0; }
        ul.alcance li { margin-bottom: 2px; }
        .nota {
            margin-top: 12px;
            font-size: 8.5px;
            color: #555;
            border-top: 1px solid #ddd;
            padding-top: 6px;
        }
        .kpi {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }
        .kpi th, .kpi td {
            border: 1px solid #cccccc;
            padding: 4px 6px;
        }
        .kpi th { background: #EAF2F8; text-align: left; }
        .kpi td.num { text-align: right; }
    </style>
</head>
<body>
    <table class="cabecera">
        <tr>
            <td style="width: 18%;">
                @if (!empty($logoAbsoluto) && is_file($logoAbsoluto))
                    <img class="logo" src="{{ $logoAbsoluto }}" alt="AGG">
                @endif
            </td>
            <td style="width: 82%; text-align: right;">
                <p class="titulo">{{ $titulo }}</p>
                <p class="subtitulo">{{ $subtitulo }}</p>
                <p class="meta">Generado {{ $generado }} · Cliente: Grupo AGG · anitaERP</p>
            </td>
        </tr>
    </table>

    <div class="bloque">
        <h2>1. Objeto</h2>
        <p>
            Integración del <strong>agente externo de IA</strong> con anitaERP para el ingreso automático
            de facturas de proveedores: diseño y puesta en marcha de la API de precarga
            (<code>POST /api/comprobantes</code> y consulta de conceptos por OC/CUIT/tipo),
            carpeta <code>/Facturas_scan</code>, sincronización a Anita, pruebas con el agente
            y seguimiento en producción.
        </p>
    </div>

    <div class="bloque">
        <h2>2. Alcance incluido</h2>
        <ul class="alcance">
            <li>Contrato API de recepción y consulta de conceptos.</li>
            <li>Montaje de PDFs en <code>Facturas_scan</code> y visualización desde precarga.</li>
            <li>Sync Anita al ingreso por API; logs y bandeja de errores de recepción.</li>
            <li>Validaciones de negocio (CUIT, OC, duplicados, CAE/vto, empresa receptora, WSCDC).</li>
            <li>Pruebas con el proveedor del agente y soporte operativo post go-live.</li>
            <li>Reporte / KPI de facturas por canal (agente vs otros orígenes).</li>
        </ul>
    </div>

    <div class="bloque">
        <h2>3. Fuera de alcance</h2>
        <p>
            Módulo completo de comprobantes de proveedor / legajo CxP / pagos;
            PDF+IA interna del ERP; portal de proveedores; OCR de remitos COM.
        </p>
    </div>

    <div class="bloque">
        <h2>4. Desglose por fases</h2>
        <table class="data">
            <thead>
                <tr class="columnas">
                    <th class="fase">Fase</th>
                    <th class="periodo">Período</th>
                    <th>Trabajos realizados</th>
                    <th class="horas">Horas</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($fases as $fase)
                    <tr>
                        <td class="fase">{{ $fase['nro'] }}</td>
                        <td class="periodo">{{ $fase['periodo'] }}</td>
                        <td>{{ $fase['detalle'] }}</td>
                        <td class="num">{{ number_format($fase['horas'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" style="text-align: right;">Total estimado</td>
                    <td class="num">{{ number_format($totalHoras, 0, ',', '.') }} h</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="bloque">
        <h2>5. Evidencia de uso en producción (AGG)</h2>
        <table class="kpi">
            <tr>
                <th>Precargas ingresadas por agente / API</th>
                <td class="num">{{ number_format($kpiApi, 0, ',', '.') }}</td>
                <td>{{ $kpiApiDesde }} → {{ $kpiApiHasta }}</td>
            </tr>
            <tr>
                <th>Errores de recepción registrados</th>
                <td class="num">{{ number_format($kpiErrores, 0, ',', '.') }}</td>
                <td>{{ $kpiErrDesde }} → {{ $kpiErrHasta }}</td>
            </tr>
        </table>
        <p style="margin-top: 6px; font-size: 8.5px; color: #555;">
            Volumen mensual API (aprox.): jul 31 · ago 100 · sep 572 · oct 685 · nov 493 · dic {{ $kpiDic }} (parcial).
        </p>
    </div>

    <p class="nota">
        Documento interno / comercial · anitaERP · {{ $generado }} ·
        No incluye valor hora ni impuestos; solo el desglose de esfuerzo.
        Las horas son estimación reconstruida a partir de commits, sesiones de trabajo y volumen productivo.
    </p>
</body>
</html>
