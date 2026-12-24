<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Puntoventa;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Support\Facades\Log;

/**
 * Salto CAE → CAEA en facturación administrativa de El Bierzo
 * (mostrador, pedido, remito). No aplica en AGG ni otros clientes.
 *
 * Replica el reintento de gastronomía: si ARCA CAE falla por transporte
 * (o el failover ya está activo), emite en el PV CAEA pareja (00010 → 00005).
 */
final class ElBierzoFacturacionCaeaSaltoSupport
{
    public const FLAG_INTERNO = '__el_bierzo_caea_salto_interno';

    /** Activa soap_timeout_pos (18 s) en mostrador / pedido / remito, sin marcar emision_pos_arca. */
    public const FLAG_TIMEOUT_POS = 'aplicar_timeout_pos_arca';

    public static function habilitado(): bool
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return false;
        }

        return filter_var(config('facturacion.SALTO_CAEA_ADMINISTRATIVA', true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  callable(array<string, mixed>): mixed  $emitir
     * @param  callable(int): ?array{cae_id:int, caea_id:int, webservice:?string, ya_caea:bool}|null  $resolverIds
     */
    public static function ejecutarConReintento(array $data, callable $emitir, ?callable $resolverIds = null): mixed
    {
        if (! self::habilitado()) {
            return self::sinErrorTecnico($emitir($data));
        }
        // Número forzado (recuperación de un hueco ARCA): el número y su CAE son de ese PV.
        if ((int) ($data['numerocomprobante_forzado'] ?? 0) > 0) {
            return self::sinErrorTecnico($emitir($data));
        }

        $data = self::aplicarTimeoutPosArca($data);

        $originalId = (int) ($data['puntoventa_id'] ?? 0);
        $ids = ($resolverIds ?? [self::class, 'resolverIdsDesdeBd'])($originalId);
        if ($ids === null || (int) $ids['caea_id'] <= 0) {
            return self::sinErrorTecnico($emitir($data));
        }

        $webservice = self::normalizarWebservice($ids['webservice'] ?? null);
        $forzarCaea = $ids['ya_caea']
            || ArcaWsfeEmisionResiliencia::forzarModoCaea($webservice);
        $idUso = $forzarCaea ? (int) $ids['caea_id'] : (int) $ids['cae_id'];
        $usaCaea = $forzarCaea || $idUso === (int) $ids['caea_id'];

        $data['puntoventa_id'] = $idUso;
        PedidoFacturacionProfiler::etapa($usaCaea ? 'salto_emite_caea' : 'salto_emite_cae');
        $resultado = $emitir($data);

        $mensajeError = self::mensajeError($resultado);
        if (
            $mensajeError !== null
            && (
                ArcaWsfeEmisionResiliencia::esErrorTransporte($mensajeError)
                || ArcaWsfeEmisionResiliencia::esMensajeOperadorTransporte($mensajeError)
            )
        ) {
            ArcaWsfeEmisionResiliencia::notificarFallaTransporteEmision(
                $mensajeError,
                $webservice,
                ['probe' => 'facturacion.administrativa.el_bierzo'],
            );
        }

        if (
            $mensajeError === null
            || (int) $ids['caea_id'] === (int) $ids['cae_id']
            || ! self::debeReintentarEnCaea($mensajeError, $usaCaea, $webservice)
        ) {
            return self::sinErrorTecnico($resultado);
        }

        Log::warning('facturacion.el_bierzo.reintento_caea', [
            'puntoventa_cae_id' => $ids['cae_id'],
            'puntoventa_caea_id' => $ids['caea_id'],
            'msg' => $mensajeError,
        ]);

        $data['puntoventa_id'] = (int) $ids['caea_id'];
        $resultadoCaea = $emitir($data);

        return self::anexarAvisoCaea(self::sinErrorTecnico($resultadoCaea), (int) $ids['caea_id']);
    }

    /**
     * El aviso al operador no clasifica como transporte. Si el catch ya lo reescribió
     * y no dejó el texto de ARCA, igual se salta a CAEA: ese aviso solo sale por caída.
     */
    private static function debeReintentarEnCaea(string $mensajeError, bool $usaCaea, ?string $webservice): bool
    {
        if (ArcaWsfeEmisionResiliencia::debeReintentarTransaccionConCaea(
            $mensajeError,
            $usaCaea,
            $webservice,
        )) {
            return true;
        }

        return ! $usaCaea
            && ArcaWsfeEmisionResiliencia::reintentarCaeaSiFallaComunicacion($webservice)
            && ArcaWsfeEmisionResiliencia::esMensajeOperadorTransporte($mensajeError);
    }

    /**
     * @return array{cae_id:int, caea_id:int, webservice:?string, ya_caea:bool}|null
     */
    public static function resolverIdsDesdeBd(int $puntoventaId): ?array
    {
        if ($puntoventaId <= 0) {
            return null;
        }

        $pv = Puntoventa::query()->find($puntoventaId);
        if ($pv === null) {
            return null;
        }

        $modo = (string) ($pv->modofacturacion ?? '');
        $ws = self::normalizarWebservice($pv->webservice ?? null);

        if ($modo === 'A') {
            return [
                'cae_id' => $puntoventaId,
                'caea_id' => $puntoventaId,
                'webservice' => $ws,
                'ya_caea' => true,
            ];
        }

        // Solo CAE local (C). Modo E = exportación WSFEX, no salta a CAEA.
        if (! \App\Support\Ventas\FacturacionCircuitoAfipSupport::esModoCaeLocal($modo)) {
            return null;
        }

        $codigoCaea = self::codigoCaeaParaCodigoCae((string) $pv->codigo);
        if ($codigoCaea === null) {
            return null;
        }

        $caea = Puntoventa::query()
            ->where('empresa_id', $pv->empresa_id)
            ->where('modofacturacion', 'A')
            ->where('codigo', $codigoCaea)
            ->first();

        if ($caea === null) {
            return null;
        }

        return [
            'cae_id' => $puntoventaId,
            'caea_id' => (int) $caea->id,
            'webservice' => $ws,
            'ya_caea' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function aplicarTimeoutPosArca(array $data): array
    {
        if (! is_array($data['opciones_emision'] ?? null)) {
            $data['opciones_emision'] = [];
        }
        $data['opciones_emision'][self::FLAG_TIMEOUT_POS] = true;

        return $data;
    }

    public static function codigoCaeaParaCodigoCae(string $codigoCae): ?string
    {
        $normalizado = Puntoventa::normalizarCodigoArca($codigoCae) ?? trim($codigoCae);
        $mapa = config('facturacion.SALTO_CAEA_MAPEO_CODIGOS', []);
        if (! is_array($mapa)) {
            return null;
        }

        foreach ($mapa as $desde => $hasta) {
            $desdeN = Puntoventa::normalizarCodigoArca((string) $desde) ?? (string) $desde;
            if ($desdeN === $normalizado) {
                return Puntoventa::normalizarCodigoArca((string) $hasta) ?? (string) $hasta;
            }
        }

        return null;
    }

    public static function mensajeError(mixed $resultado): ?string
    {
        if (is_string($resultado)) {
            $t = trim($resultado);

            return $t !== '' ? $t : null;
        }

        if (! is_array($resultado)) {
            return null;
        }

        $tecnico = $resultado['error_tecnico'] ?? null;
        if (is_string($tecnico)) {
            $t = trim($tecnico);
            if ($t !== '') {
                return $t;
            }
        }

        $err = $resultado['error'] ?? null;
        if (! is_string($err)) {
            return null;
        }
        $t = trim($err);

        return $t !== '' ? $t : null;
    }

    /**
     * El operador y el JSON de facturación solo ven `error`.
     *
     * @param  mixed  $resultado
     * @return mixed
     */
    public static function sinErrorTecnico(mixed $resultado)
    {
        if (is_array($resultado)) {
            unset($resultado['error_tecnico']);
        }

        return $resultado;
    }

    public static function normalizarWebservice(?string $webservice): ?string
    {
        $w = strtolower(trim((string) $webservice));
        if ($w === '') {
            return null;
        }
        if (in_array($w, ['wsmtxca', 'mtxca', 'mtxsca'], true)) {
            return 'wsmtxca';
        }

        return $w;
    }

    /**
     * @param  mixed  $resultado
     * @return mixed
     */
    public static function anexarAvisoCaea(mixed $resultado, int $puntoventaCaeaId)
    {
        if (! is_array($resultado) || self::mensajeError($resultado) !== null) {
            return $resultado;
        }

        $resultado['aviso_caea'] = 'Comprobante emitido con CAEA (PV id '.$puntoventaCaeaId.') por contingencia ARCA.';
        $resultado['puntoventa_caea_id'] = $puntoventaCaeaId;

        return $resultado;
    }
}
