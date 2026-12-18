<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActividadReserva extends Model
{
    protected $table = 'actividad_reservas';
    protected $guarded = [];
    protected $casts = ['precio' => 'decimal:2', 'sena' => 'decimal:2', 'privacidad_aceptada_en' => 'datetime'];

    public function encuentro()
    {
        return $this->belongsTo(ActividadEncuentro::class, 'encuentro_id');
    }
}
