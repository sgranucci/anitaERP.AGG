<?php

namespace App\Models\Stock;

use App\ApiAnita;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use RuntimeException;

class Material extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['nombre', 'codigo', 'formula'];

    protected $table = 'material';

    protected $tableAnita = 'marmae';

    protected $keyField = 'marm_marca';

    public function sincronizarConAnita()
    {
        $apiAnita = new ApiAnita();
        $data = ['acc' => 'list', 'campos' => $this->keyField, 'tabla' => $this->tableAnita];
        $dataAnita = json_decode($apiAnita->apiCall($data));

        $datosLocalArray = [];
        foreach (Material::all() as $value) {
            $datosLocalArray[] = self::codigoAnita((string) $value->codigo);
        }

        foreach ($dataAnita as $value) {
            $codigoAnita = self::codigoAnita((string) ($value->{$this->keyField} ?? ''));
            if ($codigoAnita === '' || in_array($codigoAnita, $datosLocalArray, true)) {
                continue;
            }
            $this->traerRegistroDeAnita($codigoAnita);
            $datosLocalArray[] = $codigoAnita;
        }
    }

    public function traerRegistroDeAnita($key)
    {
        $fila = $this->leerAnitaPorCodigo((string) $key);
        if ($fila === null) {
            return;
        }

        Material::create([
            'nombre' => trim((string) ($fila->marm_desc ?? '')),
            'codigo' => ltrim((string) $fila->marm_marca, '0'),
            'formula' => $fila->marm_formula,
        ]);
    }

    /**
     * @return object{marm_marca:string,marm_desc:string,marm_formula:string}|null
     */
    public function leerAnitaPorCodigo(string $codigo): ?object
    {
        $codigoAnita = self::codigoAnita($codigo);
        if ($codigoAnita === '') {
            return null;
        }

        $apiAnita = new ApiAnita();
        $raw = $apiAnita->apiCall([
            'acc' => 'list',
            'tabla' => $this->tableAnita,
            'campos' => 'marm_marca,marm_desc,marm_formula',
            'whereArmado' => " WHERE ".$this->keyField." = '".$codigoAnita."' ",
        ]);
        $err = ApiAnita::extraerMensajeError($raw === null ? null : (string) $raw);
        if ($err !== null) {
            throw new RuntimeException('No se pudo leer el material en Anita: '.$err);
        }

        $filas = json_decode((string) $raw);
        if (! is_array($filas) || $filas === []) {
            return null;
        }

        return $filas[0];
    }

    public function guardarAnita($request)
    {
        $apiAnita = new ApiAnita();
        $apiAnita->apiCallEscritura([
            'tabla' => $this->tableAnita,
            'acc' => 'insert',
            'campos' => ' marm_marca, marm_desc, marm_formula ',
            'valores' => " '".self::codigoAnita((string) $request->codigo)."', '"
                .self::escAnita((string) $request->nombre)."', '"
                .self::escAnita((string) ($request->formula ?? ''))."' ",
        ], 'marmae insert');
    }

    public function actualizarAnita($request)
    {
        $codigo = self::codigoAnita((string) $request->codigo);
        $apiAnita = new ApiAnita();
        $apiAnita->apiCallEscritura([
            'acc' => 'update',
            'tabla' => $this->tableAnita,
            'valores' => " marm_desc = '".self::escAnita((string) $request->nombre)
                ."' , marm_formula = '".self::escAnita((string) ($request->formula ?? ''))."' ",
            'whereArmado' => " WHERE marm_marca = '".$codigo."' ",
        ], 'marmae update', exigirFilasAfectadas: true);
    }

    public function eliminarAnita($codigo)
    {
        $codigoAnita = self::codigoAnita((string) $codigo);
        $apiAnita = new ApiAnita();
        $apiAnita->apiCallEscritura([
            'acc' => 'delete',
            'tabla' => $this->tableAnita,
            'whereArmado' => " WHERE marm_marca = '".$codigoAnita."' ",
        ], 'marmae delete');
    }

    public static function codigoAnita(string $codigo): string
    {
        $digits = preg_replace('/\D+/', '', $codigo) ?? '';
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return '';
        }

        return str_pad($digits, 8, '0', STR_PAD_LEFT);
    }

    public static function descripcionAnitaVacia(?object $fila): bool
    {
        if ($fila === null) {
            return true;
        }

        return trim((string) ($fila->marm_desc ?? '')) === '';
    }

    private static function escAnita(string $valor): string
    {
        return str_replace("'", "''", $valor);
    }
}
