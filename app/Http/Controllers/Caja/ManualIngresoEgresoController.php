<?php

declare(strict_types=1);

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Manuales\ManualDocumentoController;
use App\Services\Caja\ManualIngresoEgresoService;

class ManualIngresoEgresoController extends ManualDocumentoController
{
    protected string $directorio = 'manual-ingresoegreso';

    protected string $baseName = 'Manual_Usuario_AnitaERP_Ingresos_Egresos';

    protected string $configKey = 'manual_ingresoegreso';

    protected string $imgPublicPrefix = 'docs/manual-ingresoegreso/img';

    protected string $etiquetaModulo = 'Ingresos y egresos';

    protected array $atajos = [
        ['label' => 'Ingresos y egresos', 'route' => 'ingresoegreso'],
        ['label' => 'Nuevo movimiento', 'route' => 'crear_ingresoegreso'],
        ['label' => 'Saldo Multicheque', 'route' => 'saldo_multicheque'],
        ['label' => 'Configuración I/E', 'route' => 'editar_configuracion_ingresoegreso'],
    ];

    public function __construct(ManualIngresoEgresoService $manual)
    {
        parent::__construct($manual);
    }

    protected static function rutaPdf(): string
    {
        return 'manual_ingresoegreso_pdf';
    }

    protected static function rutaWord(): string
    {
        return 'manual_ingresoegreso_word';
    }
}
