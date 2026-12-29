<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CicloCuota extends Model
{
    protected $table = 'ciclo_cuotas';

    protected $fillable = ['ciclo_id', 'desde', 'precio'];

    protected $casts = ['desde' => 'date:Y-m-d', 'precio' => 'decimal:2'];
}
