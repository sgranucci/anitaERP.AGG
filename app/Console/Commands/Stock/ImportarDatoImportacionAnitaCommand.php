<?php

namespace App\Console\Commands\Stock;

use App\ApiAnita;
use App\Models\Stock\Articulo;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\ArticuloDatoImportacionSupport;
use App\Support\Ventas\CertificadoSanitario\CertificadoSanitarioOrigenSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Importa ventas.stkmimp → articulo_dato_importacion (El Bierzo).
 */
class ImportarDatoImportacionAnitaCommand extends Command
{
    protected $signature = 'stock:importar-dato-importacion-anita
                            {--dry-run : Lista impacto sin grabar}
                            {--ejecutar : Persiste altas/actualizaciones}';

    protected $description = 'El Bierzo: importa datos de importación SENASA desde Anita stkmimp al ERP';

    public function handle(): int
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            $this->warn('Omitido: solo aplica en El Bierzo.');

            return self::SUCCESS;
        }

        if (! Schema::hasTable('articulo_dato_importacion')) {
            $this->error('Falta la tabla articulo_dato_importacion. Correr la migración primero.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $ejecutar = (bool) $this->option('ejecutar');
        if (! $dryRun && ! $ejecutar) {
            $this->error('Indicar --dry-run o --ejecutar.');

            return self::FAILURE;
        }
        if ($dryRun && $ejecutar) {
            $this->error('Usar solo uno: --dry-run o --ejecutar.');

            return self::FAILURE;
        }

        $this->line($dryRun
            ? 'Import stkmimp → articulo_dato_importacion | DRY-RUN'
            : 'Import stkmimp → articulo_dato_importacion | EJECUTAR');

        try {
            $raw = (new ApiAnita())->apiCall([
                'acc' => 'list',
                'sistema' => (string) config('senasa.numeracion_anita.sistema_ventas', 'ventas'),
                'tabla' => 'stkmimp',
                'campos' => 'stkmi_articulo,stkmi_certificado,stkmi_procedencia,stkmi_senasa,stkmi_lote,stkmi_fecha_elab,stkmi_fecha_vto',
                'whereArmado' => ' WHERE 1=1 ',
            ]);
        } catch (\Throwable $e) {
            $this->error('Bridge Anita: '.$e->getMessage());

            return self::FAILURE;
        }

        $rawStr = is_string($raw) ? $raw : json_encode($raw);
        $err = ApiAnita::extraerMensajeError($rawStr === false ? null : $rawStr);
        if ($err !== null) {
            $this->error('Anita: '.$err);

            return self::FAILURE;
        }

        $filas = ApiAnita::decodificarListaFilas($rawStr === false ? null : $rawStr);
        $crear = 0;
        $actualizar = 0;
        $sinMatch = 0;
        $vacios = 0;
        $filasTabla = [];

        foreach ($filas as $fila) {
            $skuAnita = CertificadoSanitarioOrigenSupport::skuAnita((string) ($fila->stkmi_articulo ?? ''));
            $skuClave = CertificadoSanitarioOrigenSupport::skuClave($skuAnita);
            $certAnita = trim((string) ($fila->stkmi_certificado ?? ''));
            $sep = ArticuloDatoImportacionSupport::separarCertificadoYPermiso($certAnita);
            $cert = $sep['certificado'];
            $permiso = $sep['permiso_transito'];
            $proc = trim((string) ($fila->stkmi_procedencia ?? ''));
            $senasa = trim((string) ($fila->stkmi_senasa ?? ''));
            $lote = trim((string) ($fila->stkmi_lote ?? ''));
            $elab = (int) ($fila->stkmi_fecha_elab ?? 0);
            $vto = (int) ($fila->stkmi_fecha_vto ?? 0);

            $loteUtil = ($lote !== '' && $lote !== '0') ? $lote : '';
            if ($cert === '' && $permiso === '' && $proc === '' && $loteUtil === '' && $elab <= 0) {
                $vacios++;
                $filasTabla[] = [$skuClave, '—', 'vacío', '', '', ''];

                continue;
            }

            $articulo = Articulo::query()
                ->where(function ($q) use ($skuAnita, $skuClave) {
                    $q->where('sku', $skuClave)
                        ->orWhere('sku', $skuAnita)
                        ->orWhere('sku', ltrim($skuClave, '0'));
                })
                ->first(['id', 'sku']);

            if ($articulo === null) {
                $sinMatch++;
                $filasTabla[] = [$skuClave, '—', 'sin match', $loteUtil, $cert, $permiso];

                continue;
            }

            $datos = [
                'certificado' => $cert,
                'permiso_transito' => $permiso,
                'procedencia' => $proc,
                'codigo_senasa_texto' => $senasa,
                'lote' => $loteUtil,
                'fecha_elaboracion' => $elab > 0 ? sprintf('%08d', $elab) : null,
                'fecha_vencimiento' => $vto > 0 ? sprintf('%08d', $vto) : null,
            ];

            if ($dryRun) {
                $existe = \App\Models\Stock\ArticuloDatoImportacion::query()
                    ->where('articulo_id', $articulo->id)
                    ->exists();
                $accion = $existe ? 'actualizar' : 'crear';
                if ($accion === 'crear') {
                    $crear++;
                } else {
                    $actualizar++;
                }
                $filasTabla[] = [
                    $articulo->sku,
                    (string) $articulo->id,
                    $accion.' (sim)',
                    $loteUtil,
                    $cert,
                    $permiso,
                ];

                continue;
            }

            $accion = ArticuloDatoImportacionSupport::upsertDesdeImport((int) $articulo->id, $datos);
            if ($accion === 'crear') {
                $crear++;
            } else {
                $actualizar++;
            }
            $filasTabla[] = [
                $articulo->sku,
                (string) $articulo->id,
                $accion,
                $loteUtil,
                $cert,
                $permiso,
            ];
        }

        if ($filasTabla !== []) {
            $this->table(
                ['SKU', 'articulo_id', 'acción', 'lote', 'certificado', 'permiso tránsito'],
                $filasTabla
            );
        }

        $this->table(
            ['Concepto', 'Cantidad'],
            [
                ['Filas Anita', (string) count($filas)],
                ['A crear', (string) $crear],
                ['A actualizar', (string) $actualizar],
                ['Sin match SKU', (string) $sinMatch],
                ['Vacías', (string) $vacios],
            ]
        );

        if ($dryRun) {
            $this->warn('Dry-run: no se grabó nada. Para persistir: --ejecutar');
        } else {
            $this->info('Importación persistida.');
        }

        return self::SUCCESS;
    }
}
