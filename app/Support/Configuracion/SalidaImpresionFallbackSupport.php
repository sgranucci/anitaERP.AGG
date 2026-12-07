<?php

namespace App\Support\Configuracion;

use App\Models\Configuracion\Salida;
use App\Models\Configuracion\UsoSalidaImpresora;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Impresoras alternativas cuando falla la salida configurada (mismo uso / uso del programa).
 */
class SalidaImpresionFallbackSupport
{
    /**
     * @return Collection<int, Salida>
     */
    public static function alternativasPorMismoUso(Salida $fallida, ?string $programa = null): Collection
    {
        $fallida->loadMissing('usoSalidaImpresoras');
        $programa = SeteoSalidaProgramaSupport::resolver($programa);

        if ($fallida->esUsoGenerico()) {
            return self::excluirSinImpresion(Salida::query())
                ->with(['ubicacionImpresora', 'usoSalidaImpresoras'])
                ->whereKeyNot($fallida->id)
                ->whereDoesntHave('usoSalidaImpresoras')
                ->orderBy('nombre')
                ->get();
        }

        $usosFallida = $fallida->usoSalidaImpresoras;
        $usosPrograma = $usosFallida->filter(
            fn (UsoSalidaImpresora $uso) => self::usoAplicaAPrograma($uso, $programa)
        );

        $usosReferencia = $usosPrograma->isNotEmpty() ? $usosPrograma : $usosFallida;
        $usoIds = $usosReferencia->pluck('id')->all();

        if ($usoIds === []) {
            return collect();
        }

        $usoIdsPrograma = $usosPrograma->pluck('id')->all();

        return self::excluirSinImpresion(Salida::query())
            ->with(['ubicacionImpresora', 'usoSalidaImpresoras'])
            ->whereKeyNot($fallida->id)
            ->whereHas('usoSalidaImpresoras', function (Builder $q) use ($usoIds) {
                $q->whereIn('uso_salida_impresora.id', $usoIds);
            })
            ->orderBy('nombre')
            ->get()
            ->sortBy(function (Salida $candidata) use ($usoIdsPrograma) {
                $prioridad = $usoIdsPrograma !== []
                    && $candidata->usoSalidaImpresoras->pluck('id')->intersect($usoIdsPrograma)->isNotEmpty()
                    ? '0'
                    : '1';

                return $prioridad.mb_strtolower((string) $candidata->nombre);
            })
            ->values();
    }

    /**
     * Una salida «Sin impresión» no es cola alternativa de otra impresora.
     */
    private static function excluirSinImpresion(Builder $query): Builder
    {
        if (Schema::hasColumn('salida', 'sin_impresion')) {
            $query->where('sin_impresion', false);
        }
        if (Schema::hasColumn('salida', 'envio_mail')) {
            $query->where('envio_mail', false);
        }

        return $query;
    }

    public static function comandoImpresionValido(?Salida $salida): bool
    {
        return self::comandoPdfCompatible($salida);
    }

    /**
     * Comandos de PDF / ticket a cola: un solo %s (ruta del archivo).
     * Excluye emisión OT (imp_otr %s %s COLA) y plantillas con más marcadores.
     */
    public static function comandoPdfCompatible(?Salida $salida): bool
    {
        if (! $salida instanceof Salida || $salida->esSinImpresion() || $salida->esEnvioMail()) {
            return false;
        }

        $comando = trim((string) $salida->comando);
        if ($comando === '') {
            return false;
        }

        return self::cantidadMarcadoresSprintf($comando) === 1;
    }

    /**
     * Cantidad de %s / %d / etc. de sprintf (ignora %%).
     */
    public static function cantidadMarcadoresSprintf(string $plantilla): int
    {
        if (preg_match_all('/%(?!%)/', $plantilla, $m) === false) {
            return 0;
        }

        return count($m[0]);
    }

    private static function usoAplicaAPrograma(UsoSalidaImpresora $uso, string $programa): bool
    {
        $destinos = array_values(array_filter((array) ($uso->programas_destino ?? [])));

        if ($destinos === []) {
            return false;
        }

        foreach (SalidaParaProgramaSupport::codigosCoincidentesPrograma($programa) as $codigo) {
            if (in_array($codigo, $destinos, true)) {
                return true;
            }
        }

        return false;
    }
}
