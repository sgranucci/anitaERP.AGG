<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Caja\CompensacionConfig;
use App\Models\Caja\CompensacionFirmante;
use App\Models\Caja\CompensacionMailDestinatario;
use App\Models\Caja\CompensacionUmbral;
use App\Models\Configuracion\Moneda;
use App\Support\Contable\CuentaAutomaticaClaves;
use App\Support\Contable\CuentaAutomaticaResolver;
use App\Support\Seguridad\UsuarioOperativoSupport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parámetros del módulo Compensación cliente-proveedor (por empresa).
 */
final class CompensacionConfigSupport
{
    public const MODO_PUENTE = 'PUENTE';

    public const MODO_DIRECTO = 'DIRECTO';

    public const TIPO_ASIENTO_DEFAULT = 'COMP';

    public const UMBRAL_ARS_PARTIDA = '10000000.0000';

    public const UMBRAL_USD_PARTIDA = '10000.0000';

    public static function clavePuente(): string
    {
        return CuentaAutomaticaClaves::COMPENSACION_PUENTE;
    }

    /**
     * Modo efectivo del asiento: si pidieron PUENTE y no hay cuenta puente,
     * cae a DIRECTO (AR ↔ AP) sin cortar el posteo.
     *
     * @return array{modo:string,fallback_directo:bool,cuenta_puente_id:?int}
     */
    public static function resolverModoAsientoEfectivo(int $empresaId, ?string $modoSolicitado = null): array
    {
        $cfg = self::configParaEmpresa($empresaId);
        $modo = strtoupper(trim((string) ($modoSolicitado
            ?: $cfg->modo_asiento_default
            ?: self::MODO_PUENTE)));
        if (! in_array($modo, [self::MODO_PUENTE, self::MODO_DIRECTO], true)) {
            $modo = self::MODO_PUENTE;
        }

        $puenteId = CuentaAutomaticaResolver::resolverId($empresaId, CuentaAutomaticaClaves::COMPENSACION_PUENTE);
        $tienePuente = $puenteId !== null && (int) $puenteId > 0;

        if ($modo === self::MODO_PUENTE && ! $tienePuente) {
            return [
                'modo' => self::MODO_DIRECTO,
                'fallback_directo' => true,
                'cuenta_puente_id' => null,
            ];
        }

        return [
            'modo' => $modo,
            'fallback_directo' => false,
            'cuenta_puente_id' => $tienePuente ? (int) $puenteId : null,
        ];
    }

    public static function configParaEmpresa(int $empresaId): CompensacionConfig
    {
        $cfg = CompensacionConfig::query()->firstOrNew(['empresa_id' => $empresaId]);
        if (! $cfg->exists) {
            $cfg->fill(self::defaults());
            $cfg->empresa_id = $empresaId;
            $cfg->save();
        }

        return $cfg;
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'modo_asiento_default' => self::MODO_PUENTE,
            'tipo_asiento_abreviatura' => self::TIPO_ASIENTO_DEFAULT,
            'permite_no_vencidas_default' => true,
            'bloquea_si_retencion' => false,
            'permite_anulacion_fisica' => true,
            'anita_reintentos_max' => 3,
            'anita_rollback_duro' => false,
            'mail_activo' => true,
        ];
    }

    /**
     * @return Collection<int, CompensacionUmbral>
     */
    public static function umbralesParaEmpresa(int $empresaId): Collection
    {
        self::asegurarUmbralesPartida($empresaId);

        return CompensacionUmbral::query()
            ->with('moneda:id,nombre,abreviatura')
            ->where('empresa_id', $empresaId)
            ->orderBy('moneda_id')
            ->get();
    }

    public static function asegurarUmbralesPartida(int $empresaId): void
    {
        $arsId = self::monedaIdArs();
        $usdId = self::monedaIdUsd();
        if ($arsId > 0) {
            CompensacionUmbral::query()->firstOrCreate(
                ['empresa_id' => $empresaId, 'moneda_id' => $arsId],
                ['monto_desde' => self::UMBRAL_ARS_PARTIDA],
            );
        }
        if ($usdId > 0) {
            CompensacionUmbral::query()->firstOrCreate(
                ['empresa_id' => $empresaId, 'moneda_id' => $usdId],
                ['monto_desde' => self::UMBRAL_USD_PARTIDA],
            );
        }
    }

    public static function requiereAprobacion(int $empresaId, int $monedaId, float $importe): bool
    {
        self::asegurarUmbralesPartida($empresaId);
        $umbral = CompensacionUmbral::query()
            ->where('empresa_id', $empresaId)
            ->where('moneda_id', $monedaId)
            ->value('monto_desde');
        if ($umbral === null) {
            return false;
        }

        return $importe >= (float) $umbral;
    }

    /**
     * @return Collection<int, CompensacionFirmante>
     */
    public static function firmantesActivos(int $empresaId): Collection
    {
        return CompensacionFirmante::query()
            ->with('usuario:id,nombre,usuario,email')
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->orderBy('orden')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, CompensacionMailDestinatario>
     */
    public static function mailsActivos(int $empresaId): Collection
    {
        return CompensacionMailDestinatario::query()
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->orderBy('email')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{usuario_id?:int|string,orden?:int|string,activo?:bool|int|string}>  $firmantes
     * @param  list<array{email?:string,activo?:bool|int|string}>  $mails
     * @param  list<array{moneda_id?:int|string,monto_desde?:float|string}>  $umbrales
     */
    public static function guardar(
        int $empresaId,
        array $data,
        array $firmantes,
        array $mails,
        array $umbrales,
    ): CompensacionConfig {
        return DB::transaction(function () use ($empresaId, $data, $firmantes, $mails, $umbrales) {
            $cfg = self::configParaEmpresa($empresaId);
            $payload = [
                'modo_asiento_default' => in_array($data['modo_asiento_default'] ?? '', [self::MODO_PUENTE, self::MODO_DIRECTO], true)
                    ? $data['modo_asiento_default']
                    : self::MODO_PUENTE,
                'tipo_asiento_abreviatura' => strtoupper(substr(trim((string) ($data['tipo_asiento_abreviatura'] ?? self::TIPO_ASIENTO_DEFAULT)), 0, 8)) ?: self::TIPO_ASIENTO_DEFAULT,
                'permite_no_vencidas_default' => (bool) ($data['permite_no_vencidas_default'] ?? true),
                'bloquea_si_retencion' => (bool) ($data['bloquea_si_retencion'] ?? false),
                'permite_anulacion_fisica' => (bool) ($data['permite_anulacion_fisica'] ?? true),
                'anita_reintentos_max' => max(1, min(20, (int) ($data['anita_reintentos_max'] ?? 3))),
                'mail_activo' => (bool) ($data['mail_activo'] ?? true),
            ];
            if (Schema::hasColumn('compensacion_config', 'anita_rollback_duro')) {
                $payload['anita_rollback_duro'] = (bool) ($data['anita_rollback_duro'] ?? false);
            }
            $cfg->fill($payload);
            $cfg->save();

            self::sincronizarUmbrales($empresaId, $umbrales);
            self::sincronizarFirmantes($empresaId, $firmantes);
            self::sincronizarMails($empresaId, $mails);

            return $cfg->fresh();
        });
    }

    /**
     * @param  list<array{moneda_id?:int|string,monto_desde?:float|string}>  $umbrales
     */
    private static function sincronizarUmbrales(int $empresaId, array $umbrales): void
    {
        foreach ($umbrales as $fila) {
            $monedaId = (int) ($fila['moneda_id'] ?? 0);
            if ($monedaId <= 0) {
                continue;
            }
            $monto = (float) str_replace(',', '.', (string) ($fila['monto_desde'] ?? 0));
            if ($monto < 0) {
                $monto = 0;
            }
            CompensacionUmbral::query()->updateOrCreate(
                ['empresa_id' => $empresaId, 'moneda_id' => $monedaId],
                ['monto_desde' => $monto],
            );
        }
    }

    /**
     * @param  list<array{usuario_id?:int|string,orden?:int|string,activo?:bool|int|string}>  $firmantes
     */
    private static function sincronizarFirmantes(int $empresaId, array $firmantes): void
    {
        $idsConservar = [];
        $orden = 1;
        foreach ($firmantes as $fila) {
            $usuarioId = (int) ($fila['usuario_id'] ?? 0);
            if ($usuarioId <= 0) {
                continue;
            }
            if (! UsuarioOperativoSupport::esOperativo(
                UsuarioOperativoSupport::query()->whereKey($usuarioId)->first()
            )) {
                continue;
            }
            $activo = filter_var($fila['activo'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $row = CompensacionFirmante::query()->updateOrCreate(
                ['empresa_id' => $empresaId, 'usuario_id' => $usuarioId],
                [
                    'orden' => (int) ($fila['orden'] ?? $orden),
                    'activo' => $activo,
                ],
            );
            $idsConservar[] = (int) $row->id;
            $orden++;
        }

        $query = CompensacionFirmante::query()->where('empresa_id', $empresaId);
        if ($idsConservar !== []) {
            $query->whereNotIn('id', $idsConservar);
        }
        $query->get()->each(static function (CompensacionFirmante $f): void {
            $f->delete();
        });
    }

    /**
     * @param  list<array{email?:string,activo?:bool|int|string}>  $mails
     */
    private static function sincronizarMails(int $empresaId, array $mails): void
    {
        $idsConservar = [];
        foreach ($mails as $fila) {
            $email = strtolower(trim((string) ($fila['email'] ?? '')));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $activo = filter_var($fila['activo'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $row = CompensacionMailDestinatario::query()->updateOrCreate(
                ['empresa_id' => $empresaId, 'email' => $email],
                ['activo' => $activo],
            );
            $idsConservar[] = (int) $row->id;
        }

        $query = CompensacionMailDestinatario::query()->where('empresa_id', $empresaId);
        if ($idsConservar !== []) {
            $query->whereNotIn('id', $idsConservar);
        }
        $query->get()->each(static function (CompensacionMailDestinatario $m): void {
            $m->delete();
        });
    }

    private static function monedaIdArs(): int
    {
        return (int) (Moneda::query()->whereKey(1)->value('id')
            ?? Moneda::query()->where('abreviatura', '$')->value('id')
            ?? 0);
    }

    private static function monedaIdUsd(): int
    {
        return (int) (Moneda::query()->whereKey(2)->value('id')
            ?? Moneda::query()->where('abreviatura', 'U$S')->value('id')
            ?? 0);
    }
}
