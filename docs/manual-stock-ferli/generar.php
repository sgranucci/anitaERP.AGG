<?php

/**
 * Genera el manual Stock Ferli OT/Picking (Word, PDF y HTML).
 * Ejecutar: php docs/manual-stock-ferli/generar.php
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

require dirname(__DIR__).'/manuales/generar_manual_base.php';

generarManualDocumento([
    'service' => App\Services\Stock\ManualStockFerliService::class,
    'config' => 'manual_stock_ferli',
    'img_dir' => 'docs/manual-stock-ferli/img',
    'out_dir' => __DIR__,
    'base_name' => 'Manual_Usuario_AnitaERP_Stock_Ferli_OT_Picking',
    'css' => __DIR__.'/estilos-pdf.css',
]);
