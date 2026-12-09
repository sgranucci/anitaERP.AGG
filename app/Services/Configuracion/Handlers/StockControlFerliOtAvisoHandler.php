<?php

namespace App\Services\Configuracion\Handlers;

use App\Contracts\Configuracion\ModuloAvisoDespachoHandlerInterface;
use App\Mail\Configuracion\ModuloAvisoMail;
use App\Models\Configuracion\ModuloAvisoTipo;
use App\Services\Configuracion\ModuloAvisoService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Ferli: resumen diario del control de stock por lote/OT (cron stock:avisar-control-ferli-ot).
 */
class StockControlFerliOtAvisoHandler implements ModuloAvisoDespachoHandlerInterface
{
    public function __construct(
        private readonly ModuloAvisoService $moduloAvisoService,
    ) {
    }

    public function despachar(ModuloAvisoTipo $tipo, int $entityId, array $opciones = []): void
    {
        if ((int) ($opciones['divergencias'] ?? 0) <= 0 && (int) ($opciones['avisos'] ?? 0) <= 0) {
            return;
        }

        $emails = array_values(array_unique(array_filter(array_map(
            static fn ($e) => strtolower(trim((string) $e)),
            $this->moduloAvisoService->resolverEmailsDestinatarios($tipo, $this->contextoFiltro($entityId))
        ))));
        if ($emails === []) {
            Log::info('StockControlFerliOtAviso: sin destinatarios activos', ['tipo_id' => $tipo->id]);

            return;
        }

        $placeholders = array_merge($this->placeholders($entityId), array_map(
            static fn ($v) => (string) $v,
            array_intersect_key($opciones, $this->placeholders($entityId))
        ));
        $linkConsulta = $tipo->incluir_link_consulta ? $this->linkConsulta($entityId) : null;
        $asunto = $this->aplicarPlaceholders((string) $tipo->mail_asunto, $placeholders, $linkConsulta);
        $texto = $this->aplicarPlaceholders((string) ($tipo->mail_texto ?? ''), $placeholders, $linkConsulta);

        foreach ($emails as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            try {
                $mailable = new ModuloAvisoMail($asunto, $texto, $tipo->nombre, $linkConsulta, null);
                if (! empty($tipo->mail_remitente)) {
                    $mailable->from($tipo->mail_remitente);
                }
                Mail::to($email)->queue($mailable);
            } catch (\Throwable $e) {
                Log::error('StockControlFerliOtAviso: falló envío', ['email' => $email, 'error' => $e->getMessage()]);
            }
        }
    }

    public function contextoFiltro(int $entityId): array
    {
        return ['empresa_id' => null, 'centrocosto_id' => null];
    }

    public function placeholders(int $entityId): array
    {
        return [
            'fecha' => now()->timezone('America/Argentina/Buenos_Aires')->format('d/m/Y'),
            'divergencias' => '0',
            'avisos' => '0',
            'detalle' => '',
            'comando' => 'php artisan stock:control-ferli-ot --locales-por-articulo --ejemplos=-1',
        ];
    }

    public function linkConsulta(int $entityId): ?string
    {
        return null;
    }

    public function generarPdf(int $entityId): ?array
    {
        return null;
    }

    /** @param  array<string, string>  $placeholders */
    private function aplicarPlaceholders(string $plantilla, array $placeholders, ?string $linkConsulta): string
    {
        $mapa = array_merge($placeholders, ['link_consulta' => $linkConsulta ?? '']);
        $resultado = preg_replace_callback('/\{([a-z0-9_]+)\}/i', function (array $m) use ($mapa) {
            return $mapa[strtolower($m[1])] ?? $m[0];
        }, $plantilla);

        return is_string($resultado) ? $resultado : $plantilla;
    }
}
