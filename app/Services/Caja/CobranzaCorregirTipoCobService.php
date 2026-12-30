<?php

namespace App\Services\Caja;

use App\ApiAnita;
use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Cobranza;
use App\Models\Caja\Tipotransaccion_Caja;
use App\Models\Contable\Asiento;
use App\Support\Caja\CobranzaAnitaNumeracionSupport;
use App\Support\Caja\CobranzaListadoSupport;
use App\Support\Caja\CobranzaNumeracionTransaccion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Pasa a COB cobranzas de facturas que se grabaron con otro tipo porque COB no existía.
 *
 * - COA: toma número nuevo de la serie COB y se retipifica también en Anita (ahí figura como COA).
 * - ING: en Anita ya figura como COB con el mismo número; solo cambia el ERP.
 *
 * No toca importes, fechas, cuentas ni saldos.
 */
class CobranzaCorregirTipoCobService
{
    private const LETRA = 'X';

    private const SUCURSAL = 0;

    /** Ancho de tesv_desc_mov / ctav_desc_mov. */
    private const LARGO_DESCRIPCION_ANITA = 30;

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    public function planificar(array $ids): array
    {
        $cobId = $this->tipoId(CobranzaListadoSupport::ABREV_COBRANZA);
        $siguiente = [];
        $planes = [];

        foreach ($ids as $id) {
            $cobranza = Cobranza::query()->findOrFail($id);
            $abreviatura = $this->abreviatura((int) $cobranza->tipotransaccion_caja_id);
            $this->validar($cobranza, $abreviatura);

            $numeroViejo = (int) $cobranza->numerotransaccion;
            $renumera = $abreviatura === CobranzaListadoSupport::ABREV_ANTICIPO;
            $numeroNuevo = $numeroViejo;
            if ($renumera) {
                $empresaId = (int) $cobranza->empresa_id;
                $siguiente[$empresaId] ??= $this->maximoCob($empresaId, $cobId);
                $numeroNuevo = ++$siguiente[$empresaId];
            }

            $planes[] = $this->armarPlan($cobranza, $abreviatura, $numeroViejo, $numeroNuevo, $renumera);
        }

        return $planes;
    }

    /**
     * @param  list<int>  $ids
     * @return array{planes: list<array<string, mixed>>, backup: string}
     */
    public function ejecutar(array $ids): array
    {
        $cobId = $this->tipoId(CobranzaListadoSupport::ABREV_COBRANZA);
        if ($cobId <= 0) {
            throw new RuntimeException('No existe el tipo COB. Corra antes la migración que lo crea.');
        }

        $empresas = Cobranza::query()->whereIn('id', $ids)->distinct()->pluck('empresa_id');
        if ($empresas->count() !== 1) {
            throw new RuntimeException('Las cobranzas tienen que ser de una sola empresa.');
        }

        return CobranzaNumeracionTransaccion::conExclusividad((int) $empresas->first(), $cobId, function () use ($ids, $cobId): array {
            $planes = $this->planificar($ids);
            foreach ($planes as $plan) {
                $this->assertPlanAplicable($plan);
            }
            $backup = $this->guardarBackup($planes);

            foreach ($planes as $plan) {
                $this->aplicar($plan, $cobId);
            }

            return ['planes' => $planes, 'backup' => $backup];
        });
    }

    private function validar(Cobranza $cobranza, string $abreviatura): void
    {
        $quien = 'Cobranza '.$cobranza->id.': ';
        if (! in_array($abreviatura, [CobranzaListadoSupport::ABREV_ANTICIPO, 'ING'], true)) {
            throw new RuntimeException($quien.'es de tipo '.$abreviatura.'; solo se corrigen COA e ING.');
        }
        if ((int) $cobranza->venta_id > 0) {
            throw new RuntimeException($quien.'viene de un punto de venta, no se toca.');
        }
        if ((string) $cobranza->estado !== 'CONFIRMADA') {
            throw new RuntimeException($quien.'está '.$cobranza->estado.', no confirmada.');
        }
        $conFacturas = DB::table('cobranza_comprobante')
            ->where('cobranza_id', $cobranza->id)
            ->where('montoaplicado', '!=', 0)
            ->exists();
        if (! $conFacturas) {
            throw new RuntimeException($quien.'no tiene facturas aplicadas; es un anticipo y queda como está.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function armarPlan(Cobranza $cobranza, string $abreviatura, int $viejo, int $nuevo, bool $renumera): array
    {
        $detalleViejo = (string) $cobranza->detalle;
        $detalleNuevo = $renumera
            ? (string) preg_replace('/COA Nro\. '.$viejo.'(?!\d)/', 'Cobranza Nro. '.$nuevo, $detalleViejo)
            : $detalleViejo;

        $movimientos = Caja_Movimiento::query()->where('cobranza_id', $cobranza->id)->get(['id', 'detalle']);
        $asientos = Asiento::query()->where('cobranza_id', $cobranza->id)->get(['id', 'numeroasiento']);
        $aplicaciones = DB::table('cliente_cuentacorriente_aplicacion')
            ->where('cobranza_id', $cobranza->id)
            ->where('comprobanteaplicado', $abreviatura.' '.$viejo)
            ->pluck('id')
            ->all();

        return [
            'cobranza_id' => (int) $cobranza->id,
            'empresa_id' => (int) $cobranza->empresa_id,
            'cliente' => trim((string) ($cobranza->clientes->nombre ?? $cobranza->cliente_id)),
            'fecha' => substr((string) $cobranza->fecha, 0, 10),
            'monto' => (float) $cobranza->monto,
            'tipo_viejo' => $abreviatura,
            'numero_viejo' => $viejo,
            'numero_nuevo' => $nuevo,
            'renumera' => $renumera,
            'detalle_viejo' => $detalleViejo,
            'detalle_nuevo' => $detalleNuevo,
            'caja_movimiento_ids' => $movimientos->pluck('id')->all(),
            'asiento_ids' => $renumera ? $asientos->pluck('id')->all() : [],
            'aplicacion_ids' => $aplicaciones,
            'anita' => $renumera
                ? $this->pasosAnita($viejo, $nuevo, $detalleViejo, $detalleNuevo, (int) $cobranza->empresa_id, $asientos->pluck('numeroasiento')->all())
                : [],
        ];
    }

    /**
     * Cada paso trae el UPDATE y su inverso, para deshacer si uno posterior falla.
     *
     * @param  list<int|string>  $numerosAsiento
     * @return list<array<string, mixed>>
     */
    private function pasosAnita(int $viejo, int $nuevo, string $detalleViejo, string $detalleNuevo, int $empresaId, array $numerosAsiento): array
    {
        $tipoViejo = CobranzaListadoSupport::ABREV_ANTICIPO;
        $tipoNuevo = CobranzaListadoSupport::ABREV_COBRANZA;
        $cortoViejo = $this->descripcionAnita($detalleViejo);
        $cortoNuevo = $this->descripcionAnita($detalleNuevo);

        $clave = static fn (string $tipo, string $letra, string $sucursal, string $nro, string $valorTipo, int $valorNro): string => sprintf(
            " WHERE %s = '%s' AND %s = '%s' AND %s = %d AND %s = %d ",
            $tipo, $valorTipo, $letra, self::LETRA, $sucursal, self::SUCURSAL, $nro, $valorNro
        );
        $paso = static function (string $sistema, string $tabla, array $cols, array $extraViejo = [], array $extraNuevo = []) use ($clave, $tipoViejo, $tipoNuevo, $viejo, $nuevo): array {
            [$tipo, $letra, $sucursal, $nro] = $cols;
            $set = static function (string $valorTipo, int $valorNro, array $extra) use ($tipo, $nro): array {
                return [$tipo => $valorTipo, $nro => (string) $valorNro] + $extra;
            };

            return [
                'sistema' => $sistema,
                'tabla' => $tabla,
                'campos' => implode(',', array_merge($cols, array_keys($extraViejo))),
                'where' => $clave($tipo, $letra, $sucursal, $nro, $tipoViejo, $viejo),
                'set' => $set($tipoNuevo, $nuevo, $extraNuevo),
                'where_inverso' => $clave($tipo, $letra, $sucursal, $nro, $tipoNuevo, $nuevo),
                'set_inverso' => $set($tipoViejo, $viejo, $extraViejo),
                'destino_debe_estar_vacio' => true,
            ];
        };

        $pasos = [
            $paso('che_ban', 'pago', ['pag_tipo', 'pag_letra', 'pag_sucursal', 'pag_rec'],
                ['pag_leyenda' => $detalleViejo], ['pag_leyenda' => $detalleNuevo]),
            $paso('che_ban', 'auxpag', ['axp_tipo', 'axp_letra_cob', 'axp_sucursal_cob', 'axp_rec']),
            $paso('che_ban', 'tesmov', ['tesv_tipo', 'tesv_letra', 'tesv_sucursal', 'tesv_nro'],
                ['tesv_desc_mov' => $cortoViejo], ['tesv_desc_mov' => $cortoNuevo]),
            $paso('ventas', 'climov', ['cliv_tipo', 'cliv_letra', 'cliv_sucursal', 'cliv_nro']),
            $paso('ventas', 'aplmov', ['aplv_tipo_cob', 'aplv_letra_cob', 'aplv_sucursal_cob', 'aplv_nro_cob'],
                ['aplv_ref_tipo' => $tipoViejo, 'aplv_ref_nro' => (string) $viejo],
                ['aplv_ref_tipo' => $tipoNuevo, 'aplv_ref_nro' => (string) $nuevo]),
        ];

        foreach ($numerosAsiento as $numeroAsiento) {
            $where = ' WHERE ctav_nro_asiento = '.(int) $numeroAsiento.' AND ctav_empresa = '.$empresaId.' ';
            $pasos[] = [
                'sistema' => 'contab',
                'tabla' => 'ctamov',
                'campos' => 'ctav_nro_asiento,ctav_nro_linea,ctav_desc_mov',
                'where' => $where,
                'set' => ['ctav_desc_mov' => $cortoNuevo],
                'where_inverso' => $where,
                'set_inverso' => ['ctav_desc_mov' => $cortoViejo],
                'destino_debe_estar_vacio' => false,
            ];
        }

        foreach ($pasos as $i => $datos) {
            $pasos[$i]['filas_antes'] = $this->leerAnita($datos['sistema'], $datos['tabla'], $datos['campos'], $datos['where']);
        }

        return $pasos;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function assertPlanAplicable(array $plan): void
    {
        $quien = 'Cobranza '.$plan['cobranza_id'].': ';
        if (count($plan['caja_movimiento_ids']) !== 1) {
            throw new RuntimeException($quien.'se esperaba un solo movimiento de caja y hay '.count($plan['caja_movimiento_ids']).'.');
        }

        foreach ($plan['anita'] as $paso) {
            $filas = count($paso['filas_antes']);
            if ($filas < 1 || $filas > 5) {
                throw new RuntimeException($quien.$paso['tabla'].' tiene '.$filas.' filas en Anita; se esperaban entre 1 y 5.');
            }
            if ($paso['destino_debe_estar_vacio']
                && $this->leerAnita($paso['sistema'], $paso['tabla'], $paso['campos'], $paso['where_inverso']) !== []) {
                throw new RuntimeException($quien.'el número COB '.$plan['numero_nuevo'].' ya está usado en '.$paso['tabla'].' de Anita.');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function aplicar(array $plan, int $cobId): void
    {
        $hechos = [];
        DB::beginTransaction();
        try {
            $this->aplicarErp($plan, $cobId);

            foreach ($plan['anita'] as $paso) {
                // Se anota antes: si la respuesta se pierde pero el UPDATE corrió, el inverso igual lo deshace.
                $hechos[] = $paso;
                $this->escribirAnita($paso['sistema'], $paso['tabla'], $paso['set'], $paso['where'], count($paso['filas_antes']));
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $pendientes = $this->deshacerAnita(array_reverse($hechos));
            throw new RuntimeException(
                'Cobranza '.$plan['cobranza_id'].' sin cambios en el ERP: '.$e->getMessage()
                .($pendientes === [] ? '' : ' ATENCIÓN, revisar en Anita: '.implode(' | ', $pendientes)),
                0,
                $e
            );
        }
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function aplicarErp(array $plan, int $cobId): void
    {
        $cabecera = [
            'tipotransaccion_caja_id' => $cobId,
            'numerotransaccion' => (string) $plan['numero_nuevo'],
            'detalle' => $plan['detalle_nuevo'],
            'updated_at' => now(),
        ];
        // Sin eventos: los modelos de caja y asiento replican en Anita y acá Anita va aparte.
        DB::table('cobranza')->where('id', $plan['cobranza_id'])->update($cabecera);
        DB::table('caja_movimiento')->whereIn('id', $plan['caja_movimiento_ids'])->update($cabecera);

        if ($plan['aplicacion_ids'] !== []) {
            DB::table('cliente_cuentacorriente_aplicacion')->whereIn('id', $plan['aplicacion_ids'])->update([
                'comprobanteaplicado' => CobranzaListadoSupport::ABREV_COBRANZA.' '.$plan['numero_nuevo'],
                'updated_at' => now(),
            ]);
        }

        if ($plan['asiento_ids'] !== []) {
            DB::table('asiento')->whereIn('id', $plan['asiento_ids'])
                ->where('observacion', $plan['detalle_viejo'])
                ->update(['observacion' => $plan['detalle_nuevo'], 'updated_at' => now()]);
            DB::table('asiento_movimiento')->whereIn('asiento_id', $plan['asiento_ids'])
                ->where('observacion', $plan['detalle_viejo'])
                ->update(['observacion' => $plan['detalle_nuevo'], 'updated_at' => now()]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $hechos
     * @return list<string> Tablas que no se pudieron volver atrás
     */
    private function deshacerAnita(array $hechos): array
    {
        $pendientes = [];
        foreach ($hechos as $paso) {
            try {
                $aRevertir = $this->leerAnita($paso['sistema'], $paso['tabla'], $paso['campos'], $paso['where_inverso']);
                if ($aRevertir !== []) {
                    $this->escribirAnita($paso['sistema'], $paso['tabla'], $paso['set_inverso'], $paso['where_inverso'], count($aRevertir));
                }
            } catch (Throwable $e) {
                $pendientes[] = $paso['tabla'].$paso['where_inverso'].'('.$e->getMessage().')';
            }
        }

        return $pendientes;
    }

    /**
     * @param  array<string, string>  $set
     */
    private function escribirAnita(string $sistema, string $tabla, array $set, string $where, int $filasEsperadas): void
    {
        $valores = [];
        foreach ($set as $campo => $valor) {
            $valores[] = $campo." = '".str_replace("'", "''", $valor)."'";
        }

        $respuesta = (new ApiAnita())->apiCallEscritura([
            'acc' => 'update',
            'sistema' => $sistema,
            'tabla' => $tabla,
            'valores' => ' '.implode(', ', $valores).' ',
            'whereArmado' => $where,
        ], $tabla.' corregir tipo COB', 'anita_bridge.fallo', true);

        $filas = ApiAnita::extraerFilasAfectadas($respuesta);
        if ($filas !== $filasEsperadas) {
            throw new RuntimeException($tabla.': se esperaban '.$filasEsperadas.' filas y Anita informó '.$filas.'.');
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function leerAnita(string $sistema, string $tabla, string $campos, string $where): array
    {
        $respuesta = (new ApiAnita())->apiCall([
            'acc' => 'list',
            'sistema' => $sistema,
            'tabla' => $tabla,
            'campos' => $campos,
            'whereArmado' => $where,
        ]);
        $lista = ApiAnita::parsearRespuestaLista(is_string($respuesta) ? $respuesta : (string) json_encode($respuesta));
        if ($lista['error_lectura'] !== null) {
            throw new RuntimeException('No se pudo leer '.$tabla.' en Anita: '.$lista['error_lectura']);
        }

        return array_map(static fn ($fila) => (array) $fila, $lista['filas']);
    }

    /**
     * @param  list<array<string, mixed>>  $planes
     */
    private function guardarBackup(array $planes): string
    {
        $ids = array_column($planes, 'cobranza_id');
        $asientos = array_merge([], ...array_column($planes, 'asiento_ids'));
        $contenido = [
            'generado' => now()->toDateTimeString(),
            'cobranza' => DB::table('cobranza')->whereIn('id', $ids)->get(),
            'caja_movimiento' => DB::table('caja_movimiento')->whereIn('cobranza_id', $ids)->get(),
            'cliente_cuentacorriente_aplicacion' => DB::table('cliente_cuentacorriente_aplicacion')->whereIn('cobranza_id', $ids)->get(),
            'asiento' => DB::table('asiento')->whereIn('id', $asientos)->get(),
            'asiento_movimiento' => DB::table('asiento_movimiento')->whereIn('asiento_id', $asientos)->get(),
            'planes' => $planes,
        ];

        $ruta = storage_path('app/backups/cobranzas_a_cob_'.now()->format('Ymd_His').'.json');
        File::ensureDirectoryExists(dirname($ruta));
        if (File::put($ruta, (string) json_encode($contenido, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('No se pudo grabar el backup; no se cambió nada.');
        }

        return $ruta;
    }

    private function maximoCob(int $empresaId, int $cobId): int
    {
        $erp = $cobId > 0 ? CobranzaNumeracionTransaccion::maximoNumerotransaccionSecuencial($empresaId, $cobId) : 0;
        $anita = CobranzaAnitaNumeracionSupport::maximoPagRec(CobranzaListadoSupport::ABREV_COBRANZA);
        if ($anita <= 0) {
            throw new RuntimeException('Anita no devolvió el último número de COB; no se puede numerar.');
        }

        return max($erp, $anita);
    }

    private function descripcionAnita(string $detalle): string
    {
        return rtrim(mb_substr($detalle, 0, self::LARGO_DESCRIPCION_ANITA));
    }

    private function tipoId(string $abreviatura): int
    {
        return (int) (Tipotransaccion_Caja::query()
            ->whereRaw('UPPER(TRIM(abreviatura)) = ?', [$abreviatura])
            ->value('id') ?? 0);
    }

    private function abreviatura(int $tipoId): string
    {
        return strtoupper(trim((string) Tipotransaccion_Caja::query()->whereKey($tipoId)->value('abreviatura')));
    }
}
