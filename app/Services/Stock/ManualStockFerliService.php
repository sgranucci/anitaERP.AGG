<?php

declare(strict_types=1);

namespace App\Services\Stock;

use App\Services\Manuales\ManualContenidoService;

class ManualStockFerliService extends ManualContenidoService
{
    protected string $contenidoRelativo = 'docs/manual-stock-ferli/contenido.php';

    protected string $configKey = 'manual_stock_ferli';
}
