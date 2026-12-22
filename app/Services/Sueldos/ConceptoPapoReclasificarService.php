<?php

namespace App\Services\Sueldos;

use App\ApiAnita;
use App\Models\Sueldos\Concepto_Sueldos;
use App\Support\Sueldos\AnitaInfohabRangosSupport;
use App\Support\Sueldos\ConceptoAjusteRedondeoSupport;
use App\Support\Sueldos\ConceptoAnitaMapeo;
use App\Support\Sueldos\ReciboBaseCalculoSupport;
use App\Support\Sueldos\RubroCostoLaboral;

/**
 * Reclasifica conceptos según infohab del cliente + Anita hab_tipo / hab_va_recibo:
 *   pret–uret → retención
 *   pasi–uasi → asignación
 *   papo–uapo + va al recibo → contribucion (+ rubro)
 *   papo–uapo + no va → informativo
 * También corrige va_recibo ERP de todo el catálogo según el bridge.
 */
class ConceptoPapoReclasificarService
{
    /**
     * @return array{
     *   leidos_anita: int,
     *   actualizados: int,
     *   a_contribucion: int,
     *   a_informativo: int,
     *   a_retencion: int,
     *   a_asignacion: int,
     *   va_recibo_corregidos: int,
     *   unidad_medida_asignadas: int,
     *   rangos: array<string, int>,
     *   cambios: list<array<string, mixed>>,
     *   dry_run: bool,
     *   errores: list<string>
     * }
     */
    public function reclasificarDesdeAnita(bool $dryRun = false): array
    {
        $out = [
            'leidos_anita' => 0,
            'actualizados' => 0,
            'a_contribucion' => 0,
            'a_informativo' => 0,
            'a_retencion' => 0,
            'a_asignacion' => 0,
            'va_recibo_corregidos' => 0,
            'unidad_medida_asignadas' => 0,
            'rangos' => [],
            'cambios' => [],
            'dry_run' => $dryRun,
            'errores' => [],
        ];

        try {
            $rangos = AnitaInfohabRangosSupport::leerDesdeAnita();
        } catch (\Throwable $e) {
            $out['errores'][] = $e->getMessage();

            return $out;
        }
        $out['rangos'] = $rangos->toArray();

        $api = new ApiAnita;
        $raw = $api->apiCall([
            'acc' => 'list',
            'tabla' => 'haberes',
            'campos' => 'hab_codigo,hab_desc,hab_va_recibo,hab_tipo',
            'where' => '1=1',
            'sistema' => 'sueldos',
        ]);
        $parsed = ApiAnita::parsearRespuestaLista($raw);
        if (! empty($parsed['error_lectura'])) {
            $out['errores'][] = (string) $parsed['error_lectura'];

            return $out;
        }

        /** @var array<int, object> $porCodigo */
        $porCodigo = [];
        foreach ($parsed['filas'] ?? [] as $row) {
            $codigo = (int) ($row->hab_codigo ?? 0);
            if ($codigo <= 0) {
                continue;
            }
            $porCodigo[$codigo] = $row;
        }
        $out['leidos_anita'] = count($porCodigo);

        // chunkById pagina por id: no combinar con orderBy(codigo) o saltea filas (ids bajos, p. ej. 110).
        Concepto_Sueldos::query()->orderBy('id')->chunkById(100, function ($chunk) use ($porCodigo, $rangos, $dryRun, &$out) {
            foreach ($chunk as $concepto) {
                $codigo = (int) $concepto->codigo;
                $row = $porCodigo[$codigo] ?? null;
                if ($row === null) {
                    continue;
                }

                $habTipo = (int) ($row->hab_tipo ?? 1);
                $habVa = $row->hab_va_recibo ?? 0;
                $esRedondeo = ConceptoAjusteRedondeoSupport::esDesdeAnita($row)
                    || ConceptoAjusteRedondeoSupport::esConcepto($concepto);
                $tipoNuevo = ConceptoAnitaMapeo::tipo($codigo, $habTipo, $habVa, $rangos, $esRedondeo);
                $vaNuevo = $esRedondeo
                    ? true
                    : ConceptoAnitaMapeo::vaRecibo($habVa);
                $rubro = $tipoNuevo === 'contribucion'
                    ? RubroCostoLaboral::inferirDesdeDescripcion((string) ($row->hab_desc ?? $concepto->descripcion))
                    : null;
                $sumaA = ConceptoAnitaMapeo::sumaA($tipoNuevo);

                $dirty = false;
                $tipoAnterior = (string) $concepto->tipo;
                if ($tipoAnterior !== $tipoNuevo) {
                    if ($tipoNuevo === 'contribucion') {
                        $out['a_contribucion']++;
                    }
                    if ($tipoNuevo === 'informativo' && $tipoAnterior !== 'informativo') {
                        $out['a_informativo']++;
                    }
                    if ($tipoNuevo === 'retencion') {
                        $out['a_retencion']++;
                    }
                    if ($tipoNuevo === 'asignacion') {
                        $out['a_asignacion']++;
                    }
                    $concepto->tipo = $tipoNuevo;
                    $dirty = true;
                }
                if ((bool) $concepto->va_recibo !== $vaNuevo) {
                    $concepto->va_recibo = $vaNuevo;
                    $out['va_recibo_corregidos']++;
                    $dirty = true;
                }
                if (($concepto->suma_a ?? null) !== $sumaA) {
                    $concepto->suma_a = $sumaA;
                    $dirty = true;
                }
                if (($concepto->rubro_costo_laboral ?? null) !== $rubro) {
                    $concepto->rubro_costo_laboral = $rubro;
                    $dirty = true;
                }
                if (ConceptoAnitaMapeo::sincronizarMaestroAjusteRedondeo($concepto, $esRedondeo)) {
                    $dirty = true;
                }

                $unidadNueva = null;
                if (blank($concepto->unidad_medida)) {
                    $unidadNueva = ReciboBaseCalculoSupport::inferirUnidad(
                        (string) ($row->hab_desc ?? $concepto->descripcion),
                        $concepto->factor !== null ? (float) $concepto->factor : null,
                        $tipoNuevo
                    );
                    if ($unidadNueva !== null) {
                        $concepto->unidad_medida = $unidadNueva;
                        $out['unidad_medida_asignadas']++;
                        $dirty = true;
                    }
                }

                if ($dirty) {
                    $out['cambios'][] = [
                        'codigo' => $codigo,
                        'descripcion' => (string) $concepto->descripcion,
                        'tipo_antes' => $tipoAnterior,
                        'tipo_despues' => $tipoNuevo,
                        'va_recibo' => $vaNuevo,
                    ];
                    if (! $dryRun) {
                        $concepto->save();
                    }
                    $out['actualizados']++;
                }
            }
        });

        return $out;
    }

    /**
     * Mapa código → tipo propuesto, para dry-run de recibos sin persistir.
     *
     * @return array<int, string>
     */
    public function mapaTiposPropuestos(): array
    {
        $mapa = [];
        foreach (Concepto_Sueldos::query()->get(['codigo', 'tipo']) as $c) {
            $mapa[(int) $c->codigo] = (string) $c->tipo;
        }

        $preview = $this->reclasificarDesdeAnita(true);
        foreach ($preview['cambios'] as $cambio) {
            $mapa[(int) $cambio['codigo']] = (string) $cambio['tipo_despues'];
        }

        return $mapa;
    }

    /**
     * Precarga unidad_medida LSD en conceptos que aún no la tienen.
     *
     * @return array{asignadas: int, revisados: int}
     */
    public function precargarUnidadesMedida(): array
    {
        $out = ['asignadas' => 0, 'revisados' => 0];
        Concepto_Sueldos::query()
            ->where(function ($q) {
                $q->whereNull('unidad_medida')->orWhere('unidad_medida', '');
            })
            ->orderBy('id')
            ->chunkById(100, function ($chunk) use (&$out) {
                foreach ($chunk as $c) {
                    $out['revisados']++;
                    $u = ReciboBaseCalculoSupport::inferirUnidad(
                        (string) $c->descripcion,
                        $c->factor !== null ? (float) $c->factor : null,
                        (string) $c->tipo
                    );
                    if ($u === null) {
                        continue;
                    }
                    $c->unidad_medida = $u;
                    $c->save();
                    $out['asignadas']++;
                }
            });

        return $out;
    }
}
