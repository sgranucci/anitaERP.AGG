<?php

namespace App\Services\Stock;

use App\Exports\Stock\StkmovIntAgrupacionReporteExport;
use App\Mail\Stock\StkmovIntAgrupacionSemanalMail;
use App\Models\Configuracion\ModuloAvisoTipo;
use App\Services\Configuracion\ModuloAvisoService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Mail\MailSmtpErrorSupport;
use App\Support\Stock\StkmovIntAgrupacionReporteFiltros;
use App\Support\Stock\StkmovIntAgrupacionReporteSupport;
use App\Support\Stock\StkmovIntAgrupacionSemanalMailSupport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

class StkmovIntAgrupacionSemanalMailDistribucionService
{
    public function __construct(
        private readonly ModuloAvisoService $moduloAvisoService,
    ) {
    }

    /**
     * @param  list<string>  $ccEmails
     * @return array<string, mixed>
     */
    public function ejecutar(
        ?string $emision = null,
        ?string $fechaDesde = null,
        ?string $fechaHasta = null,
        bool $enviarMail = true,
        bool $dryRun = false,
        array $ccEmails = [],
        string $perfil = StkmovIntAgrupacionSemanalMailSupport::PERFIL_JUEVES,
    ): array {
        $perfil = StkmovIntAgrupacionSemanalMailSupport::normalizarPerfil($perfil);
        $meta = StkmovIntAgrupacionSemanalMailSupport::metaPerfil($perfil);

        $base = [
            'omitido' => false,
            'motivo' => null,
            'perfil' => $perfil,
            'emision' => null,
            'fecha_desde' => null,
            'fecha_hasta' => null,
            'totales' => [],
            'aviso' => '',
            'destinos' => [],
            'cc' => [],
            'mail_enviado' => false,
            'mail_destino' => null,
            'mail_error' => null,
            'excel_generado' => false,
            'filas' => 0,
            'titulo' => $meta['titulo'],
            'dry_run' => $dryRun,
        ];

        if (! EntornoEmpresaSupport::esElBierzo()) {
            return array_merge($base, [
                'omitido' => true,
                'motivo' => 'Solo aplica en entorno EL BIERZO (EMPRESA='.EntornoEmpresaSupport::codigo().').',
            ]);
        }

        if (! (bool) config('stock.stkmov_int_agrupacion_semanal_mail.habilitado', true)) {
            return array_merge($base, [
                'omitido' => true,
                'motivo' => 'Mail stkmov int semanal deshabilitado (stock.stkmov_int_agrupacion_semanal_mail.habilitado).',
            ]);
        }

        $rango = StkmovIntAgrupacionSemanalMailSupport::rangoDesdeEmision($emision, $perfil);
        $desde = $fechaDesde !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDesde)
            ? $fechaDesde
            : $rango['fecha_desde'];
        $hasta = $fechaHasta !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHasta)
            ? $fechaHasta
            : $rango['fecha_hasta'];

        $filtros = [
            'fecha_desde' => $desde,
            'fecha_hasta' => $hasta,
            'dto_cobro' => StkmovIntAgrupacionReporteFiltros::DTO_COBRO_DEFAULT,
        ];
        $dto = StkmovIntAgrupacionReporteFiltros::dtoCobro($filtros['dto_cobro']);
        $titulo = $meta['titulo'];
        $subtitulo = StkmovIntAgrupacionSemanalMailSupport::subtituloPeriodo($desde, $hasta, $dto, $perfil);

        $resultado = StkmovIntAgrupacionReporteSupport::consultar($filtros);
        $filas = $resultado['filas'] ?? [];
        $totales = $resultado['totales'] ?? [];

        $base['emision'] = $rango['emision'];
        $base['fecha_desde'] = $desde;
        $base['fecha_hasta'] = $hasta;
        $base['totales'] = $totales;
        $base['aviso'] = (string) ($resultado['aviso'] ?? '');
        $base['filas'] = count($filas);
        $base['subtitulo'] = $subtitulo;

        $excelBinario = $this->generarExcel($filas, $titulo, $subtitulo, $totales);
        $base['excel_generado'] = $excelBinario !== '';
        $nombreExcel = sprintf(
            '%s_%s_%s.xlsx',
            $meta['prefijo_archivo'],
            str_replace('-', '', $desde),
            str_replace('-', '', $hasta)
        );

        $destinos = $this->destinos($meta['codigo_aviso']);
        $base['destinos'] = $destinos;
        $cc = $this->normalizarEmails($ccEmails);
        $base['cc'] = $cc;

        if ($dryRun || ! $enviarMail) {
            return $base;
        }

        if ($destinos === []) {
            return array_merge($base, [
                'omitido' => true,
                'motivo' => 'Sin destinatarios en Modulo Aviso (stock.'.$meta['codigo_aviso'].') ni fallback.',
            ]);
        }

        if ($excelBinario === '') {
            return array_merge($base, [
                'omitido' => true,
                'motivo' => 'No se pudo generar el Excel del informe.',
            ]);
        }

        try {
            $pending = Mail::to($destinos);
            if ($cc !== []) {
                $pending->cc($cc);
            }
            $pending->send(new StkmovIntAgrupacionSemanalMail(
                fechaDesde: $desde,
                fechaHasta: $hasta,
                totales: $totales,
                excelContenido: $excelBinario,
                nombreExcel: $nombreExcel,
                subtitulo: $subtitulo,
                perfil: $perfil,
                titulo: $titulo,
            ));
            $base['mail_enviado'] = true;
            $base['mail_destino'] = implode(', ', $destinos)
                .($cc !== [] ? ' (cc: '.implode(', ', $cc).')' : '');
        } catch (\Throwable $e) {
            Log::error('stock:distribuir-stkmov-int-agrupacion-semanal-mail falló', array_merge([
                'perfil' => $perfil,
                'desde' => $desde,
                'hasta' => $hasta,
            ], MailSmtpErrorSupport::contexto($e)));
            $base['mail_error'] = MailSmtpErrorSupport::detalle($e);
        }

        return $base;
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @param  array<string, mixed>  $totales
     */
    private function generarExcel(array $filas, string $titulo, string $subtitulo, array $totales): string
    {
        try {
            return (string) Excel::raw(
                new StkmovIntAgrupacionReporteExport($filas, $titulo, $subtitulo, $totales),
                \Maatwebsite\Excel\Excel::XLSX
            );
        } catch (\Throwable $e) {
            Log::error('stkmov_int_agrupacion_semanal: fallo Excel', ['error' => $e->getMessage()]);

            return '';
        }
    }

    /**
     * @return list<string>
     */
    private function destinos(string $codigoAviso): array
    {
        $tipo = ModuloAvisoTipo::query()
            ->where('modulo', StkmovIntAgrupacionSemanalMailSupport::MODULO)
            ->where('codigo', $codigoAviso)
            ->where('activo', true)
            ->first();

        if ($tipo) {
            $emails = $this->moduloAvisoService->resolverEmailsDestinatarios($tipo, []);
            $emails = array_values(array_unique(array_filter(array_map('strval', $emails))));
            if ($emails !== []) {
                return $this->normalizarEmails($emails);
            }
        }

        return $this->normalizarEmails(StkmovIntAgrupacionSemanalMailSupport::EMAILS_DEFAULT);
    }

    /**
     * @param  list<string>  $emails
     * @return list<string>
     */
    private function normalizarEmails(array $emails): array
    {
        $out = [];
        foreach ($emails as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[] = $email;
            }
        }

        return array_values(array_unique($out));
    }
}
