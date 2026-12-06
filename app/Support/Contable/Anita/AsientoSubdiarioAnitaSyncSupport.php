<?php

declare(strict_types=1);

namespace App\Support\Contable\Anita;

use App\ApiAnita;
use App\Models\Contable\Cuentacontable;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Support\Facades\Log;

/**
 * Cuando el asiento ERP viene de Anita nativo (anita_origen = subdiario|subhist),
 * el mayor lee el detalle ahí — no en ctamov. Al editar el asiento en el ERP
 * (manda ERP) hay que empujar cuentas/importes al subdiario/subhist.
 *
 * {@see \App\Repositories\Contable\AsientoRepository::sincronizarCtamovAnita}
 */
final class AsientoSubdiarioAnitaSyncSupport
{
    /** Campos lectura Crown/Ferli/Bierzo (sin *_empresa: UNLOAD falla). */
    private const CAMPOS_SUB_SIN_EMPRESA = 'subd_sistema,subd_fecha,subd_tipo,subd_letra,subd_sucursal,subd_nro,'
        .'subd_emisor,subd_tipo_mov,subd_cuenta,subd_contrapartida,subd_nro_operacion,subd_importe,'
        .'subd_nro_asiento,subd_desc_mov';

    private const CAMPOS_SUB_CON_EMPRESA = 'subd_empresa,subd_sistema,subd_fecha,subd_tipo,subd_letra,subd_sucursal,subd_nro,'
        .'subd_emisor,subd_tipo_mov,subd_cuenta,subd_contrapartida,subd_nro_operacion,subd_importe,'
        .'subd_nro_asiento,subd_desc_mov';

    private const CAMPOS_SUBH_SIN_EMPRESA = 'subh_sistema,subh_fecha,subh_tipo,subh_letra,subh_sucursal,subh_nro,'
        .'subh_emisor,subh_tipo_mov,subh_cuenta,subh_contrapartida,subh_nro_operacion,subh_importe,'
        .'subh_nro_asiento,subh_desc_mov';

    private const CAMPOS_SUBH_CON_EMPRESA = 'subh_empresa,subh_sistema,subh_fecha,subh_tipo,subh_letra,subh_sucursal,subh_nro,'
        .'subh_emisor,subh_tipo_mov,subh_cuenta,subh_contrapartida,subh_nro_operacion,subh_importe,'
        .'subh_nro_asiento,subh_desc_mov';

    public function __construct(
        private readonly ApiAnita $api = new ApiAnita(),
    ) {
    }

    /**
     * Empuja el asiento ERP al subdiario/subhist Anita.
     *
     * @param  array<string, mixed>  $data  Payload de {@see AsientoRepository::armarPayloadAnitaDesdeModelo}
     * @return array{tabla: string, lineas_anita: int, updates: int, detalle: list<array<string, mixed>>}
     */
    public function sincronizar(array $data, string $origenAnita): array
    {
        $origenAnita = strtolower(trim($origenAnita));
        $tabla = $origenAnita === 'subhist' ? 'subhist' : 'subdiario';
        $prefijo = $tabla === 'subhist' ? 'subh' : 'subd';

        $piernasErp = $this->piernasDesdePayload($data);
        if ($piernasErp === []) {
            throw new \InvalidArgumentException(
                'No se puede sincronizar '.$tabla.': el asiento ERP no tiene movimientos con importe.'
            );
        }

        $lineas = $this->listarLineasAnita($data, $tabla, $prefijo);
        if ($lineas === []) {
            throw new \RuntimeException(
                'No se encontraron líneas en Anita '.$tabla.' para el comprobante del asiento '
                .(string) ($data['numeroasiento'] ?? '').'. No se omitió el sync: hay que revisar la clave.'
            );
        }

        try {
            $plan = self::armarPlanActualizacionCuentas($lineas, $piernasErp, $prefijo);
        } catch (\RuntimeException $e) {
            // Ej. FAC con varias líneas Anita (IVA+neto) vs una sola pierna ERP de cobranza:
            // reclasificar la única cuenta que difiere (caja→casino).
            $plan = self::armarPlanReclasificacionCuentaUnica($lineas, $piernasErp, $prefijo);
            if ($plan === []) {
                throw $e;
            }
            Log::info('asiento_subdiario.reclasificacion_cuenta_unica', [
                'numeroasiento' => (string) ($data['numeroasiento'] ?? ''),
                'motivo' => $e->getMessage(),
                'updates' => count($plan),
            ]);
        }

        foreach ($plan as $paso) {
            $this->ejecutarUpdate($tabla, $paso);
        }

        Log::info('asiento_subdiario.sincronizado_desde_erp', [
            'tabla' => $tabla,
            'numeroasiento' => (string) ($data['numeroasiento'] ?? ''),
            'anita_tipo' => (string) ($data['anita_tipo'] ?? ''),
            'anita_nro' => (string) ($data['anita_nro'] ?? ''),
            'updates' => count($plan),
            'detalle' => $plan,
        ]);

        return [
            'tabla' => $tabla,
            'lineas_anita' => count($lineas),
            'updates' => count($plan),
            'detalle' => $plan,
        ];
    }

    /**
     * True si el comprobante (tipo/letra/suc/nro o nro_operacion) tiene líneas en subdiario.
     *
     * @param  array<string, mixed>  $data
     */
    public function tieneLineasSubdiario(array $data): bool
    {
        return $this->listarLineasAnita($data, 'subdiario', 'subd') !== [];
    }

    /**
     * Reclasificación 1↔1: una sola cuenta en Anita que no está en ERP y una en ERP que no
     * está en Anita, con el mismo neto. Actualiza subd_cuenta o subd_contrapartida en todas
     * las líneas que llevan la cuenta vieja (caso típico caja→casino en FAC multipartes).
     *
     * @param  list<object|array<string, mixed>>  $lineasAnita
     * @param  list<array{cuenta: int, dh: string, importe: float}>  $piernasErp
     * @return list<array<string, mixed>>
     */
    public static function armarPlanReclasificacionCuentaUnica(
        array $lineasAnita,
        array $piernasErp,
        string $prefijo = 'subd',
    ): array {
        $netoAnita = [];
        $netoErp = [];
        foreach ($lineasAnita as $lineaRaw) {
            $linea = is_object($lineaRaw) ? $lineaRaw : (object) $lineaRaw;
            $lineaSubd = self::comoSubdiario($linea, $prefijo);
            foreach (AnitaSubdiarioMayorSupport::imputacionesLineaSubdiario($lineaSubd) as $imp) {
                $cod = (int) $imp['cuenta'];
                $dhData = AnitaSubdiarioMayorSupport::debeHaberDesdeDh((string) $imp['dh'], (float) $imp['importe']);
                $netoAnita[$cod] = ($netoAnita[$cod] ?? 0.0) + (float) $dhData['neto_haber'];
            }
        }
        foreach ($piernasErp as $p) {
            $cod = (int) $p['cuenta'];
            $dhData = AnitaSubdiarioMayorSupport::debeHaberDesdeDh((string) $p['dh'], (float) $p['importe']);
            $netoErp[$cod] = ($netoErp[$cod] ?? 0.0) + (float) $dhData['neto_haber'];
        }

        $soloAnita = [];
        foreach ($netoAnita as $cod => $neto) {
            if (! isset($netoErp[$cod])) {
                $soloAnita[$cod] = $neto;
            }
        }
        $soloErp = [];
        foreach ($netoErp as $cod => $neto) {
            if (! isset($netoAnita[$cod])) {
                $soloErp[$cod] = $neto;
            }
        }

        if (count($soloAnita) !== 1 || count($soloErp) !== 1) {
            return [];
        }

        $cuentaVieja = (int) array_key_first($soloAnita);
        $cuentaNueva = (int) array_key_first($soloErp);
        if (abs($soloAnita[$cuentaVieja] - $soloErp[$cuentaNueva]) >= 0.05) {
            return [];
        }

        $plan = [];
        foreach ($lineasAnita as $lineaRaw) {
            $linea = is_object($lineaRaw) ? $lineaRaw : (object) $lineaRaw;
            $lineaSubd = self::comoSubdiario($linea, $prefijo);
            $cuentaAntes = (int) ($lineaSubd->subd_cuenta ?? 0);
            $contraAntes = (int) ($lineaSubd->subd_contrapartida ?? 0);
            $cuentaDespues = $cuentaAntes === $cuentaVieja ? $cuentaNueva : $cuentaAntes;
            $contraDespues = $contraAntes === $cuentaVieja ? $cuentaNueva : $contraAntes;
            if ($cuentaDespues === $cuentaAntes && $contraDespues === $contraAntes) {
                continue;
            }

            $importe = round(abs((float) ($lineaSubd->subd_importe ?? 0)), 2);
            $tipoMov = strtoupper(trim((string) ($lineaSubd->subd_tipo_mov ?? 'D')));
            $tipo = self::sqlTexto(trim((string) ($lineaSubd->subd_tipo ?? '')));
            $letra = self::sqlTexto((string) ($lineaSubd->subd_letra ?? ' '));
            $sucursal = (int) ($lineaSubd->subd_sucursal ?? 0);
            $nro = (int) ($lineaSubd->subd_nro ?? 0);
            $sistema = trim((string) ($lineaSubd->subd_sistema ?? ''));
            $nroOp = (int) ($lineaSubd->subd_nro_operacion ?? 0);
            if ($tipo === '' || $nro <= 0) {
                continue;
            }

            $valores = sprintf(
                " %s_cuenta='%s', %s_contrapartida='%s' ",
                $prefijo,
                $cuentaDespues,
                $prefijo,
                $contraDespues
            );
            $where = sprintf(
                " WHERE %s_tipo='%s' AND %s_letra='%s' AND %s_sucursal='%d' AND %s_nro='%d'"
                ." AND %s_cuenta='%d' AND %s_contrapartida='%d' AND %s_importe='%s' AND %s_tipo_mov='%s' ",
                $prefijo,
                $tipo,
                $prefijo,
                $letra,
                $prefijo,
                $sucursal,
                $prefijo,
                $nro,
                $prefijo,
                $cuentaAntes,
                $prefijo,
                $contraAntes,
                $prefijo,
                self::money($importe),
                $prefijo,
                $tipoMov === 'H' ? 'H' : 'D'
            );
            if ($sistema !== '') {
                $where .= sprintf(" AND %s_sistema='%s' ", $prefijo, self::sqlTexto($sistema));
            }
            if ($nroOp > 0) {
                $where .= sprintf(" AND %s_nro_operacion='%d' ", $prefijo, $nroOp);
            }

            $plan[] = [
                'valores' => $valores,
                'whereArmado' => $where,
                'descripcion' => sprintf(
                    '%s reclasif %d→%d en línea %d/%d (imp %s)',
                    $prefijo,
                    $cuentaVieja,
                    $cuentaNueva,
                    $cuentaAntes,
                    $contraAntes,
                    self::money($importe)
                ),
                'cuenta_antes' => $cuentaAntes,
                'contra_antes' => $contraAntes,
                'cuenta_despues' => $cuentaDespues,
                'contra_despues' => $contraDespues,
            ];
        }

        return $plan;
    }

    /**
     * Arma updates de subd_cuenta / subd_contrapartida emparejando por importe+D/H.
     * Preferencia: misma cuenta; si no, misma pierna importe/dh con cuenta distinta.
     *
     * @param  list<object|array<string, mixed>>  $lineasAnita
     * @param  list<array{cuenta: int, dh: string, importe: float}>  $piernasErp
     * @return list<array{
     *   valores: string,
     *   whereArmado: string,
     *   descripcion: string,
     *   cuenta_antes: int,
     *   contra_antes: int,
     *   cuenta_despues: int,
     *   contra_despues: int
     * }>
     */
    public static function armarPlanActualizacionCuentas(
        array $lineasAnita,
        array $piernasErp,
        string $prefijo = 'subd',
    ): array {
        $erp = array_values($piernasErp);
        $usedErp = array_fill(0, count($erp), false);
        $plan = [];

        foreach ($lineasAnita as $lineaRaw) {
            $linea = is_object($lineaRaw) ? $lineaRaw : (object) $lineaRaw;
            // Normalizar a subd_* para el expander (subhist ya remapeado o campos subh_*)
            $lineaSubd = self::comoSubdiario($linea, $prefijo);

            $cuentaAntes = (int) ($lineaSubd->subd_cuenta ?? 0);
            $contraAntes = (int) ($lineaSubd->subd_contrapartida ?? 0);
            $cuentaDespues = $cuentaAntes;
            $contraDespues = $contraAntes;

            foreach (AnitaSubdiarioMayorSupport::imputacionesLineaSubdiario($lineaSubd) as $imp) {
                $ei = self::buscarPiernaErp($erp, $usedErp, (int) $imp['cuenta'], (string) $imp['dh'], (float) $imp['importe']);
                if ($ei === null) {
                    throw new \RuntimeException(
                        'Anita '.$prefijo.' no matchea pierna ERP: cuenta='.$imp['cuenta']
                        .' '.$imp['dh'].' '.$imp['importe']
                        .' (estructura distinta entre ERP y '.$prefijo.').'
                    );
                }
                $usedErp[$ei] = true;
                $cuentaErp = (int) $erp[$ei]['cuenta'];
                if ($cuentaErp === (int) $imp['cuenta']) {
                    continue;
                }
                if (($imp['lado'] ?? '') === 'cuenta') {
                    $cuentaDespues = $cuentaErp;
                } else {
                    $contraDespues = $cuentaErp;
                }
            }

            if ($cuentaDespues === $cuentaAntes && $contraDespues === $contraAntes) {
                continue;
            }

            $importe = round(abs((float) ($lineaSubd->subd_importe ?? 0)), 2);
            $tipoMov = strtoupper(trim((string) ($lineaSubd->subd_tipo_mov ?? 'D')));
            $tipo = self::sqlTexto(trim((string) ($lineaSubd->subd_tipo ?? '')));
            $letra = self::sqlTexto((string) ($lineaSubd->subd_letra ?? ' '));
            $sucursal = (int) ($lineaSubd->subd_sucursal ?? 0);
            $nro = (int) ($lineaSubd->subd_nro ?? 0);
            $sistema = trim((string) ($lineaSubd->subd_sistema ?? ''));
            $nroOp = (int) ($lineaSubd->subd_nro_operacion ?? 0);

            if ($tipo === '' || $nro <= 0) {
                throw new \RuntimeException(
                    'No se puede armar WHERE seguro para actualizar '.$prefijo.': falta tipo/nro.'
                );
            }

            $valores = sprintf(
                " %s_cuenta='%s', %s_contrapartida='%s' ",
                $prefijo,
                $cuentaDespues,
                $prefijo,
                $contraDespues
            );

            $where = sprintf(
                " WHERE %s_tipo='%s' AND %s_letra='%s' AND %s_sucursal='%d' AND %s_nro='%d'"
                ." AND %s_cuenta='%d' AND %s_contrapartida='%d' AND %s_importe='%s' AND %s_tipo_mov='%s' ",
                $prefijo,
                $tipo,
                $prefijo,
                $letra,
                $prefijo,
                $sucursal,
                $prefijo,
                $nro,
                $prefijo,
                $cuentaAntes,
                $prefijo,
                $contraAntes,
                $prefijo,
                self::money($importe),
                $prefijo,
                $tipoMov === 'H' ? 'H' : 'D'
            );
            if ($sistema !== '') {
                $where .= sprintf(" AND %s_sistema='%s' ", $prefijo, self::sqlTexto($sistema));
            }
            if ($nroOp > 0) {
                $where .= sprintf(" AND %s_nro_operacion='%d' ", $prefijo, $nroOp);
            }

            $plan[] = [
                'valores' => $valores,
                'whereArmado' => $where,
                'descripcion' => sprintf(
                    '%s cuenta/contra %d/%d → %d/%d (imp %s)',
                    $prefijo,
                    $cuentaAntes,
                    $contraAntes,
                    $cuentaDespues,
                    $contraDespues,
                    self::money($importe)
                ),
                'cuenta_antes' => $cuentaAntes,
                'contra_antes' => $contraAntes,
                'cuenta_despues' => $cuentaDespues,
                'contra_despues' => $contraDespues,
            ];
        }

        foreach ($usedErp as $usado) {
            if (! $usado) {
                throw new \RuntimeException(
                    'Quedaron piernas ERP sin contraparte en Anita '.$prefijo
                    .': el asiento tiene más movimientos que el subdiario.'
                );
            }
        }

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{cuenta: int, dh: string, importe: float}>
     */
    public function piernasDesdePayload(array $data): array
    {
        $ids = $data['cuentacontable_ids'] ?? [];
        $debes = $data['debes'] ?? [];
        $haberes = $data['haberes'] ?? [];
        if (! is_array($ids)) {
            return [];
        }

        $codigos = Cuentacontable::query()
            ->whereIn('id', array_values(array_filter(array_map('intval', $ids))))
            ->pluck('codigo', 'id');

        $out = [];
        foreach ($ids as $i => $id) {
            $id = (int) $id;
            $codigo = (int) preg_replace('/\D+/', '', (string) ($codigos[$id] ?? '0'));
            if ($codigo <= 0) {
                continue;
            }
            $debe = self::toFloat($debes[$i] ?? '');
            $haber = self::toFloat($haberes[$i] ?? '');
            if ($debe >= 0.005) {
                $out[] = ['cuenta' => $codigo, 'dh' => 'D', 'importe' => round($debe, 2)];
            } elseif ($haber >= 0.005) {
                $out[] = ['cuenta' => $codigo, 'dh' => 'H', 'importe' => round($haber, 2)];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<object>
     */
    private function listarLineasAnita(array $data, string $tabla, string $prefijo): array
    {
        $usaEmpresa = $this->subdiarioUsaColumnaEmpresa();
        $campos = $tabla === 'subhist'
            ? ($usaEmpresa ? self::CAMPOS_SUBH_CON_EMPRESA : self::CAMPOS_SUBH_SIN_EMPRESA)
            : ($usaEmpresa ? self::CAMPOS_SUB_CON_EMPRESA : self::CAMPOS_SUB_SIN_EMPRESA);

        $wheres = $this->whereCandidatos($data, $prefijo, $usaEmpresa);
        foreach ($wheres as $whereArmado) {
            $filas = $this->listarBridge($tabla, $campos, $whereArmado);
            if ($filas !== []) {
                return $filas;
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function whereCandidatos(array $data, string $prefijo, bool $usaEmpresa): array
    {
        $out = [];
        $tipo = trim((string) ($data['anita_tipo'] ?? $data['tipo'] ?? ''));
        $letra = (string) ($data['anita_letra'] ?? $data['letra'] ?? ' ');
        if ($letra === '') {
            $letra = ' ';
        }
        $sucursal = (int) ($data['anita_sucursal'] ?? $data['sucursal'] ?? 0);
        $nro = (int) ($data['anita_nro'] ?? $data['nro'] ?? 0);
        $sistema = trim((string) ($data['anita_sistema'] ?? $data['sistema_ctav'] ?? ''));
        $nroOp = (int) ($data['numeroasiento'] ?? 0);

        if ($tipo !== '' && $nro > 0) {
            $w = sprintf(
                " WHERE %s_tipo='%s' AND %s_letra='%s' AND %s_sucursal='%d' AND %s_nro='%d' ",
                $prefijo,
                self::sqlTexto($tipo),
                $prefijo,
                self::sqlTexto($letra),
                $prefijo,
                $sucursal,
                $prefijo,
                $nro
            );
            if ($sistema !== '') {
                $w .= sprintf(" AND %s_sistema='%s' ", $prefijo, self::sqlTexto($sistema));
            }
            $out[] = $w;
        }

        if ($nroOp > 0) {
            $out[] = sprintf(" WHERE %s_nro_operacion='%d' ", $prefijo, $nroOp);
        }

        return $out;
    }

    /**
     * @return list<object>
     */
    private function listarBridge(string $tabla, string $campos, string $whereArmado): array
    {
        $payload = [
            'acc' => 'list',
            'sistema' => 'contab',
            'tabla' => $tabla,
            'campos' => $campos,
            'whereArmado' => $whereArmado,
            'curl_timeout' => 120,
        ];

        $raw = $this->api->apiCall($payload);
        $msg = ApiAnita::extraerMensajeError($raw);
        if ($msg !== null) {
            Log::warning('asiento_subdiario.list_error', [
                'tabla' => $tabla,
                'where' => $whereArmado,
                'error' => $msg,
            ]);

            return [];
        }

        return ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : null);
    }

    /**
     * @param  array{
     *   valores: string,
     *   whereArmado: string,
     *   descripcion: string
     * }  $paso
     */
    private function ejecutarUpdate(string $tabla, array $paso): void
    {
        $payload = [
            'acc' => 'update',
            'sistema' => 'contab',
            'tabla' => $tabla,
            'valores' => $paso['valores'],
            'whereArmado' => $paso['whereArmado'],
        ];

        $this->api->apiCallEscritura($payload, 'asiento_subdiario_update_cuenta');
    }

    private function subdiarioUsaColumnaEmpresa(): bool
    {
        return ! EntornoEmpresaSupport::esElBierzo()
            && ! EntornoEmpresaSupport::esFerli()
            && ! EntornoEmpresaSupport::esCrown();
    }

    /**
     * @param  list<array{cuenta: int, dh: string, importe: float}>  $erp
     * @param  list<bool>  $used
     */
    private static function buscarPiernaErp(
        array $erp,
        array $used,
        int $cuentaAnita,
        string $dh,
        float $importe,
    ): ?int {
        $dh = strtoupper(trim($dh)) === 'H' ? 'H' : 'D';
        $importe = round($importe, 2);

        // 1) misma cuenta + dh + importe
        foreach ($erp as $i => $p) {
            if ($used[$i]) {
                continue;
            }
            if ((int) $p['cuenta'] === $cuentaAnita
                && ($p['dh'] ?? '') === $dh
                && abs((float) $p['importe'] - $importe) < 0.02) {
                return $i;
            }
        }

        // 2) mismo dh + importe (reclasificación de cuenta)
        foreach ($erp as $i => $p) {
            if ($used[$i]) {
                continue;
            }
            if (($p['dh'] ?? '') === $dh && abs((float) $p['importe'] - $importe) < 0.02) {
                return $i;
            }
        }

        return null;
    }

    private static function comoSubdiario(object $linea, string $prefijo): object
    {
        if ($prefijo === 'subd') {
            return $linea;
        }

        $out = [];
        foreach ((array) $linea as $k => $v) {
            if (str_starts_with($k, 'subh_')) {
                $out['subd_'.substr($k, 5)] = $v;
            } else {
                $out[$k] = $v;
            }
        }

        return (object) $out;
    }

    private static function toFloat(mixed $v): float
    {
        if ($v === null || $v === '') {
            return 0.0;
        }

        return round(abs((float) $v), 2);
    }

    private static function money(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    private static function sqlTexto(string $v): string
    {
        return str_replace("'", "''", $v);
    }
}
