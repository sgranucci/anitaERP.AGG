<?php

namespace App\Support\Ventas;

use App\Models\Seguridad\Usuario;
use App\Models\Ventas\Puntoventa;
use App\Models\Ventas\Tipotransaccion;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo de comprobante y puntos de venta por usuario.
 * Fuente de verdad: columnas en `usuario`. Se graban al elegirlos y al emitir.
 */
final class UsuarioPreferenciaFacturacionSupport
{
    public const COL_TIPO = 'tipotransaccion_venta_id';

    public const COL_PV = 'puntoventa_id';

    public const COL_PV_REMITO = 'puntoventaremito_id';

    /** Precio de concepto: true = neto (el IVA se suma); false = el importe ya incluye IVA. */
    public const COL_PRECIO_NETO = 'factura_concepto_precio_neto';

    /**
     * El Bierzo mostrador: true = kilos/piezas/cajas tipeados ya incluyen la bonificación
     * (al elegir el descuento se detrae y se reaplica el mismo cálculo).
     * Default ON cuando la columna está vacía.
     */
    public const COL_KILOS_FINALES = 'factura_kilos_finales_bonificacion';

    /** @var array<string, int|null> */
    private static array $idPorCodigoPv = [];

    /**
     * @return array{tipotransaccion_id: int|null, puntoventa_id: int|null, puntoventaremito_id: int|null, concepto_precio_neto: bool, kilos_finales_bonificacion: bool}
     */
    public static function leer(?int $usuarioId = null): array
    {
        $usuarioId = $usuarioId ?: (int) (auth()->id() ?: 0);
        $desdeUsuario = [
            'tipotransaccion_id' => null,
            'puntoventa_id' => null,
            'puntoventaremito_id' => null,
        ];
        $precioNeto = false;
        $kilosFinales = true;
        $login = null;

        if ($usuarioId > 0 && self::tieneColumnas()) {
            $columnas = ['id', 'usuario', self::COL_TIPO, self::COL_PV, self::COL_PV_REMITO];
            if (self::tieneColumnaPrecioNeto()) {
                $columnas[] = self::COL_PRECIO_NETO;
            }
            if (self::tieneColumnaKilosFinales()) {
                $columnas[] = self::COL_KILOS_FINALES;
            }
            $usuario = Usuario::query()->whereKey($usuarioId)->first($columnas);
            if ($usuario) {
                $login = (string) ($usuario->usuario ?? '');
                $desdeUsuario['tipotransaccion_id'] = self::idPositivo($usuario->{self::COL_TIPO} ?? null);
                $desdeUsuario['puntoventa_id'] = self::idPositivo($usuario->{self::COL_PV} ?? null);
                $desdeUsuario['puntoventaremito_id'] = self::idPositivo($usuario->{self::COL_PV_REMITO} ?? null);
                if (self::tieneColumnaPrecioNeto()) {
                    $rawPrecioNeto = $usuario->{self::COL_PRECIO_NETO};
                    // null = nunca eligió. Ferli mayorista: default ON (neto).
                    if ($rawPrecioNeto === null) {
                        $precioNeto = \App\Support\Configuracion\EntornoEmpresaSupport::esFerli();
                    } else {
                        $precioNeto = (bool) $rawPrecioNeto;
                    }
                }
                if (self::tieneColumnaKilosFinales()) {
                    $rawKilos = $usuario->{self::COL_KILOS_FINALES};
                    // null = nunca eligió → default ON (mostrador Bierzo).
                    $kilosFinales = $rawKilos === null ? true : (bool) $rawKilos;
                }
            }
        }

        $defaults = self::defaultsParaLogin($login);
        $resuelto = [
            'tipotransaccion_id' => $desdeUsuario['tipotransaccion_id'] ?? $defaults['tipotransaccion_id'],
            'puntoventa_id' => $desdeUsuario['puntoventa_id'] ?? $defaults['puntoventa_id'],
            'puntoventaremito_id' => $desdeUsuario['puntoventaremito_id'] ?? $defaults['puntoventaremito_id'],
        ];

        $faltantes = [];
        foreach (['tipotransaccion_id', 'puntoventa_id', 'puntoventaremito_id'] as $campo) {
            if (! $desdeUsuario[$campo] && $resuelto[$campo]) {
                $faltantes[$campo] = $resuelto[$campo];
            }
        }
        if ($usuarioId > 0 && $faltantes !== []) {
            self::guardar($faltantes, $usuarioId);
        }

        $tipoGuardado = $resuelto['tipotransaccion_id'];
        if ($tipoGuardado && TipoComprobantePreviewSupport::esTipoFceId($tipoGuardado)) {
            $facId = TipoComprobantePreviewSupport::idTipoFactura();
            if ($facId) {
                $resuelto['tipotransaccion_id'] = $facId;
                if ($usuarioId > 0) {
                    self::guardar(['tipotransaccion_id' => $facId], $usuarioId);
                }
            }
        }

        $pvNormalizado = self::normalizarPuntoventaFacturaId($resuelto['puntoventa_id'], $login);
        if ($pvNormalizado !== $resuelto['puntoventa_id']) {
            $resuelto['puntoventa_id'] = $pvNormalizado;
            if ($usuarioId > 0 && $pvNormalizado) {
                self::guardar(['puntoventa_id' => $pvNormalizado], $usuarioId);
            }
        }

        $resuelto['concepto_precio_neto'] = $precioNeto;
        $resuelto['kilos_finales_bonificacion'] = $kilosFinales;

        return $resuelto;
    }

    /**
     * Completa columnas vacías con el default del login (no pisa lo ya elegido).
     */
    public static function asegurar(?int $usuarioId = null): void
    {
        self::leer($usuarioId);
    }

    /**
     * @param  array{tipotransaccion_id?: mixed, puntoventa_id?: mixed, puntoventaremito_id?: mixed}  $data
     */
    public static function guardar(array $data, ?int $usuarioId = null): void
    {
        // Una emisión por consola (comando, tinker, cola) se hace a nombre del usuario
        // con Auth::onceUsingId: no es una elección suya y no debe cambiar lo que su
        // pantalla le propone.
        if (app()->runningInConsole()) {
            return;
        }

        $usuarioId = $usuarioId ?: (int) (auth()->id() ?: 0);
        if ($usuarioId <= 0 || ! self::tieneColumnas()) {
            return;
        }

        $tipo = self::idPositivo($data['tipotransaccion_id'] ?? null);
        $pv = self::idPositivo($data['puntoventa_id'] ?? null);
        $pvRemito = self::idPositivo($data['puntoventaremito_id'] ?? null);

        if ($tipo && TipoComprobantePreviewSupport::esTipoFceId($tipo)) {
            $tipo = TipoComprobantePreviewSupport::idTipoFactura();
        }
        if ($tipo && ! Tipotransaccion::query()->whereKey($tipo)->exists()) {
            $tipo = null;
        }
        if ($pv && ! Puntoventa::query()->whereKey($pv)->exists()) {
            $pv = null;
        }
        if ($pvRemito && ! Puntoventa::query()->whereKey($pvRemito)->exists()) {
            $pvRemito = null;
        }

        if (array_key_exists('puntoventa_id', $data)) {
            $login = $usuarioId > 0
                ? (string) (Usuario::query()->whereKey($usuarioId)->value('usuario') ?? '')
                : null;
            $pv = self::normalizarPuntoventaFacturaId($pv, $login);
        }

        $update = [];
        if ($tipo) {
            $update[self::COL_TIPO] = $tipo;
        }
        if ($pv) {
            $update[self::COL_PV] = $pv;
        }
        if ($pvRemito) {
            $update[self::COL_PV_REMITO] = $pvRemito;
        }
        if (self::tieneColumnaPrecioNeto() && array_key_exists('concepto_precio_neto', $data)) {
            $update[self::COL_PRECIO_NETO] = filter_var($data['concepto_precio_neto'], FILTER_VALIDATE_BOOLEAN);
        }
        if (self::tieneColumnaKilosFinales() && array_key_exists('kilos_finales_bonificacion', $data)) {
            $update[self::COL_KILOS_FINALES] = filter_var($data['kilos_finales_bonificacion'], FILTER_VALIDATE_BOOLEAN);
        }
        if ($update === []) {
            return;
        }

        $usuario = Usuario::query()->whereKey($usuarioId)->first();
        if (! $usuario) {
            return;
        }

        $cambio = false;
        foreach ($update as $col => $valor) {
            if ($col === self::COL_PRECIO_NETO) {
                if ((bool) ($usuario->{$col} ?? false) !== (bool) $valor) {
                    $usuario->{$col} = (bool) $valor;
                    $cambio = true;
                }
                continue;
            }
            if ($col === self::COL_KILOS_FINALES) {
                // null (default ON) debe persistirse al tildar/destildar la primera vez.
                $actual = $usuario->{$col};
                $nuevo = (bool) $valor;
                if ($actual === null || (bool) $actual !== $nuevo) {
                    $usuario->{$col} = $nuevo;
                    $cambio = true;
                }
                continue;
            }
            if ((int) ($usuario->{$col} ?? 0) !== (int) $valor) {
                $usuario->{$col} = $valor;
                $cambio = true;
            }
        }
        if ($cambio) {
            $usuario->save();
        }
    }

    /**
     * Asigna FAC + PV según el login (producción vs prueba). Pisa valores previos.
     *
     * @return list<array{id:int, usuario:string, perfil:string, tipotransaccion_id:?int, puntoventa_id:?int, puntoventaremito_id:?int}>
     */
    public static function aplicarAsignacionPorPerfil(bool $ejecutar = false): array
    {
        $filas = [];
        if (! self::tieneColumnas()) {
            return $filas;
        }

        foreach (Usuario::query()->orderBy('usuario')->get(['id', 'usuario', self::COL_TIPO, self::COL_PV, self::COL_PV_REMITO]) as $usuario) {
            $login = (string) ($usuario->usuario ?? '');
            $perfil = self::esUsuarioFacturacionProduccion($login) ? 'produccion' : 'prueba';
            $defaults = self::defaultsParaLogin($login);
            $filas[] = [
                'id' => (int) $usuario->id,
                'usuario' => $login,
                'perfil' => $perfil,
                'antes' => [
                    'tipotransaccion_id' => self::idPositivo($usuario->{self::COL_TIPO} ?? null),
                    'puntoventa_id' => self::idPositivo($usuario->{self::COL_PV} ?? null),
                    'puntoventaremito_id' => self::idPositivo($usuario->{self::COL_PV_REMITO} ?? null),
                ],
                'tipotransaccion_id' => $defaults['tipotransaccion_id'],
                'puntoventa_id' => $defaults['puntoventa_id'],
                'puntoventaremito_id' => $defaults['puntoventaremito_id'],
            ];

            if (! $ejecutar) {
                continue;
            }

            self::guardar([
                'tipotransaccion_id' => $defaults['tipotransaccion_id'],
                'puntoventa_id' => $defaults['puntoventa_id'],
                'puntoventaremito_id' => $defaults['puntoventaremito_id'],
            ], (int) $usuario->id);
        }

        return $filas;
    }

    /**
     * @return array{tipotransaccion_id: int|null, puntoventa_id: int|null, puntoventaremito_id: int|null}
     */
    public static function defaultsParaLogin(?string $login): array
    {
        $tipoId = self::tipoFacturaId();
        if (self::esUsuarioFacturacionProduccion($login)) {
            return [
                'tipotransaccion_id' => $tipoId,
                'puntoventa_id' => self::puntoventaIdPorCodigo(
                    (string) config('facturacion.PUNTOVENTA_FACTURACION_PRODUCCION_CODIGO', '00010')
                ) ?? self::defaultPuntoventaFacturacion(),
                'puntoventaremito_id' => self::puntoventaIdPorCodigo(
                    (string) config('facturacion.PUNTOVENTA_REMITO_PRODUCCION_CODIGO', '00001')
                ) ?? self::defaultPuntoventaRemito(),
            ];
        }

        return [
            'tipotransaccion_id' => $tipoId,
            'puntoventa_id' => self::defaultPuntoventaFacturacion(),
            'puntoventaremito_id' => self::defaultPuntoventaRemito(),
        ];
    }

    public static function esUsuarioFacturacionProduccion(?string $login): bool
    {
        $login = strtolower(trim((string) $login));
        if ($login === '') {
            return false;
        }

        $lista = config('facturacion.PREFERENCIA_FACTURACION_USUARIOS_PRODUCCION', ['clarisad', 'cdacurso']);
        foreach ((array) $lista as $nombre) {
            if (strtolower(trim((string) $nombre)) === $login) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clarisa/producción → siempre PV 00010.
     * Resto → si eligió un remito/manual sin WS, vuelve al default de facturación.
     */
    public static function normalizarPuntoventaFacturaId(?int $pvId, ?string $login): ?int
    {
        if (self::esUsuarioFacturacionProduccion($login)) {
            return self::puntoventaIdPorCodigo(
                (string) config('facturacion.PUNTOVENTA_FACTURACION_PRODUCCION_CODIGO', '00010')
            ) ?? self::defaultPuntoventaFacturacion() ?? $pvId;
        }

        if ($pvId === null) {
            return null;
        }

        $pv = Puntoventa::query()->whereKey($pvId)->first(['id', 'modofacturacion', 'webservice', 'codigo', 'nombre']);
        if ($pv && FacturacionCircuitoAfipSupport::esPuntoventaAptoFactura($pv)) {
            return $pvId;
        }

        return self::defaultPuntoventaFacturacion() ?? $pvId;
    }

    private static function tipoFacturaId(): ?int
    {
        return TipoComprobantePreviewSupport::idTipoFactura();
    }

    private static function defaultPuntoventaFacturacion(): ?int
    {
        $codigo = config('facturacion.PUNTOVENTA_FACTURACION_CODIGO');
        if (is_string($codigo) && trim($codigo) !== '') {
            $id = self::puntoventaIdPorCodigo($codigo);
            if ($id) {
                return $id;
            }
        }

        $v = config('facturacion.PUNTOVENTA_FACTURACION');
        if (is_numeric($v) && (int) $v > 0) {
            return (int) $v;
        }

        return null;
    }

    private static function defaultPuntoventaRemito(): ?int
    {
        $codigo = config('facturacion.PUNTOVENTA_REMITO_CODIGO');
        if (is_string($codigo) && trim($codigo) !== '') {
            $id = self::puntoventaIdPorCodigo($codigo);
            if ($id) {
                return $id;
            }
        }

        $v = config('facturacion.PUNTOVENTA_REMITO');
        if (is_numeric($v) && (int) $v > 0) {
            return (int) $v;
        }

        return null;
    }

    private static function puntoventaIdPorCodigo(string $codigo): ?int
    {
        $normalizado = Puntoventa::normalizarCodigoArca($codigo);
        if ($normalizado === null) {
            return null;
        }
        if (array_key_exists($normalizado, self::$idPorCodigoPv)) {
            return self::$idPorCodigoPv[$normalizado];
        }

        $id = self::idPositivo(Puntoventa::query()->where('codigo', $normalizado)->value('id'));
        self::$idPorCodigoPv[$normalizado] = $id;

        return $id;
    }

    private static function tieneColumnas(): bool
    {
        return Schema::hasColumn('usuario', self::COL_TIPO)
            && Schema::hasColumn('usuario', self::COL_PV)
            && Schema::hasColumn('usuario', self::COL_PV_REMITO);
    }

    private static function tieneColumnaPrecioNeto(): bool
    {
        return Schema::hasColumn('usuario', self::COL_PRECIO_NETO);
    }

    private static function tieneColumnaKilosFinales(): bool
    {
        return Schema::hasColumn('usuario', self::COL_KILOS_FINALES);
    }

    private static function idPositivo(mixed $valor): ?int
    {
        $id = (int) $valor;

        return $id > 0 ? $id : null;
    }
}
