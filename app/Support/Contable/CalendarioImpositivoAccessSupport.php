<?php

declare(strict_types=1);

namespace App\Support\Contable;

use App\Models\Contable\Calendario_Impositivo_Perfil;
use App\Models\Seguridad\Usuario;

final class CalendarioImpositivoAccessSupport
{
    public static function usuarioId(): int
    {
        return (int) (auth()->id() ?? 0);
    }

    public static function esAdministrador(): bool
    {
        return session('rol_nombre') === 'administrador'
            || in_array(session('rol_nombre'), ['Enc-contaduría', 'Enc-impuestos'], true);
    }

    public static function perfiles(?int $usuarioId = null): array
    {
        $usuarioId = $usuarioId ?? self::usuarioId();
        if ($usuarioId <= 0) {
            return [];
        }

        return Calendario_Impositivo_Perfil::query()
            ->where('usuario_id', $usuarioId)
            ->pluck('perfil')
            ->map(fn ($p) => (string) $p)
            ->all();
    }

    public static function esResponsable(?int $usuarioId = null): bool
    {
        if (self::esAdministrador()) {
            return true;
        }

        return in_array(Calendario_Impositivo_Perfil::RESPONSABLE, self::perfiles($usuarioId), true);
    }

    public static function esGerencia(?int $usuarioId = null): bool
    {
        return in_array(Calendario_Impositivo_Perfil::GERENCIA, self::perfiles($usuarioId), true);
    }

    public static function esColaboradora(?int $usuarioId = null): bool
    {
        return in_array(Calendario_Impositivo_Perfil::COLABORADORA, self::perfiles($usuarioId), true);
    }

    public static function puedeVerMisTareas(): bool
    {
        return can('listar-calendario-impositivo', false)
            || self::esResponsable()
            || self::esColaboradora();
    }

    public static function puedeCerrarTareas(): bool
    {
        return can('cerrar-calendario-impositivo-tarea', false)
            || self::esResponsable();
    }

    public static function puedeCargar(): bool
    {
        return self::esResponsable();
    }

    public static function puedeAdministrar(): bool
    {
        return self::esResponsable();
    }

    public static function puedeVerTablero(): bool
    {
        // Maqueta: Cargar / KPI / Presencialidad solo referente (no gerencia sola).
        return self::esResponsable();
    }

    public static function puedeVerPresencialidad(): bool
    {
        return self::esResponsable();
    }

    public static function puedeVerImpuestos(): bool
    {
        return self::esResponsable();
    }

    public static function puedeCargarDjImpuestos(): bool
    {
        return self::esResponsable();
    }

    public static function puedeEscribirMotivos(): bool
    {
        return self::esResponsable();
    }

    public static function puedeAprobarDemoras(): bool
    {
        return self::esResponsable();
    }

    public static function assertPuede(string $accion): void
    {
        $ok = match ($accion) {
            'mis_tareas' => self::puedeVerMisTareas(),
            'cerrar' => self::puedeCerrarTareas(),
            'cargar' => self::puedeCargar(),
            'admin' => self::puedeAdministrar(),
            'tablero' => self::puedeVerTablero(),
            'presencialidad' => self::puedeVerPresencialidad(),
            'impuestos' => self::puedeVerImpuestos(),
            'impuestos_carga' => self::puedeCargarDjImpuestos(),
            default => false,
        };

        if (! $ok) {
            abort(403, 'No tiene permiso para esta acción del calendario impositivo.');
        }
    }

    public static function nombreUsuario(?Usuario $u): string
    {
        if (! $u) {
            return '—';
        }

        return trim((string) ($u->nombre ?: $u->usuario));
    }
}
