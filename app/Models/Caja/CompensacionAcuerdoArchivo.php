<?php

namespace App\Models\Caja;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompensacionAcuerdoArchivo extends Model
{
    protected $table = 'compensacion_acuerdo_archivo';

    protected $fillable = [
        'acuerdo_id',
        'nombrearchivo',
        'mime',
        'size',
    ];

    public function acuerdo(): BelongsTo
    {
        return $this->belongsTo(CompensacionAcuerdo::class, 'acuerdo_id');
    }

    public function storagePath(): string
    {
        return 'public/archivos/compensacion_acuerdo/'.$this->acuerdo_id.'/'.$this->nombrearchivo;
    }
}
