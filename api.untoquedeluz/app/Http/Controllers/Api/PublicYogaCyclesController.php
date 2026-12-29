<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ciclo;
use Carbon\Carbon;

class PublicYogaCyclesController extends Controller
{
    public function index()
    {
        return $this->cycles(Ciclo::TIPO_YOGA);
    }

    public function balanceFitboard()
    {
        return $this->cycles(Ciclo::TIPO_BALANCE_FITBOARD);
    }

    private function cycles(string $tipo)
    {
        $now = Carbon::now(config('app.timezone'));
        $futureClasses = function ($query) use ($now) {
            $query->where('estado', 'programada')
                ->where(function ($future) use ($now) {
                    $future->whereDate('fecha', '>', $now->toDateString())
                        ->orWhere(function ($today) use ($now) {
                            $today->whereDate('fecha', $now->toDateString())
                                ->where('hora_inicio', '>', $now->format('H:i:s'));
                        });
                });
        };

        $cycles = Ciclo::query()
            ->where('tipo', $tipo)
            ->where('activo', true)
            ->whereDate('fecha_fin', '>=', $now->toDateString())
            ->whereHas('clases', $futureClasses)
            ->with(['clases' => function ($query) use ($futureClasses) {
                $futureClasses($query);
                $query->withCount(['reservas as ocupados' => function ($reservations) {
                    $reservations->whereIn('estado', ['reservada', 'asistio']);
                }])->orderBy('fecha')->orderBy('hora_inicio');
            }])
            ->orderBy('fecha_inicio')
            ->get();

        return response()->json([
            'cycles' => $cycles->map(function (Ciclo $cycle) use ($tipo) {
                $classes = $cycle->clases->each(function ($class) {
                    $class->setAttribute('disponibles', max(0, $class->cupo - $class->ocupados));
                });

                $data = [
                    'id' => $cycle->id,
                    'nombre' => $cycle->nombre,
                    'descripcion' => $cycle->descripcion,
                    'fecha_inicio' => $cycle->fecha_inicio->toDateString(),
                    'fecha_fin' => $cycle->fecha_fin->toDateString(),
                    'clases_por_semana' => $cycle->clases_por_semana,
                    'hay_lugares' => $classes->contains(function ($class) {
                        return $class->disponibles > 0;
                    }),
                    'horarios' => $classes->groupBy('horario_id')->map(function ($scheduleClasses) {
                        $firstClass = $scheduleClasses->first();

                        return [
                            'dia' => Carbon::parse($firstClass->fecha->toDateString(), config('app.timezone'))
                                ->locale('es')->dayName,
                            'hora_inicio' => substr($firstClass->hora_inicio, 0, 5),
                            'duracion_min' => $firstClass->duracion_min,
                            'hay_lugares' => $scheduleClasses->contains(function ($class) {
                                return $class->disponibles > 0;
                            }),
                        ];
                    })->values(),
                ];

                if ($tipo === Ciclo::TIPO_BALANCE_FITBOARD) {
                    $data['precio'] = $cycle->cuotaActual();
                    $data['proxima_cuota'] = $cycle->proximaCuota();
                    $data['precio_clase_individual'] = $cycle->precio_clase_individual;
                    $data['clases'] = $classes->map(function ($class) {
                        return [
                            'id' => $class->id,
                            'fecha' => $class->fecha->toDateString(),
                            'hora_inicio' => substr($class->hora_inicio, 0, 5),
                            'duracion_min' => $class->duracion_min,
                            'disponibles' => $class->disponibles,
                        ];
                    })->values();
                }

                return $data;
            })->values(),
        ]);
    }
}