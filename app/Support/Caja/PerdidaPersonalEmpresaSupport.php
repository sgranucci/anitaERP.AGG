<?php

declare(strict_types=1);

namespace App\Support\Caja;

use App\Models\Configuracion\Empresa;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Carga de pérdidas de personal en AGG: tesorería elige Biyemas, Kandiko o Rebisco
 * aunque el usuario tenga una sola empresa asignada. El empleado entra si es de
 * esa empresa o si cuenta en ella (cuenta_empresa_id), p. ej. Kandiko trabajando
 * en Biyemas.
 */
final class PerdidaPersonalEmpresaSupport
{
    /** Códigos Anita/ERP de las tres empresas operativas. */
    public const CODIGOS_OPERATIVOS_AGG = ['1', '2', '3'];

    public static function aplicaTresEmpresas(): bool
    {
        return EntornoEmpresaSupport::esAgg();
    }

    /**
     * @return Collection<int, Empresa>
     */
    public static function empresas(): Collection
    {
        if (! self::aplicaTresEmpresas()) {
            return app(EmpresaRepositoryInterface::class)->allFiltrado();
        }

        return Empresa::query()
            ->whereIn('codigo', self::CODIGOS_OPERATIVOS_AGG)
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<int>
     */
    public static function ids(): array
    {
        return self::empresas()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public static function empresaIdPermitida(int $empresaId): bool
    {
        if ($empresaId <= 0) {
            return false;
        }

        if (! self::aplicaTresEmpresas()) {
            return app(EmpresaRepositoryInterface::class)->empresaIdPermitida($empresaId);
        }

        return in_array($empresaId, self::ids(), true);
    }

    /**
     * Empresa preseleccionada en el alta: la del usuario si tiene una sola asignada.
     * Con varias (o sin asignación) devuelve 0 y el operador elige.
     */
    public static function empresaIdDefaultUsuario(): int
    {
        $asignadas = array_values(array_unique(array_map(
            'intval',
            app(EmpresaRepositoryInterface::class)->traeEmpresasAsignadas(),
        )));

        if (count($asignadas) !== 1 || ! self::empresaIdPermitida($asignadas[0])) {
            return 0;
        }

        return $asignadas[0];
    }

    public static function empleadoAplicaAEmpresa(
        int $empleadoEmpresaId,
        ?int $cuentaEmpresaId,
        int $empresaValeId,
    ): bool {
        if ($empresaValeId <= 0 || $empleadoEmpresaId <= 0) {
            return false;
        }

        if ($empleadoEmpresaId === $empresaValeId) {
            return true;
        }

        if (! self::aplicaTresEmpresas()) {
            return false;
        }

        $ids = self::ids();
        if (! in_array($empleadoEmpresaId, $ids, true) || ! in_array($empresaValeId, $ids, true)) {
            return false;
        }

        return (int) $cuentaEmpresaId === $empresaValeId;
    }

    /**
     * @param  Builder<Empleado_Sueldos>  $query
     * @return Builder<Empleado_Sueldos>
     */
    public static function aplicarFiltroEmpleado(Builder $query, int $empresaValeId): Builder
    {
        if ($empresaValeId <= 0) {
            return $query->whereRaw('1 = 0');
        }

        if (! self::aplicaTresEmpresas()) {
            return $query->where('empresa_id', $empresaValeId);
        }

        $ids = self::ids();

        return $query
            ->whereIn('empresa_id', $ids)
            ->where(function (Builder $q) use ($empresaValeId) {
                $q->where('empresa_id', $empresaValeId)
                    ->orWhere('cuenta_empresa_id', $empresaValeId);
            });
    }
}
