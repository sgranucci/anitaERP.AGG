<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\Services\Manuales\ManualContenidoService;

class ManualIngresoEgresoService extends ManualContenidoService
{
    protected string $contenidoRelativo = 'docs/manual-ingresoegreso/contenido.php';

    protected string $configKey = 'manual_ingresoegreso';
}
