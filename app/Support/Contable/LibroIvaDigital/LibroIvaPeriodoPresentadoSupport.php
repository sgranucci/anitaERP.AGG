<?php

namespace App\Support\Contable\LibroIvaDigital;

use App\Models\Seguridad\Usuario;
use App\Services\Configuracion\AnitaNotificacionService;
use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalBorradorService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Bloqueo de los comprobantes de un período del Libro IVA Digital ya presentado en ARCA (etapa 3).
 */
final class LibroIvaPeriodoPresentadoSupport
{
    /** @var array<string, ?object> */
    private static array $cache = [];

    /**
     * Devuelve el período presentado que contiene la fecha, o null si no está presentado.
     */
    public static function presentado(int $empresaId, mixed $fecha): ?object
    {
        if ($empresaId <= 0) {
            return null;
        }
        $f = self::fecha($fecha);
        if ($f === null) {
            return null;
        }
        $clave = $empresaId.'-'.$f->format('Y-m');
        if (! array_key_exists($clave, self::$cache)) {
            self::$cache[$clave] = DB::table('libro_iva_borrador_periodo')
                ->where('empresa_id', $empresaId)
                ->where('anio', (int) $f->format('Y'))
                ->where('mes', (int) $f->format('n'))
                ->where('estado', LibroIvaDigitalBorradorService::ESTADO_PRESENTADO)
                ->first(['id', 'anio', 'mes', 'transaccion_arca', 'fecha_presentacion_arca']);
        }

        return self::$cache[$clave];
    }

    public static function mensaje(object $periodo, string $que = 'Este comprobante'): string
    {
        $transaccion = trim((string) ($periodo->transaccion_arca ?? ''));

        return sprintf(
            '%s pertenece al período %02d/%04d del Libro IVA Digital, ya presentado en ARCA%s. '
            .'No se puede cambiar proveedor, fecha de IVA ni importes. Para corregirlo, Impuestos tiene que reabrir el período.',
            $que,
            (int) $periodo->mes,
            (int) $periodo->anio,
            $transaccion !== '' ? ' (transacción '.$transaccion.')' : '',
        );
    }

    private const CAMPOS_FISCALES_VENTA = [
        'fecha', 'fechajornada', 'tipotransaccion_id', 'puntoventa_id', 'numerocomprobante', 'cliente_id',
        'total', 'moneda_id', 'cotizacion', 'nroinscripcion', 'condicioniva_id', 'cae',
    ];

    /**
     * Ventas de un período presentado: no se dan de alta, no se borran ni cambian sus datos fiscales.
     *
     * @throws \RuntimeException
     */
    public static function verificarVenta(\Illuminate\Database\Eloquent\Model $venta, string $accion): void
    {
        if ($accion === 'actualizar' && ! $venta->isDirty(self::CAMPOS_FISCALES_VENTA)) {
            return;
        }
        try {
            $fechas = $accion === 'alta'
                ? [$venta->fechajornada ?: $venta->fecha]
                : [$venta->getOriginal('fechajornada') ?: $venta->getOriginal('fecha'), $venta->fechajornada ?: $venta->fecha];
            $puntoVentaIds = array_unique(array_filter([(int) $venta->getOriginal('puntoventa_id'), (int) $venta->puntoventa_id]));
            $empresaIds = $puntoVentaIds ? DB::table('puntoventa')->whereIn('id', $puntoVentaIds)->pluck('empresa_id')->unique()->all() : [];
            $periodo = null;
            foreach ($empresaIds as $empresaId) {
                foreach (array_filter($fechas) as $fecha) {
                    $periodo ??= self::presentado((int) $empresaId, $fecha);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('libro_iva_digital.verificar_venta', ['venta_id' => $venta->getKey(), 'error' => $e->getMessage()]);

            return;
        }
        if ($periodo !== null) {
            throw new \RuntimeException(self::mensaje($periodo, 'Esta venta'));
        }
    }

    public static function limpiarCache(): void
    {
        self::$cache = [];
    }

    /**
     * Mail y campanita a quienes tienen el permiso del Libro IVA Digital (Impuestos).
     */
    public static function notificarReapertura(int $empresaId, int $anio, int $mes, string $motivo, ?int $usuarioId): void
    {
        $empresa = (string) (DB::table('empresa')->where('id', $empresaId)->value('nombre') ?? $empresaId);
        $usuario = $usuarioId ? (string) (Usuario::query()->whereKey($usuarioId)->value('nombre') ?? $usuarioId) : 'sistema';
        $periodo = sprintf('%02d/%04d', $mes, $anio);
        $titulo = "Libro IVA Digital: se reabrió el período presentado {$periodo} de {$empresa}";
        $cuerpo = "Reabierto por {$usuario}. Motivo: {$motivo}";
        $url = route('libro_iva_digital', ['empresa_id' => $empresaId, 'anio' => $anio, 'mes' => $mes, 'mostrado' => 1, 'tab' => 'borrador']);

        $usuarioIds = self::usuariosImpuestos();
        try {
            app(AnitaNotificacionService::class)->avisarSistemaAUsuarios($usuarioIds, $titulo, $cuerpo, $url, [
                'origen' => 'libro_iva_digital',
                'empresa_id' => $empresaId,
                'periodo' => sprintf('%04d-%02d', $anio, $mes),
            ]);
        } catch (\Throwable $e) {
            Log::warning('libro_iva_digital.reabrir_campanita', ['error' => $e->getMessage()]);
        }

        $emails = [];
        foreach (Usuario::query()->whereIn('id', $usuarioIds)->get(['email']) as $u) {
            $email = strtolower(trim((string) ($u->email ?? '')));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $email;
            }
        }
        $emails = array_values(array_unique($emails));
        if ($emails === []) {
            return;
        }
        try {
            Mail::raw($titulo."\n\n".$cuerpo."\n\n".$url, function ($m) use ($emails, $titulo) {
                $m->to($emails)->subject($titulo);
            });
        } catch (\Throwable $e) {
            Log::warning('libro_iva_digital.reabrir_mail', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @return list<int>
     */
    private static function usuariosImpuestos(): array
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', 'exportar-libro-iva-digital')->value('id') ?? 0);
        if ($permisoId <= 0) {
            return [];
        }
        $rolIds = DB::table('permiso_rol')->where('permiso_id', $permisoId)->pluck('rol_id')->all();
        if ($rolIds === []) {
            return [];
        }

        return DB::table('usuario_rol')->whereIn('rol_id', $rolIds)->pluck('usuario_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private static function fecha(mixed $fecha): ?Carbon
    {
        if ($fecha instanceof \DateTimeInterface) {
            return Carbon::instance($fecha);
        }
        $texto = trim((string) $fecha);
        if ($texto === '') {
            return null;
        }
        try {
            return str_contains($texto, '/') ? Carbon::createFromFormat('d/m/Y', substr($texto, 0, 10)) : Carbon::parse($texto);
        } catch (\Throwable) {
            return null;
        }
    }
}
