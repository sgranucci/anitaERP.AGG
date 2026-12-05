<?php

namespace App\Models\Caja;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompensacionArchivo extends Model
{
    protected $table = 'compensacion_archivo';

    protected $fillable = [
        'compensacion_id',
        'nombrearchivo',
        'mime',
        'size',
    ];

    public function compensacion(): BelongsTo
    {
        return $this->belongsTo(Compensacion::class, 'compensacion_id');
    }

    public function storagePath(): string
    {
        return 'public/archivos/compensacion/'.$this->compensacion_id.'/'.$this->nombrearchivo;
    }
}
