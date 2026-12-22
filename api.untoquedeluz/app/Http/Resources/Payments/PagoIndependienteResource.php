<?php

namespace App\Http\Resources\Payments;

use Illuminate\Http\Resources\Json\JsonResource;

class PagoIndependienteResource extends JsonResource
{
    public function toArray($request)
    {
        $reserva = $this->reserva;
        $encuentro = $reserva?->encuentro;

        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'actividad_id' => $this->actividad_id,
            'reserva_id' => $this->reserva_id,
            'concepto' => $this->concepto,
            'monto' => $this->monto,
            'fecha_pago' => $this->fecha_pago->toDateString(),
            'metodo' => $this->metodo,
            'referencia' => $this->referencia,
            'nota' => $this->nota,
            'historial_eliminacion' => $this->historial_eliminacion ?? [],
            'estado' => $this->estado,
            'registrado_por' => $this->registrado_por,
            'anulado_en' => $this->anulado_en?->toIso8601String(),
            'anulado_por' => $this->anulado_por,
            'motivo_anulacion' => $this->motivo_anulacion,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'actividad' => $this->actividad ? [
                'id' => $this->actividad->id,
                'titulo' => $this->actividad->titulo,
            ] : null,
            'reserva' => $reserva ? [
                'id' => $reserva->id,
                'email' => $reserva->email,
                'estado' => $reserva->estado,
                'encuentro' => $encuentro ? [
                    'id' => $encuentro->id,
                    'fecha' => $encuentro->fecha,
                    'hora_inicio' => substr($encuentro->hora_inicio, 0, 5),
                ] : null,
            ] : null,
        ];
    }
}
