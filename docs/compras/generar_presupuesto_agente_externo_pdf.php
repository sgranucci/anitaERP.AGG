<?php

/**
 * Genera el PDF de presupuesto de esfuerzo del agente externo IA.
 * Uso: php docs/compras/generar_presupuesto_agente_externo_pdf.php
 */

require __DIR__ . '/../../vendor/autoload.php';

$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Reportes\DompdfListadoSupport;
use Illuminate\Support\Facades\DB;

$fases = [
    [
        'nro' => '1',
        'periodo' => 'May – jun 2026 (inicio)',
        'detalle' => 'Contrato API (POST /api/comprobantes + GET conceptos por OC/CUIT/tipo); montaje Facturas_scan y visualización de PDF en precarga; sync Anita al ingreso por API; primeras tablas/SQL de precarga.',
        'horas' => 32,
    ],
    [
        'nro' => '2',
        'periodo' => 'Jun 2026',
        'detalle' => 'Endurecimiento y pruebas con el agente: validaciones de CUIT/proveedor, OC inexistente o mal leída, CAE/vto nulos, control de duplicados, log de llamados, selección de proveedor por CUIT (no el primero), tipificación de errores.',
        'horas' => 62,
    ],
    [
        'nro' => '3',
        'periodo' => 'Jul 2026',
        'detalle' => 'Puesta en marcha en producción (primeras precargas API); logger ApiPrecarga; bandeja de errores de recepción; ajustes de conceptos/tipos al entrar el scan.',
        'horas' => 32,
    ],
    [
        'nro' => '4',
        'periodo' => 'Ago – oct 2026',
        'detalle' => 'Seguimiento operativo: incidentes con el agente (empresa mal, proveedor regularizado/inactivo, tipo de comprobante, OC); unicidad AFIP; avisos multi-CC; soporte con volumen alto (sep–oct >500 docs/mes).',
        'horas' => 38,
    ],
    [
        'nro' => '5',
        'periodo' => 'Nov – dic 2026',
        'detalle' => 'Controles fiscales y canal: empresa solo por CUIT receptor (sin fallback a OC); WSCDC al ingreso API; reporte/KPI facturas por canal (agente vs scan vs mail); análisis puntuales (ej. OC con dígito traspuesto).',
        'horas' => 20,
    ],
];

$total = array_sum(array_column($fases, 'horas'));

$origenApi = function ($q) {
    $q->where('origen_entrada', 'API')
        ->orWhereNull('origen_entrada')
        ->orWhere('origen_entrada', '');
};

$kpiApi = (int) DB::table('precarga_comprobante_proveedor')->where($origenApi)->count();
$kpiApiDesde = DB::table('precarga_comprobante_proveedor')->where($origenApi)->min('created_at');
$kpiApiHasta = DB::table('precarga_comprobante_proveedor')->where($origenApi)->max('created_at');
$kpiErrores = (int) DB::table('precarga_comprobante_recepcion_error')->count();
$kpiErrDesde = DB::table('precarga_comprobante_recepcion_error')->min('created_at');
$kpiErrHasta = DB::table('precarga_comprobante_recepcion_error')->max('created_at');
$kpiDic = (int) DB::table('precarga_comprobante_proveedor')
    ->where($origenApi)
    ->where('created_at', '>=', '2026-12-01')
    ->count();

$fmt = static function (?string $dt): string {
    if ($dt === null || $dt === '') {
        return '—';
    }

    return date('d/m/Y', strtotime($dt));
};

$html = view('docs.presupuesto_agente_externo_facturas', [
    'titulo' => 'Presupuesto de esfuerzo — Agente externo IA',
    'subtitulo' => 'API de precarga de facturas de proveedores (anitaERP)',
    'generado' => date('d/m/Y H:i'),
    'logoAbsoluto' => EmpresaLogoArchivo::rutaLogoDefault(),
    'fases' => $fases,
    'totalHoras' => $total,
    'kpiApi' => $kpiApi,
    'kpiApiDesde' => $fmt($kpiApiDesde),
    'kpiApiHasta' => $fmt($kpiApiHasta),
    'kpiErrores' => $kpiErrores,
    'kpiErrDesde' => $fmt($kpiErrDesde),
    'kpiErrHasta' => $fmt($kpiErrHasta),
    'kpiDic' => $kpiDic,
])->render();

$ruta = __DIR__ . '/presupuesto_agente_externo_ia_facturas_proveedores.pdf';

DompdfListadoSupport::guardar($html, $ruta, [
    'paper' => 'A4',
    'orientation' => 'portrait',
    'titulo_corto' => 'Agente IA · facturas proveedores',
]);

echo "OK {$ruta}\n";
echo 'bytes=' . filesize($ruta) . "\n";
echo "total_horas={$total}\n";
