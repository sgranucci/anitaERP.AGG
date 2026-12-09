<?php

declare(strict_types=1);

namespace App\Services\Configuracion\Handlers;

use App\Contracts\Configuracion\ModuloAvisoDespachoHandlerInterface;
use App\Mail\Configuracion\ModuloAvisoMail;
use App\Models\Configuracion\ModuloAvisoTipo;
use App\Services\Configuracion\ModuloAvisoService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * El Bierzo: mail del control diario de copia de comprobantes al NAS.
 */
class VentasImpresionNasAvisoHandler implements ModuloAvisoDespachoHandlerInterface
{
    public function __construct(
        private readonly ModuloAvisoService $moduloAvisoService,
    ) {
    }

    public function despachar(ModuloAvisoTipo $tipo, int $entityId, array $opciones = []): void
    {
        $emails = array_values(array_unique(array_filter(array_map(
            static fn ($e) => strtolower(trim((string) $e)),
            $this->moduloAvisoService->resolverEmailsDestinatarios($tipo, $this->contextoFiltro($entityId))
        ))));
        if ($emails === []) {
            Log::info('VentasImpresionNasAviso: sin destinatarios activos', ['tipo_id' => $tipo->id]);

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
                Log::error('VentasImpresionNasAviso: falló envío', [
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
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
            'fecha' => now()->timezone('America/Argentina/Buenos_Aires')->format('Y-m-d'),
            'resumen' => '',
            'detalle' => '',
            'nas_mensaje' => '',
            'dia_total' => '0',
            'dia_ok' => '0',
            'dia_pendiente' => '0',
            'dia_error' => '0',
            'dia_agotados' => '0',
            'dia_ok_sin_archivo' => '0',
            'backlog_pendiente' => '0',
            'backlog_error' => '0',
            'backlog_agotados' => '0',
            'comando' => 'php artisan ventas:verificar-impresion-nas --dry-run',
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
