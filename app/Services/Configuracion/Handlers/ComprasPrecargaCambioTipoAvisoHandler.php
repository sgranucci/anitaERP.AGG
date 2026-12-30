<?php

namespace App\Services\Configuracion\Handlers;

use App\Contracts\Configuracion\ModuloAvisoDespachoHandlerInterface;
use App\Mail\Compras\PrecargaCambioTipoControlMail;
use App\Models\Configuracion\ModuloAvisoTipo;
use App\Services\Configuracion\ModuloAvisoService;
use App\Support\Configuracion\UsuarioAvisoPreferenciaSupport;
use Illuminate\Support\Facades\Mail;

/**
 * Control diario de cambios de tipo de comprobante respecto de la precarga
 * (compras:control-cambio-tipo-precarga). El texto del aviso es la introducción;
 * las tablas del informe van debajo.
 */
class ComprasPrecargaCambioTipoAvisoHandler implements ModuloAvisoDespachoHandlerInterface
{
    public function __construct(
        private readonly ModuloAvisoService $moduloAvisoService,
    ) {}

    /**
     * Envía en el momento y deja subir el error para que el programador reintente.
     */
    public function despachar(ModuloAvisoTipo $tipo, int $entityId, array $opciones = []): void
    {
        $informe = $opciones['informe'] ?? null;
        $emails = $opciones['emails'] ?? [];
        if (! is_array($informe) || empty($informe['hay_cambios']) || ! is_array($emails) || $emails === []) {
            return;
        }

        Mail::to($emails)->send($this->armarMail($tipo, $informe));
    }

    /** @param  array<string, mixed>  $informe */
    public function armarMail(ModuloAvisoTipo $tipo, array $informe): PrecargaCambioTipoControlMail
    {
        $datos = $this->datos($informe);
        $mail = new PrecargaCambioTipoControlMail(
            $informe,
            $this->reemplazar((string) ($tipo->mail_asunto ?: $tipo->nombre), $datos),
            (string) $tipo->nombre,
            trim($this->reemplazar((string) $tipo->mail_texto, $datos)),
            (bool) $tipo->incluir_link_consulta,
        );
        if (! empty($tipo->mail_remitente)) {
            $mail->from($tipo->mail_remitente);
        }

        return $mail;
    }

    /**
     * Destinatarios agrupados por empresa. La clave 0 recibe todas las empresas.
     *
     * @return array<int, list<string>>
     */
    public function destinatariosPorEmpresa(ModuloAvisoTipo $tipo): array
    {
        $permitidos = $this->moduloAvisoService->resolverEmailsDestinatarios($tipo, $this->contextoFiltro(0));
        $grupos = [];
        $globales = [];

        foreach ($tipo->destinatarios()->where('activo', true)->with('usuarios')->get() as $dest) {
            $email = strtolower((string) $dest->emailResuelto());
            if (! in_array($email, $permitidos, true)) {
                continue;
            }
            if ($dest->usuario_id && ! UsuarioAvisoPreferenciaSupport::permite(
                (int) $dest->usuario_id,
                UsuarioAvisoPreferenciaSupport::CANAL_MAIL,
                (int) $tipo->id
            )) {
                continue;
            }
            $empresa = (int) $dest->empresa_id;
            $grupos[$empresa][$email] = $email;
            if ($empresa === 0) {
                $globales[$email] = true;
            }
        }

        foreach ($grupos as $empresa => $emails) {
            $grupos[$empresa] = array_values($empresa === 0 ? $emails : array_diff_key($emails, $globales));
        }

        return array_filter($grupos);
    }

    public function contextoFiltro(int $entityId): array
    {
        return ['empresa_id' => null, 'centrocosto_id' => null];
    }

    public function placeholders(int $entityId): array
    {
        return [
            'fecha' => now()->subDay()->format('d/m/Y'),
            'cantidad' => '0',
            'total' => '0',
            'porcentaje' => '0,0 %',
        ];
    }

    public function linkConsulta(int $entityId): ?string
    {
        return urlAppAbsoluta('compras/comprobante-proveedor');
    }

    public function generarPdf(int $entityId): ?array
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $informe
     * @return array<string, string>
     */
    private function datos(array $informe): array
    {
        return [
            'fecha' => (string) $informe['periodo'],
            'cantidad' => (string) ((int) $informe['cantidad'] + (int) $informe['editadas']),
            'total' => (string) $informe['total'],
            'porcentaje' => (string) $informe['porcentaje'],
            'link_consulta' => (string) $this->linkConsulta(0),
        ];
    }

    /** @param  array<string, string>  $datos */
    private function reemplazar(string $plantilla, array $datos): string
    {
        return (string) preg_replace_callback(
            '/\{([a-z0-9_]+)\}/i',
            static fn (array $m): string => $datos[strtolower($m[1])] ?? $m[0],
            $plantilla
        );
    }
}
