<?php

namespace App\Services\Configuracion\Handlers\Concerns;

use App\Mail\Configuracion\ModuloAvisoMail;
use App\Models\Configuracion\ModuloAvisoTipo;
use App\Services\Configuracion\ModuloAvisoService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envío igual al genérico de ModuloAvisoService, sumando a los placeholders datos que solo
 * conoce quien dispara el aviso (llegan en $opciones).
 */
trait DespachaAvisoConOpciones
{
    /**
     * @param  list<string>  $claves  opciones que se usan como placeholder si vienen con valor
     * @param  array<string, mixed>  $opciones
     */
    protected function despacharConOpciones(ModuloAvisoTipo $tipo, int $entityId, array $claves, array $opciones): void
    {
        $contexto = ['modulo_aviso' => $tipo->claveCompleta(), 'entity_id' => $entityId];
        $emails = app(ModuloAvisoService::class)->resolverEmailsDestinatarios($tipo, $this->contextoFiltro($entityId));
        if ($emails === []) {
            Log::info('Aviso sin destinatarios', $contexto);

            return;
        }

        $placeholders = $this->placeholders($entityId);
        foreach ($claves as $clave) {
            $valor = trim((string) ($opciones[$clave] ?? ''));
            if ($valor !== '') {
                $placeholders[$clave] = $valor;
            }
        }

        $link = $tipo->incluir_link_consulta ? $this->linkConsulta($entityId) : null;
        $pdf = $tipo->adjuntar_pdf ? $this->generarPdf($entityId) : null;
        $asunto = $this->reemplazarPlaceholders((string) $tipo->mail_asunto, $placeholders, $link);
        $texto = $this->reemplazarPlaceholders((string) ($tipo->mail_texto ?? ''), $placeholders, $link);

        foreach ($emails as $email) {
            try {
                $mailable = new ModuloAvisoMail($asunto, $texto, $tipo->nombre, $link, $pdf);
                if (! empty($tipo->mail_remitente)) {
                    $mailable->from($tipo->mail_remitente);
                }
                Mail::to($email)->queue($mailable);
            } catch (\Throwable $e) {
                Log::warning('Aviso: error de envío', $contexto + ['email' => $email, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * @param  array<string, string>  $placeholders
     */
    private function reemplazarPlaceholders(string $plantilla, array $placeholders, ?string $link): string
    {
        $mapa = array_merge($placeholders, ['link_consulta' => $link ?? '']);
        $resultado = preg_replace_callback(
            '/\{([a-z0-9_]+)\}/i',
            static fn (array $m): string => $mapa[strtolower($m[1])] ?? $m[0],
            $plantilla,
        );

        return is_string($resultado) ? $resultado : $plantilla;
    }
}
