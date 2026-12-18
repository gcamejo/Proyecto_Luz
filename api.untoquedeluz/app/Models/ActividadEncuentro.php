<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActividadEncuentro extends Model
{
    protected $table = 'actividad_encuentros';
    protected $fillable = ['fecha', 'hora_inicio', 'cupo', 'precio', 'sena', 'estado'];
    protected $casts = ['precio' => 'decimal:2', 'sena' => 'decimal:2'];

    public function actividad()
    {
        return $this->belongsTo(Actividade::class, 'actividad_id');
    }

    public function reservas()
    {
        return $this->hasMany(ActividadReserva::class, 'encuentro_id');
    }

    public function reservasActivas()
    {
        return $this->reservas()->whereIn('estado', ['pendiente_sena', 'confirmada']);
    }
}
