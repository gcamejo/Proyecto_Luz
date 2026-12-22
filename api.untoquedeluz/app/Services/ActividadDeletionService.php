<?php

namespace App\Services;

use App\Models\Actividade;
use App\Models\ActividadEncuentro;
use App\Models\ActividadReserva;
use App\Models\PagoIndependiente;
use Illuminate\Support\Facades\DB;

class ActividadDeletionService
{
    // All writers acquire the parent/encounter locks in this order.
    private function dependencies($id): array
    {
        $actividad = Actividade::whereKey($id)->lockForUpdate()->firstOrFail();
        $encuentros = ActividadEncuentro::where('actividad_id', $id)->orderBy('id')->lockForUpdate()->get();
        $reservas = ActividadReserva::whereIn('encuentro_id', $encuentros->modelKeys())
            ->orderBy('id')->lockForUpdate()->get();
        $pagos = PagoIndependiente::where(function ($query) use ($id, $reservas) {
            $query->where('actividad_id', $id)->orWhereIn('reserva_id', $reservas->modelKeys());
        })->orderBy('id')->lockForUpdate()->get();

        return [$actividad, $encuentros, $reservas, $pagos];
    }

    public function impact($id): array
    {
        return DB::transaction(function () use ($id) {
            [, , $reservas, $pagos] = $this->dependencies($id);
            $pagos->load(['actividad:id,titulo', 'reserva:id,encuentro_id,email,estado', 'reserva.encuentro:id,fecha,hora_inicio']);

            return [
                'reservas_activas' => $reservas->whereIn('estado', ['pendiente_sena', 'confirmada'])->count(),
                'pagos' => $pagos,
            ];
        }, 3);
    }

    public function delete($id, array $decisiones): Actividade
    {
        return DB::transaction(function () use ($id, $decisiones) {
            [$actividad, $encuentros, $reservas, $pagos] = $this->dependencies($id);
            // Fail closed on any unknown state, too: only cancelled bookings may be deleted.
            if ($reservas->contains(fn ($reserva) => $reserva->estado !== 'cancelada')) {
                abort(409, 'No se puede eliminar la actividad: hay reservas no canceladas.');
            }

            $actual = $pagos->modelKeys();
            $elegidos = array_map(fn ($decision) => (int) $decision['id'], $decisiones);
            sort($actual);
            sort($elegidos);
            if ($actual !== $elegidos) {
                abort(409, 'La lista de pagos cambió o está incompleta; consulte el impacto nuevamente.');
            }
            $porId = collect($decisiones)->keyBy('id');
            $reservasPorId = $reservas->keyBy('id');
            $encuentrosPorId = $encuentros->keyBy('id');

            foreach ($pagos as $pago) {
                if ($porId[$pago->id]['eliminar']) {
                    $pago->delete();
                    continue;
                }

                $reserva = $reservasPorId->get($pago->reserva_id);
                $encuentro = $reserva ? $encuentrosPorId->get($reserva->encuentro_id) : null;
                $historial = $pago->historial_eliminacion ?? [];
                $historial[] = [
                    'actividad' => ['id' => $actividad->id, 'titulo' => $actividad->titulo],
                    'reserva' => $reserva ? [
                        'id' => $reserva->id, 'user_id' => $reserva->user_id,
                        'email' => $reserva->email, 'telefono' => $reserva->telefono,
                        'estado' => $reserva->estado, 'precio' => $reserva->precio, 'sena' => $reserva->sena,
                        'encuentro' => [
                            'id' => $encuentro->id, 'fecha' => $encuentro->fecha,
                            'hora_inicio' => substr($encuentro->hora_inicio, 0, 5),
                        ],
                    ] : null,
                    'concepto' => $pago->concepto ?: ($actividad->titulo ?: 'Actividad #'.$actividad->id),
                ];
                $pago->historial_eliminacion = $historial;
                if ((int) $pago->actividad_id === (int) $actividad->id) {
                    $pago->actividad_id = null;
                }
                if ($reserva) {
                    $pago->reserva_id = null;
                }
                $pago->save();
            }

            ActividadReserva::whereIn('id', $reservas->modelKeys())->delete();
            ActividadEncuentro::whereIn('id', $encuentros->modelKeys())->delete();
            $actividad->delete();

            return $actividad;
        }, 3);
    }
}
