<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Actividade extends Model
{
    use HasFactory, Notifiable, HasApiTokens;

    public $timestamps = false;

    protected $fillable = [
        'urlImagen',
        'titulo',
        'descripcion',
        'horarios'
    ];

    public function encuentros()
    {
        return $this->hasMany(ActividadEncuentro::class, 'actividad_id');
    }
}
