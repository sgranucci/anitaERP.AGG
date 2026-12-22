<?php

namespace App\Models\Stock;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\ApiAnita;
use App\Models\Stock\Articulo;
use OwenIt\Auditing\Contracts\Auditable;

class Fondo extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['nombre','articulo_id', 'codigo'];
    protected $table = 'fondo';
    protected $keyField = 'fon_fondo';

    public function articulos()
    {
        return $this->belongsTo(Articulo::class, 'articulo_id');
    }

    public function sincronizarConAnita(){
        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'list', 'campos' => $this->keyField, 'tabla' => $this->table );
        $dataAnita = json_decode($apiAnita->apiCall($data));

        $datosLocal = Fondo::all();
        $datosLocalArray = [];
        foreach ($datosLocal as $value) {
            $datosLocalArray[] = $value->{$this->keyField};
        }
        
        foreach ($dataAnita as $value) {
            if (!in_array($value->{$this->keyField}, $datosLocalArray)) {
                $this->traerRegistroDeAnita($value->{$this->keyField});
            }
        }
    }

    public function traerRegistroDeAnita($key){
        $apiAnita = new ApiAnita();
        $data = array( 
            'acc' => 'list', 'tabla' => $this->table, 
            'campos' => '
                fon_fondo,
				fon_desc,
				fon_articulo
            ' , 
            'whereArmado' => " WHERE ".$this->keyField." = '".$key."' " 
        );
        $dataAnita = json_decode($apiAnita->apiCall($data));

        if (count($dataAnita) > 0) {
            $data = $dataAnita[0];
			$sku = ltrim($data->fon_articulo, '0');
			// Lee el articulo para sacar el id
			$id = Articulo::select('id')->where('sku', '=', $sku)->first();

			if (!$id)
				$articulo_id = 0;
			else 
				$articulo_id = $id->id;

            Fondo::create([
                "id" => $key,
				"nombre" => $data->fon_desc,
				"articulo_id" => $articulo_id,
				"codigo" => $data->{$this->keyField}
            ]);
        }
    }

	public function guardarAnita($request, $id, $sku, $codigo) {
        $codigo = (int) $codigo;
        if ($codigo < 1) {
            throw new \RuntimeException('El código de fondo Anita tiene que ser mayor a 0.');
        }

        $apiAnita = new ApiAnita();
        $nombre = str_replace("'", "''", (string) $request->nombre);
        $skuAnita = str_pad(trim((string) $sku), 13, '0', STR_PAD_LEFT);

        $data = array( 'tabla' => 'fondo', 'acc' => 'insert',
            'campos' => ' fon_fondo, fon_desc, fon_articulo ',
            'valores' => " ".$codigo.", '".$nombre."', '".$skuAnita."'"
        );
        $apiAnita->apiCallEscritura($data);
	}

	public function actualizarAnita($request, $id, $sku, $codigo) {
        $codigo = (int) $codigo;
        if ($codigo < 1) {
            throw new \RuntimeException('El fondo no tiene código Anita; no se actualiza Informix.');
        }

        $apiAnita = new ApiAnita();
        $nombre = str_replace("'", "''", (string) $request->nombre);
        $skuAnita = str_pad(trim((string) $sku), 13, '0', STR_PAD_LEFT);
		$data = array( 'acc' => 'update', 'tabla' => 'fondo', 'valores' => " fon_desc = '".
					$nombre."', fon_articulo = '".$skuAnita."' ", 'whereArmado' => " WHERE fon_fondo = ".$codigo." " );
        $apiAnita->apiCallEscritura($data);
	}

	public function eliminarAnita($id) {
        $codigo = (int) $id;
        if ($codigo < 1) {
            return;
        }

        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'delete', 'tabla' => 'fondo', 'whereArmado' => " WHERE fon_fondo = ".$codigo." " );
        $apiAnita->apiCallEscritura($data);
	}
}
