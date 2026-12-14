<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices para consultas lentas de mayor/auditoría:
 * - asiento(numeroasiento, fecha): búsqueda por nro + rango de fechas.
 * - asiento_movimiento(cuentacontable_id, asiento_id): join por cuenta + asiento
 *   (la FK suelta en cada columna no alcanza para el patrón de la auditoría BS.USO).
 */
return new class extends Migration
{
    private const INDEX_ASIENTO_NRO_FECHA = 'asiento_numeroasiento_fecha_idx';

    private const INDEX_MOV_CUENTA_ASIENTO = 'asiento_movimiento_cuenta_asiento_idx';

    public function up(): void
    {
        if (Schema::hasTable('asiento') && ! $this->tieneIndice('asiento', self::INDEX_ASIENTO_NRO_FECHA, ['numeroasiento', 'fecha'])) {
            Schema::table('asiento', function (Blueprint $table) {
                $table->index(['numeroasiento', 'fecha'], self::INDEX_ASIENTO_NRO_FECHA);
            });
        }

        if (Schema::hasTable('asiento_movimiento')
            && ! $this->tieneIndice('asiento_movimiento', self::INDEX_MOV_CUENTA_ASIENTO, ['cuentacontable_id', 'asiento_id'])) {
            Schema::table('asiento_movimiento', function (Blueprint $table) {
                $table->index(['cuentacontable_id', 'asiento_id'], self::INDEX_MOV_CUENTA_ASIENTO);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('asiento') && $this->tieneIndice('asiento', self::INDEX_ASIENTO_NRO_FECHA, ['numeroasiento', 'fecha'])) {
            Schema::table('asiento', function (Blueprint $table) {
                $table->dropIndex(self::INDEX_ASIENTO_NRO_FECHA);
            });
        }

        if (Schema::hasTable('asiento_movimiento')
            && $this->tieneIndice('asiento_movimiento', self::INDEX_MOV_CUENTA_ASIENTO, ['cuentacontable_id', 'asiento_id'])) {
            Schema::table('asiento_movimiento', function (Blueprint $table) {
                $table->dropIndex(self::INDEX_MOV_CUENTA_ASIENTO);
            });
        }
    }

    /**
     * @param  list<string>  $columnas
     */
    private function tieneIndice(string $tabla, string $nombre, array $columnas): bool
    {
        foreach (Schema::getIndexes($tabla) as $indice) {
            if (($indice['name'] ?? '') === $nombre) {
                return true;
            }
            if (($indice['columns'] ?? []) === $columnas) {
                return true;
            }
        }

        return false;
    }
};
