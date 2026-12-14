<?php

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Models\Caja\TesoreriaCrownJornada;
use App\Support\Caja\TesoreriaCrownAcceso;
use App\Support\Caja\TesoreriaCrownAnexo2Calculo;
use App\Support\Caja\TesoreriaCrownAnexo3AuditoriaSupport;
use App\Support\Caja\TesoreriaCrownAnexo7Calculo;
use App\Support\Caja\TesoreriaCrownAnexo8Calculo;
use App\Support\Caja\TesoreriaCrownAnexoListadoFilasSupport;
use App\Support\Caja\TesoreriaCrownAnexoRangoSupport;
use App\Support\Caja\TesoreriaCrownListadoDocumento;
use App\Support\Caja\TesoreriaCrownResumenCajeroCalculo;
use App\Support\Caja\TesoreriaCrownSalaSupport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Export Pdf/Excel/Csv de anexos II, III, VII, VIII y resumen de cajeros.
 * La pantalla vive en la jornada (paneles); el permiso es el de anexo.
 */
class TesoreriaCrownAnexoController extends Controller
{
    public function listarAnexo2(Request $request, $formato = null)
    {
        return $this->exportar($request, $formato, 'anexo2', function (TesoreriaCrownJornada $jornada) use ($request) {
            $grupo = TesoreriaCrownAnexo2Calculo::resolverGrupoPermitido($request->query('grupo_anexo2'));
            if ($grupo === null) {
                abort(403, 'No tenés permiso para exportar ese grupo del anexo II.');
            }
            $armado = TesoreriaCrownAnexo2Calculo::deJornada($jornada, $grupo);
            $etiqueta = TesoreriaCrownAnexo2Calculo::GRUPOS[$grupo] ?? $grupo;
            $vacioMesas = array_fill(0, 21, '');
            $filas = [];
            foreach ($armado['secciones'] as $seccion) {
                $filas[] = array_replace($vacioMesas, [0 => $seccion['titulo']]);
                if (($seccion['tipo'] ?? '') === 'mesas') {
                    foreach ($seccion['filas'] as $fila) {
                        $filas[] = [
                            $fila['juego'],
                            $fila['mesa'],
                            (float) ($fila['banca_tipo'] ?? 0),
                            (float) $fila['creditos'],
                            (float) $fila['reposiciones'],
                            (float) $fila['estado_final'],
                            (float) $fila['drop'],
                            (float) $fila['pagos_manuales'],
                            (float) $fila['recomp_banca'],
                            (float) $fila['caja_empleado'],
                            (float) $fila['resultado'],
                            $fila['pct_mesa'] === null ? '' : (float) $fila['pct_mesa'],
                            $fila['pct_prop'] === null ? '' : (float) $fila['pct_prop'],
                            (float) ($fila['acum_estado_final'] ?? 0),
                            (float) ($fila['acum_drop'] ?? 0),
                            (float) ($fila['acum_pagos_manuales'] ?? 0),
                            (float) ($fila['acum_recomp_banca'] ?? 0),
                            (float) ($fila['acum_caja_empleado'] ?? 0),
                            (float) ($fila['acum_resultado'] ?? 0),
                            ($fila['acum_pct_mesa'] ?? null) === null ? '' : (float) $fila['acum_pct_mesa'],
                            ($fila['acum_pct_prop'] ?? null) === null ? '' : (float) $fila['acum_pct_prop'],
                        ];
                    }
                } elseif (($seccion['tipo'] ?? '') === 'maquinas') {
                    foreach ($seccion['filas'] as $fila) {
                        $filas[] = array_replace($vacioMesas, [
                            0 => $fila['concepto'],
                            3 => (float) $fila['diario'],
                        ]);
                    }
                } elseif (($seccion['tipo'] ?? '') === 'gastronomia') {
                    foreach ($seccion['filas'] as $fila) {
                        $filas[] = array_replace($vacioMesas, [
                            0 => (string) ($fila['etiqueta'] ?? ''),
                            3 => (float) ($fila['ventas_z'] ?? 0),
                            4 => (float) ($fila['rendiciones'] ?? 0),
                            5 => (float) ($fila['anulados'] ?? 0),
                            6 => (float) ($fila['invitaciones'] ?? 0),
                            7 => (float) ($fila['tarjetas'] ?? 0),
                            13 => (float) ($fila['acum_ventas_z'] ?? 0),
                            14 => (float) ($fila['acum_rendiciones'] ?? 0),
                            15 => (float) ($fila['acum_anulados'] ?? 0),
                            16 => (float) ($fila['acum_invitaciones'] ?? 0),
                            17 => (float) ($fila['acum_tarjetas'] ?? 0),
                        ]);
                    }
                }
                $filas[] = $vacioMesas;
            }

            return [
                'titulo' => 'Anexo II '.$jornada->fecha->format('d/m/Y'),
                'subtitulo' => 'l-resmesa.c · grupo '.$etiqueta.' · acumulado desde 1º del mes',
                'archivo' => 'anexo2_'.$grupo.'_'.$jornada->fecha->format('Ymd'),
                'titulo_corto' => 'Anexo II',
                'columnas' => [
                    ['label' => 'Juego', 'ancho' => 18, 'wrap' => true],
                    ['label' => 'Mesa', 'ancho' => 8],
                    ['label' => 'Banca tipo', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Créditos', 'ancho' => 11, 'numero' => true],
                    ['label' => 'Reposiciones', 'ancho' => 11, 'numero' => true],
                    ['label' => 'Estado final', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Drop', 'ancho' => 11, 'numero' => true],
                    ['label' => 'Pagos man.', 'ancho' => 11, 'numero' => true],
                    ['label' => 'Recomp. banca', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Caja empl.', 'ancho' => 11, 'numero' => true],
                    ['label' => 'Resultado', 'ancho' => 11, 'numero' => true],
                    ['label' => '% Mesa', 'ancho' => 9, 'numero' => true],
                    ['label' => '% Prop.', 'ancho' => 9, 'numero' => true],
                    ['label' => 'Acum. estado final', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Acum. drop', 'ancho' => 11, 'numero' => true],
                    ['label' => 'Acum. pagos', 'ancho' => 11, 'numero' => true],
                    ['label' => 'Acum. recomp.', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Acum. caja', 'ancho' => 11, 'numero' => true],
                    ['label' => 'Acum. resultado', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Acum. % mesa', 'ancho' => 10, 'numero' => true],
                    ['label' => 'Acum. % prop.', 'ancho' => 10, 'numero' => true],
                ],
                'filas' => $filas,
                'queryparams' => ['grupo_anexo2' => $grupo],
            ];
        });
    }

    public function listarRescajero(Request $request, $formato = null)
    {
        return $this->exportar($request, $formato, 'rescajero', function (TesoreriaCrownJornada $jornada) {
            $armado = TesoreriaCrownResumenCajeroCalculo::deJornada($jornada);
            $filas = [];
            foreach ($armado['grupos'] as $grupo) {
                $filas[] = [$grupo['titulo'], '', '', '', '', '', '', '', '', '', '', ''];
                foreach ($grupo['filas'] as $fila) {
                    $filas[] = [
                        $fila['caja'],
                        $fila['cajero'],
                        (float) $fila['egresos'],
                        (float) $fila['ingresos'],
                        (float) $fila['fichas_casino'],
                        (float) $fila['pago_cashless'],
                        (float) $fila['vta_cashless'],
                        (float) $fila['pago_voucher'],
                        (float) $fila['venta_voucher'],
                        (float) $fila['online'],
                        (float) $fila['resultado'],
                        (float) $fila['diferencia'],
                    ];
                }
                $t = $grupo['totales'];
                $filas[] = [
                    'Total '.$grupo['titulo'], '',
                    (float) $t['egresos'], (float) $t['ingresos'], (float) $t['fichas_casino'],
                    (float) $t['pago_cashless'], (float) $t['vta_cashless'],
                    (float) $t['pago_voucher'], (float) $t['venta_voucher'],
                    (float) $t['online'], (float) $t['resultado'], (float) $t['diferencia'],
                ];
            }
            if ($armado['grupos'] !== []) {
                $t = $armado['totales'];
                $filas[] = [
                    'Total general', '',
                    (float) $t['egresos'], (float) $t['ingresos'], (float) $t['fichas_casino'],
                    (float) $t['pago_cashless'], (float) $t['vta_cashless'],
                    (float) $t['pago_voucher'], (float) $t['venta_voucher'],
                    (float) $t['online'], (float) $t['resultado'], (float) $t['diferencia'],
                ];
            }

            return [
                'titulo' => 'Resumen de cajeros '.$jornada->fecha->format('d/m/Y'),
                'subtitulo' => 'l-rescajero.c · por tipo de caja',
                'archivo' => 'rescajero_'.$jornada->fecha->format('Ymd'),
                'titulo_corto' => 'Res. cajeros',
                'columnas' => [
                    ['label' => 'Caja', 'ancho' => 18, 'wrap' => true],
                    ['label' => 'Cajero', 'ancho' => 28, 'wrap' => true],
                    ['label' => 'Egresos', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Ingresos', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Fichas', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Pago cashless', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Vta. cashless', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Pago voucher', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Venta voucher', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Online', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Resultado', 'ancho' => 12, 'numero' => true],
                    ['label' => 'Dif. cajero', 'ancho' => 12, 'numero' => true],
                ],
                'filas' => $filas,
            ];
        });
    }

    public function listarAnexo3(Request $request, $formato = null)
    {
        $desdeMenuRango = (string) $request->input('origen') === 'menu'
            && TesoreriaCrownAnexoRangoSupport::tieneRangoEnRequest($request);

        if ($desdeMenuRango) {
            return $this->listarAnexo3PorRangoMenu($request, $formato);
        }

        return $this->exportar($request, $formato, 'anexo3', function (TesoreriaCrownJornada $jornada) {
            $armado = TesoreriaCrownResumenCajeroCalculo::deJornada($jornada);

            return [
                'titulo' => 'Anexo III '.$jornada->fecha->format('d/m/Y'),
                'subtitulo' => 'Cajeros ampliado · l-anexo3new.c',
                'archivo' => 'anexo3_'.$jornada->fecha->format('Ymd'),
                'titulo_corto' => 'Anexo III',
                'columnas' => TesoreriaCrownAnexoListadoFilasSupport::columnasAnexo3(),
                'filas' => TesoreriaCrownAnexoListadoFilasSupport::anexo3($armado),
            ];
        });
    }

    /**
     * Export Anexo III por rango: solo menú Anexos (origen=menu). El escritorio sigue con un día.
     */
    private function listarAnexo3PorRangoMenu(Request $request, $formato)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-anexo');

        $fechas = TesoreriaCrownAnexoRangoSupport::resolverFechas($request);
        $sala = TesoreriaCrownSalaSupport::pedida($request, TesoreriaCrownSalaSupport::salas());
        $volver = TesoreriaCrownAnexoRangoSupport::paraQueryString(
            $sala ? (int) $sala->id : null,
            $fechas['fecha_desde'],
            $fechas['fecha_hasta'],
            [
                'panel' => 'anexo3',
                'consultar' => 1,
            ]
        );

        if ($formato === null || $formato === '' || $sala === null || $fechas['fecha_desde'] === null || $fechas['fecha_hasta'] === null) {
            return redirect()->route('tesoreria_crown_anexo1', $volver);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $jornadas = TesoreriaCrownAnexoRangoSupport::jornadasEnRango(
            (int) $sala->id,
            $fechas['fecha_desde'],
            $fechas['fecha_hasta']
        );
        if ($jornadas->isEmpty()) {
            return redirect()->route('tesoreria_crown_anexo1', $volver)
                ->with('mensaje-error', 'No hay jornadas en el rango para exportar el Anexo III.');
        }

        $filas = [];
        $varios = $jornadas->count() > 1;
        foreach ($jornadas as $jornada) {
            if ($varios) {
                $filas[] = TesoreriaCrownAnexoListadoFilasSupport::corteDiaAnexo3(
                    '—— '.$jornada->fecha->format('d/m/Y').' ——'
                );
            }
            $armado = TesoreriaCrownResumenCajeroCalculo::deJornada($jornada);
            foreach (TesoreriaCrownAnexoListadoFilasSupport::anexo3($armado) as $fila) {
                $filas[] = $fila;
            }
            if ($varios) {
                $filas[] = TesoreriaCrownAnexoListadoFilasSupport::corteDiaAnexo3('');
            }
        }

        $primera = $jornadas->first();
        $ultima = $jornadas->last();
        $archivo = $varios
            ? 'anexo3_'.$primera->fecha->format('Ymd').'_'.$ultima->fecha->format('Ymd')
            : 'anexo3_'.$primera->fecha->format('Ymd');

        $payload = [
            'titulo' => $varios
                ? 'Anexo III '.$primera->fecha->format('d/m/Y').' al '.$ultima->fecha->format('d/m/Y')
                : 'Anexo III '.$primera->fecha->format('d/m/Y'),
            'subtitulo' => TesoreriaCrownAnexoRangoSupport::subtituloRango(
                $fechas['fecha_desde'],
                $fechas['fecha_hasta'],
                $jornadas->count()
            ).' · Cajeros ampliado · l-anexo3new.c',
            'archivo' => $archivo,
            'titulo_corto' => 'Anexo III',
            'columnas' => TesoreriaCrownAnexoListadoFilasSupport::columnasAnexo3(),
            'filas' => $filas,
            'coleccion' => collect([(object) ['nombreempresa' => (string) ($primera->empresa->nombre ?? '')]]),
        ];

        $respuesta = TesoreriaCrownListadoDocumento::responder((string) $formato, $payload);
        if ($respuesta) {
            return $respuesta;
        }

        return redirect()->route('tesoreria_crown_anexo1', $volver);
    }

    public function listarAnexo7(Request $request, $formato = null)
    {
        return $this->exportar($request, $formato, 'anexo7', function (TesoreriaCrownJornada $jornada) {
            $armado = TesoreriaCrownAnexo7Calculo::deJornada($jornada);
            $filas = [];
            foreach ($armado['filas'] as $fila) {
                $filas[] = [
                    $fila['caja'],
                    $fila['cajero'],
                    $fila['legajo'] ?: '',
                    $fila['concepto'],
                    (float) $fila['fallos'],
                    (float) $fila['anticipos'],
                    (float) $fila['excedentes'],
                ];
            }
            if ($armado['filas'] !== []) {
                $t = $armado['totales'];
                $filas[] = [
                    'Total', '', '', '',
                    (float) $t['fallos'], (float) $t['anticipos'], (float) $t['excedentes'],
                ];
            }

            return [
                'titulo' => 'Anexo VII '.$jornada->fecha->format('d/m/Y'),
                'subtitulo' => 'Fallos y excedentes · l-anexo7.c',
                'archivo' => 'anexo7_'.$jornada->fecha->format('Ymd'),
                'titulo_corto' => 'Anexo VII',
                'columnas' => [
                    ['label' => 'Caja', 'ancho' => 12],
                    ['label' => 'Cajero', 'ancho' => 28, 'wrap' => true],
                    ['label' => 'Legajo', 'ancho' => 10],
                    ['label' => 'Concepto', 'ancho' => 22, 'wrap' => true],
                    ['label' => 'Fallos', 'ancho' => 14, 'numero' => true],
                    ['label' => 'Anticipos', 'ancho' => 14, 'numero' => true],
                    ['label' => 'Excedentes', 'ancho' => 14, 'numero' => true],
                ],
                'filas' => $filas,
            ];
        });
    }

    public function listarAnexo8(Request $request, $formato = null)
    {
        $desdeMenuRango = (string) $request->input('origen') === 'menu'
            && TesoreriaCrownAnexoRangoSupport::tieneRangoEnRequest($request);

        if ($desdeMenuRango) {
            return $this->listarAnexo8PorRangoMenu($request, $formato);
        }

        return $this->exportar($request, $formato, 'anexo8', function (TesoreriaCrownJornada $jornada) {
            $armado = TesoreriaCrownAnexo8Calculo::deJornada($jornada);

            return [
                'titulo' => 'Anexo VIII '.$jornada->fecha->format('d/m/Y'),
                'subtitulo' => 'Estado de bóveda · l-estboveda.c',
                'archivo' => 'anexo8_'.$jornada->fecha->format('Ymd'),
                'titulo_corto' => 'Anexo VIII',
                'columnas' => TesoreriaCrownAnexoListadoFilasSupport::columnasAnexo8(),
                'filas' => TesoreriaCrownAnexoListadoFilasSupport::anexo8($armado),
            ];
        });
    }

    /**
     * Export Anexo VIII por rango: solo menú Anexos (origen=menu). El escritorio sigue con un día.
     */
    private function listarAnexo8PorRangoMenu(Request $request, $formato)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-anexo');

        $fechas = TesoreriaCrownAnexoRangoSupport::resolverFechas($request);
        $sala = TesoreriaCrownSalaSupport::pedida($request, TesoreriaCrownSalaSupport::salas());
        $volver = TesoreriaCrownAnexoRangoSupport::paraQueryString(
            $sala ? (int) $sala->id : null,
            $fechas['fecha_desde'],
            $fechas['fecha_hasta'],
            [
                'panel' => 'anexo8',
                'consultar' => 1,
            ]
        );

        if ($formato === null || $formato === '' || $sala === null || $fechas['fecha_desde'] === null || $fechas['fecha_hasta'] === null) {
            return redirect()->route('tesoreria_crown_anexo1', $volver);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $jornadas = TesoreriaCrownAnexoRangoSupport::jornadasEnRango(
            (int) $sala->id,
            $fechas['fecha_desde'],
            $fechas['fecha_hasta']
        );
        if ($jornadas->isEmpty()) {
            return redirect()->route('tesoreria_crown_anexo1', $volver)
                ->with('mensaje-error', 'No hay jornadas en el rango para exportar el Anexo VIII.');
        }

        $filas = [];
        $varios = $jornadas->count() > 1;
        foreach ($jornadas as $jornada) {
            if ($varios) {
                $filas[] = TesoreriaCrownAnexoListadoFilasSupport::corteDiaAnexo8(
                    '—— '.$jornada->fecha->format('d/m/Y').' ——'
                );
            }
            $armado = TesoreriaCrownAnexo8Calculo::deJornada($jornada);
            foreach (TesoreriaCrownAnexoListadoFilasSupport::anexo8($armado) as $fila) {
                $filas[] = $fila;
            }
            if ($varios) {
                $filas[] = TesoreriaCrownAnexoListadoFilasSupport::corteDiaAnexo8('');
            }
        }

        $primera = $jornadas->first();
        $ultima = $jornadas->last();
        $archivo = $varios
            ? 'anexo8_'.$primera->fecha->format('Ymd').'_'.$ultima->fecha->format('Ymd')
            : 'anexo8_'.$primera->fecha->format('Ymd');

        $payload = [
            'titulo' => $varios
                ? 'Anexo VIII '.$primera->fecha->format('d/m/Y').' al '.$ultima->fecha->format('d/m/Y')
                : 'Anexo VIII '.$primera->fecha->format('d/m/Y'),
            'subtitulo' => TesoreriaCrownAnexoRangoSupport::subtituloRango(
                $fechas['fecha_desde'],
                $fechas['fecha_hasta'],
                $jornadas->count()
            ).' · Estado de bóveda · l-estboveda.c',
            'archivo' => $archivo,
            'titulo_corto' => 'Anexo VIII',
            'columnas' => TesoreriaCrownAnexoListadoFilasSupport::columnasAnexo8(),
            'filas' => $filas,
            'coleccion' => collect([(object) ['nombreempresa' => (string) ($primera->empresa->nombre ?? '')]]),
        ];

        $respuesta = TesoreriaCrownListadoDocumento::responder((string) $formato, $payload);
        if ($respuesta) {
            return $respuesta;
        }

        return redirect()->route('tesoreria_crown_anexo1', $volver);
    }

    public function auditoriaAnexo3(Request $request, int $id): JsonResponse
    {
        return $this->responderAuditoriaImporte($request, $id);
    }

    public function auditoriaRescajero(Request $request, int $id): JsonResponse
    {
        return $this->responderAuditoriaImporte($request, $id);
    }

    private function responderAuditoriaImporte(Request $request, int $id): JsonResponse
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-anexo');

        $jornada = $this->jornadaEnAlcance($id);
        $columna = (string) $request->query('columna', '');
        $scope = (string) $request->query('scope', 'fila');
        $asignacionId = $request->query('asignacion_id');
        $cajeroCrownId = $request->query('cajero_crown_id');
        $tipoGrupo = $request->query('tipo');

        $detalle = TesoreriaCrownAnexo3AuditoriaSupport::deRequest(
            $jornada,
            $columna,
            $scope,
            $asignacionId !== null && $asignacionId !== '' ? (int) $asignacionId : null,
            $tipoGrupo !== null && $tipoGrupo !== '' ? (string) $tipoGrupo : null,
            $cajeroCrownId !== null && $cajeroCrownId !== '' ? (int) $cajeroCrownId : null
        );

        return response()->json($detalle);
    }

    /**
     * @param  callable(TesoreriaCrownJornada): array<string, mixed>  $armar
     */
    private function exportar(Request $request, $formato, string $panel, callable $armar)
    {
        TesoreriaCrownAcceso::abortSiNoEsCrown();
        can('listar-tesoreria-crown-anexo');

        $jornada = $this->jornadaEnAlcance((int) $request->input('id'));
        if ($formato === null || $formato === '') {
            return redirect()->route('ver_tesoreria_crown_jornada', [
                'id' => $jornada->id,
                'panel' => $panel,
            ]);
        }

        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $jornada->loadMissing('empresa');
        $payload = $armar($jornada);
        $payload['coleccion'] = collect([(object) ['nombreempresa' => (string) ($jornada->empresa->nombre ?? '')]]);

        $respuesta = TesoreriaCrownListadoDocumento::responder((string) $formato, $payload);
        if ($respuesta) {
            return $respuesta;
        }

        return redirect()->route('ver_tesoreria_crown_jornada', [
            'id' => $jornada->id,
            'panel' => $panel,
        ]);
    }

    private function jornadaEnAlcance(int $id): TesoreriaCrownJornada
    {
        $jornada = TesoreriaCrownJornada::query()->with('empresa')->findOrFail($id);
        TesoreriaCrownSalaSupport::exigida((int) $jornada->sala_id);

        return $jornada;
    }
}
