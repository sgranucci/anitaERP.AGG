<?php

declare(strict_types=1);

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Manuales\ManualDocumentoController;
use App\Services\Stock\ManualStockFerliService;
use App\Support\Configuracion\EntornoEmpresaSupport;

/**
 * Manual Ferli: stock por OT, módulos, entradas y picking.
 */
class ManualStockFerliController extends ManualDocumentoController
{
    protected string $directorio = 'manual-stock-ferli';

    protected string $baseName = 'Manual_Usuario_AnitaERP_Stock_Ferli_OT_Picking';

    protected string $configKey = 'manual_stock_ferli';

    protected string $imgPublicPrefix = 'docs/manual-stock-ferli/img';

    protected string $etiquetaModulo = 'Stock Ferli';

    public function __construct(ManualStockFerliService $manual)
    {
        parent::__construct($manual);

        $this->atajos = [
            ['label' => 'Stock por OT', 'route' => 'rep_stockot'],
            ['label' => 'Picking', 'route' => 'picking_pedido'],
            ['label' => 'Movimientos', 'route' => 'movimientostock'],
        ];
    }

    public function index()
    {
        $this->assertFerli();

        return parent::index();
    }

    public function descargarPdf(): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $this->assertFerli();

        return parent::descargarPdf();
    }

    public function descargarWord(): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $this->assertFerli();

        return parent::descargarWord();
    }

    protected static function rutaPdf(): string
    {
        return 'manual_stock_ferli_pdf';
    }

    protected static function rutaWord(): string
    {
        return 'manual_stock_ferli_word';
    }

    private function assertFerli(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            abort(404);
        }
    }
}
