<?php

use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\DepmaeCanalSupport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ferli: motivos de NC mostrador fábrica → depósito destino.
 * Depósitos PDISC / PDONA + disponible_venta en depmae + motivo en venta.
 */
return new class extends Migration
{
    private const CODIGO_DISC = 'PDISC';

    private const CODIGO_DONA = 'PDONA';

    public function up(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        if (Schema::hasTable('depmae') && ! Schema::hasColumn('depmae', 'disponible_venta')) {
            Schema::table('depmae', function (Blueprint $table) {
                $table->boolean('disponible_venta')->default(true);
            });
        }

        if (Schema::hasTable('motivo_devolucion')) {
            if (! Schema::hasColumn('motivo_devolucion', 'aplica_fabrica')) {
                Schema::table('motivo_devolucion', function (Blueprint $table) {
                    $table->boolean('aplica_fabrica')->default(false);
                });
            }
            if (! Schema::hasColumn('motivo_devolucion', 'deposito_id')) {
                Schema::table('motivo_devolucion', function (Blueprint $table) {
                    $table->unsignedBigInteger('deposito_id')->nullable();
                    $table->foreign('deposito_id', 'fk_motivo_dev_deposito')
                        ->references('id')->on('depmae')->onDelete('restrict');
                });
            }
        }

        if (Schema::hasTable('venta') && ! Schema::hasColumn('venta', 'motivo_devolucion_id')) {
            Schema::table('venta', function (Blueprint $table) {
                $table->unsignedBigInteger('motivo_devolucion_id')->nullable();
                $table->foreign('motivo_devolucion_id', 'fk_venta_motivo_devolucion')
                    ->references('id')->on('motivo_devolucion')->onDelete('restrict');
            });
        }

        $empresaId = (int) (DB::table('empresa')->orderBy('id')->value('id') ?? 0);
        if ($empresaId <= 0 || ! Schema::hasTable('depmae')) {
            return;
        }

        $ahora = now();
        $idDisc = $this->asegurarDeposito(
            self::CODIGO_DISC,
            'Pares discontinuos',
            $empresaId,
            true,
            $ahora
        );
        $idDona = $this->asegurarDeposito(
            self::CODIGO_DONA,
            'Pares en donacion',
            $empresaId,
            false,
            $ahora
        );

        if (! Schema::hasTable('motivo_devolucion')) {
            return;
        }

        $this->asegurarMotivoFabrica(
            'fabrica_stock',
            'Reingreso a stock',
            null,
            200,
            $ahora
        );
        $this->asegurarMotivoFabrica(
            'fabrica_discontinuos',
            'Pares discontinuos',
            $idDisc > 0 ? $idDisc : null,
            210,
            $ahora
        );
        $this->asegurarMotivoFabrica(
            'fabrica_donacion',
            'Pares en donacion',
            $idDona > 0 ? $idDona : null,
            220,
            $ahora
        );
    }

    public function down(): void
    {
        if (! EntornoEmpresaSupport::esFerli()) {
            return;
        }

        if (Schema::hasTable('venta') && Schema::hasColumn('venta', 'motivo_devolucion_id')) {
            Schema::table('venta', function (Blueprint $table) {
                try {
                    $table->dropForeign('fk_venta_motivo_devolucion');
                } catch (\Throwable) {
                }
                $table->dropColumn('motivo_devolucion_id');
            });
        }

        if (Schema::hasTable('motivo_devolucion')) {
            DB::table('motivo_devolucion')
                ->whereIn('codigo', ['fabrica_stock', 'fabrica_discontinuos', 'fabrica_donacion'])
                ->delete();

            if (Schema::hasColumn('motivo_devolucion', 'deposito_id')) {
                Schema::table('motivo_devolucion', function (Blueprint $table) {
                    try {
                        $table->dropForeign('fk_motivo_dev_deposito');
                    } catch (\Throwable) {
                    }
                    $table->dropColumn('deposito_id');
                });
            }
            if (Schema::hasColumn('motivo_devolucion', 'aplica_fabrica')) {
                Schema::table('motivo_devolucion', function (Blueprint $table) {
                    $table->dropColumn('aplica_fabrica');
                });
            }
        }

        if (Schema::hasTable('depmae')) {
            DB::table('depmae')->whereIn('codigo', [self::CODIGO_DISC, self::CODIGO_DONA])->delete();
            if (Schema::hasColumn('depmae', 'disponible_venta')) {
                Schema::table('depmae', function (Blueprint $table) {
                    $table->dropColumn('disponible_venta');
                });
            }
        }
    }

    private function asegurarDeposito(
        string $codigo,
        string $nombre,
        int $empresaId,
        bool $disponibleVenta,
        $ahora
    ): int {
        $existente = DB::table('depmae')->where('codigo', $codigo)->where('empresa_id', $empresaId)->first();
        if ($existente) {
            $update = ['nombre' => $nombre, 'canal' => DepmaeCanalSupport::FABRICA, 'updated_at' => $ahora];
            if (Schema::hasColumn('depmae', 'disponible_venta')) {
                $update['disponible_venta'] = $disponibleVenta;
            }
            DB::table('depmae')->where('id', $existente->id)->update($update);

            return (int) $existente->id;
        }

        $fila = [
            'codigo' => $codigo,
            'nombre' => $nombre,
            'tipodeposito' => 'N',
            'empresa_id' => $empresaId,
            'canal' => DepmaeCanalSupport::FABRICA,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ];
        if (Schema::hasColumn('depmae', 'disponible_venta')) {
            $fila['disponible_venta'] = $disponibleVenta;
        }

        return (int) DB::table('depmae')->insertGetId($fila);
    }

    private function asegurarMotivoFabrica(
        string $codigo,
        string $nombre,
        ?int $depositoId,
        int $orden,
        $ahora
    ): void {
        $existente = DB::table('motivo_devolucion')->where('codigo', $codigo)->first();
        $fila = [
            'nombre' => $nombre,
            'vuelve_stock' => true,
            'activo' => true,
            'orden' => $orden,
            'aplica_fabrica' => true,
            'deposito_id' => $depositoId,
            'updated_at' => $ahora,
        ];
        if ($existente) {
            DB::table('motivo_devolucion')->where('id', $existente->id)->update($fila);

            return;
        }

        DB::table('motivo_devolucion')->insert(array_merge($fila, [
            'codigo' => $codigo,
            'created_at' => $ahora,
        ]));
    }
};
