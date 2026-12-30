<?php

namespace App\Console\Commands\Compras;

use App\Models\Configuracion\ModuloAvisoTipo;
use App\Services\Compras\PrecargaCambioTipoControlService;
use App\Services\Configuracion\Handlers\ComprasPrecargaCambioTipoAvisoHandler;
use App\Support\Compras\PrecargaCambioTipoSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * AGG: control diario de facturas que cambiaron el tipo de comprobante respecto de la precarga.
 * Horario y destinatarios: Configuración → Avisos por módulo (compras / precarga_cambio_tipo_comprobante).
 */
class PrecargaCambioTipoControlCommand extends Command
{
    protected $signature = 'compras:control-cambio-tipo-precarga
                            {--desde= : Desde AAAA-MM-DD (default: día de la última corrida, o ayer)}
                            {--hasta= : Hasta AAAA-MM-DD inclusive (default: ayer)}
                            {--sin-mail : Muestra el resultado sin enviar correo}';

    protected $description = 'AGG: informa las facturas de IA que cambiaron el tipo de comprobante respecto de la precarga (solo lectura)';

    public function handle(PrecargaCambioTipoControlService $control, ComprasPrecargaCambioTipoAvisoHandler $aviso): int
    {
        if (! EntornoEmpresaSupport::esAgg()) {
            $this->info('Solo aplica a AGG.');

            return self::SUCCESS;
        }

        $tipo = ModuloAvisoTipo::porModuloYCodigo(PrecargaCambioTipoControlService::MODULO, PrecargaCambioTipoControlService::CODIGO);
        $sinMail = (bool) $this->option('sin-mail');

        try {
            [$desde, $hasta] = PrecargaCambioTipoSupport::periodo(
                now()->toDateString(),
                $tipo?->programacion_ultima_en?->toDateString(),
                trim((string) $this->option('desde')),
                trim((string) $this->option('hasta')),
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $sinMail && (! $tipo || ! $tipo->activo)) {
            $this->warn('El aviso no existe o está inactivo en Configuración → Avisos por módulo. Usá --sin-mail para consultar.');

            return self::SUCCESS;
        }

        $informe = $control->informe($desde, $hasta);
        $this->mostrar($informe);

        if ($sinMail) {
            $this->line('Sin mail: no se envió correo.');

            return self::SUCCESS;
        }
        if (! $informe['hay_cambios']) {
            $this->info('Sin cambios de tipo: no se envía correo.');

            return self::SUCCESS;
        }

        $grupos = $aviso->destinatariosPorEmpresa($tipo);
        if ($grupos === []) {
            $this->warn('El aviso no tiene destinatarios activos.');

            return self::SUCCESS;
        }

        foreach ($grupos as $empresaId => $emails) {
            $propio = $empresaId === 0 ? $informe : $control->informe($desde, $hasta, $empresaId);
            if (! $propio['hay_cambios']) {
                continue;
            }
            $aviso->despachar($tipo, 0, ['informe' => $propio, 'emails' => $emails]);
            $this->info('Correo enviado a '.implode(', ', $emails));
        }

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $informe */
    private function mostrar(array $informe): void
    {
        $this->line(sprintf(
            'Cambios de tipo %s: %d de %d comprobantes (%s) · acumulado %s: %d de %d (%s)',
            $informe['periodo'], $informe['cantidad'], $informe['total'], $informe['porcentaje'],
            $informe['periodo_mes'], $informe['cantidad_mes'], $informe['total_mes'], $informe['porcentaje_mes'],
        ));
        if ($informe['editadas'] > 0) {
            $this->line('Además, '.$informe['editadas'].' comprobantes anteriores se editaron en el período.');
        }
        if (! $informe['hay_cambios']) {
            return;
        }

        $this->table(
            ['Cambio', 'Período', 'Mes'],
            array_map(static fn (array $c) => [$c['etiqueta'], $c['cantidad'], $c['cantidad_mes']], $informe['categorias'])
        );
        $this->table(
            ['Fecha', 'OC', 'Factura', 'Proveedor', 'Tipo', 'Usuario', 'Momento', 'Hoy calcula'],
            array_map(static fn (array $f) => [
                $f['fecha'], $f['oc'], $f['factura'], mb_strimwidth($f['proveedor'], 0, 28, '…'),
                $f['tipo_precarga'].' → '.$f['tipo_final'], $f['usuario'], $f['momento'], $f['hoy'],
            ], $informe['filas'])
        );
        if ($informe['filas_omitidas'] > 0) {
            $this->line('… y '.$informe['filas_omitidas'].' más.');
        }
    }
}
