<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PagoIndependiente extends Model
{
    const VIGENTE = 'vigente';
    const ANULADO = 'anulado';

    protected $table = 'pagos_independientes';

    protected $fillable = [
        'nombre', 'actividad_id', 'reserva_id', 'concepto', 'monto', 'fecha_pago',
        'metodo', 'referencia', 'nota', 'registrado_por',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'fecha_pago' => 'date:Y-m-d',
        'anulado_en' => 'datetime',
        'historial_eliminacion' => 'array',
    ];

    public function actividad()
    {
        return $this->belongsTo(Actividade::class, 'actividad_id');
    }

    public function reserva()
    {
        return $this->belongsTo(ActividadReserva::class, 'reserva_id');
    }
}
