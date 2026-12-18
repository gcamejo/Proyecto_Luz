<?php

namespace App\Services;

use App\Models\Clase;
use App\Models\Ciclo;
use App\Models\Inscripcion;
use App\Models\Reserva;
use App\Models\Yoguini;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InscripcionIndividualService
{
    public function enroll(Yoguini $yoguini, Clase $clase)
    {
        return DB::transaction(function () use ($yoguini, $clase) {
            $cycleId = Clase::whereKey($clase->id)->value('ciclo_id');
            $cycle = Ciclo::whereKey($cycleId)->lockForUpdate()->firstOrFail();
            $class = Clase::whereKey($clase->id)->lockForUpdate()->firstOrFail();
            $now = Carbon::now(config('app.timezone'));

            if (!$cycle->activo || $cycle->fecha_fin->lt($now->toDateString())) {
                $this->fail('clase_id', 'This cycle is not open for individual class bookings.');
            }
            if ($cycle->precio_clase_individual === null) {
                $this->fail('clase_id', 'The individual class price has not been configured.');
            }
            if ($class->estado !== 'programada' || !$this->classStartsInFuture($class, $now)) {
                $this->fail('clase_id', 'Only future programmed classes can be booked.');
            }
            if (Reserva::where('user_id', $yoguini->id)->where('clase_id', $class->id)->exists()) {
                $this->fail('clase_id', 'A reservation already exists for this class.');
            }

            $occupied = Reserva::where('clase_id', $class->id)
                ->whereIn('estado', ['reservada', 'asistio'])
                ->count();
            if ($occupied >= $class->cupo) {
                $this->fail('clase_id', 'This class is full.');
            }

            $enrollment = Inscripcion::create([
                'user_id' => $yoguini->id,
                'ciclo_id' => $cycle->id,
                'clase_id' => $class->id,
                'tipo' => 'individual',
                'estado' => 'activa',
                'precio' => $cycle->precio_clase_individual,
            ]);
            Reserva::create([
                'inscripcion_id' => $enrollment->id,
                'user_id' => $yoguini->id,
                'clase_id' => $class->id,
                'tipo' => 'individual',
                'estado' => 'reservada',
            ]);

            app(CargoService::class)->createForIndividualClass($enrollment, $cycle, $class);

            return $enrollment->load(['ciclo', 'clase', 'reservas.clase']);
        });
    }

    private function classStartsInFuture(Clase $class, Carbon $now)
    {
        return Carbon::parse(
            $class->fecha->toDateString().' '.$class->hora_inicio,
            config('app.timezone')
        )->gt($now);
    }

    private function fail($key, $message)
    {
        throw ValidationException::withMessages([$key => [$message]]);
    }
}
