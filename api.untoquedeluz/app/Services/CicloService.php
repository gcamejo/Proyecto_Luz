<?php

namespace App\Services;

use App\Models\Ciclo;
use App\Models\Clase;
use App\Models\Horario;
use App\Models\Reserva;
use App\Services\GenerateCycleClasses;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CicloService
{
    private $generator;

    public function __construct(GenerateCycleClasses $generator)
    {
        $this->generator = $generator;
    }

    public function all()
    {
        return Ciclo::with('horarios', 'cuotas')->withCount([
            'clases',
            'inscripciones',
            'clases as clases_programadas_count' => function ($query) {
                $query->where('estado', 'programada');
            },
        ])->orderByDesc('fecha_inicio')->get()->each(function ($ciclo) {
            $this->presentFee($ciclo);
        });
    }

    // La API expone en `precio` la cuota vigente y en `proxima_cuota` el aumento programado.
    private function presentFee(Ciclo $ciclo): Ciclo
    {
        $ciclo->setAttribute('proxima_cuota', $ciclo->proximaCuota());
        $ciclo->setAttribute('precio', $ciclo->cuotaActual());

        return $ciclo->makeHidden('cuotas');
    }

    public function create(array $attributes)
    {
        return DB::transaction(function () use ($attributes) {
            $scheduleIds = $this->lockActiveSchedules($attributes['horario_ids']);
            $this->validateScheduleCount($scheduleIds, $attributes['clases_por_semana']);
            unset($attributes['horario_ids']);

            $ciclo = Ciclo::create($attributes);
            $ciclo->horarios()->sync($scheduleIds);

            return $ciclo->load('horarios');
        });
    }

    public function show(Ciclo $ciclo)
    {
        return $this->presentFee($ciclo->load('horarios')->loadCount(['clases', 'inscripciones']));
    }

    public function update(Ciclo $ciclo, array $attributes)
    {
        return DB::transaction(function () use ($ciclo, $attributes) {
            $ciclo = Ciclo::whereKey($ciclo->id)->lockForUpdate()->firstOrFail();
            $start = Carbon::parse($attributes['fecha_inicio'] ?? $ciclo->fecha_inicio->toDateString());
            $end = Carbon::parse($attributes['fecha_fin'] ?? $ciclo->fecha_fin->toDateString());
            $currentScheduleIds = $ciclo->horarios()->orderBy('horarios.id')->pluck('horarios.id')->map(function ($id) {
                return (int) $id;
            })->all();
            $scheduleIds = array_key_exists('horario_ids', $attributes)
                ? $this->lockActiveSchedules($attributes['horario_ids'])
                : $currentScheduleIds;
            $weeklyClasses = (int) ($attributes['clases_por_semana'] ?? $ciclo->clases_por_semana);

            if ((array_key_exists('horario_ids', $attributes) || array_key_exists('clases_por_semana', $attributes))
                && count($scheduleIds) !== $weeklyClasses) {
                $this->fail('horario_ids', 'Select exactly the number of weekly classes required by this cycle.');
            }
            if ($end->lt($start)) {
                throw ValidationException::withMessages([
                    'fecha_fin' => ['The cycle end date must be on or after its start date.'],
                ]);
            }

            if ($ciclo->clases()->exists()) {
                if ($scheduleIds !== $currentScheduleIds) {
                    $this->fail('horario_ids', 'Cycle schedules cannot change after classes have been generated.');
                }
                foreach (['fecha_inicio', 'fecha_fin', 'clases_por_semana'] as $field) {
                    $currentValue = in_array($field, ['fecha_inicio', 'fecha_fin'], true)
                        ? $ciclo->{$field}->toDateString()
                        : (string) $ciclo->{$field};
                    if (array_key_exists($field, $attributes) && (string) $attributes[$field] !== $currentValue) {
                        throw ValidationException::withMessages([
                            $field => ['Cycle dates and weekly class count cannot change after classes have been generated.'],
                        ]);
                    }
                }
            }

            unset($attributes['horario_ids']);
            if (array_key_exists('precio', $attributes)
                && ($ciclo->cuotas()->exists() || $ciclo->inscripciones()->exists())) {
                if (Money::cents($attributes['precio']) !== Money::cents($ciclo->cuotaActual())) {
                    $this->fail('precio', 'Para cambiar la cuota usá «Actualizar cuota».');
                }
                unset($attributes['precio']);
            }
            $ciclo->update($attributes);
            if (array_key_exists('horario_ids', $attributes) || $scheduleIds !== $currentScheduleIds) {
                $ciclo->horarios()->sync($scheduleIds);
            }

            return $this->presentFee($ciclo->fresh()->load('horarios')->loadCount(['clases', 'inscripciones']));
        });
    }

    public function delete(Ciclo $ciclo)
    {
        return DB::transaction(function () use ($ciclo) {
            $ciclo = Ciclo::whereKey($ciclo->id)->lockForUpdate()->firstOrFail();
            if ($ciclo->activo || $ciclo->clases()->where('estado', 'programada')->exists()) {
                return false;
            }

            $ciclo->delete();
            return true;
        });
    }

    public function generateClasses(Ciclo $ciclo)
    {
        return $this->generator->generate($ciclo);
    }

    public function extend(Ciclo $ciclo, string $endDate)
    {
        return DB::transaction(function () use ($ciclo, $endDate) {
            $cycle = Ciclo::whereKey($ciclo->id)->lockForUpdate()->firstOrFail();
            $previousEnd = $cycle->fecha_fin->copy();
            $newEnd = Carbon::parse($endDate, config('app.timezone'))->startOfDay();
            if (!$newEnd->gt($previousEnd)) {
                $this->fail('fecha_fin', 'La nueva fecha debe ser posterior al fin actual del ciclo.');
            }
            if ($newEnd->lt(Carbon::now(config('app.timezone'))->startOfDay())) {
                $this->fail('fecha_fin', 'La nueva fecha de fin no puede estar en el pasado.');
            }
            if (!$cycle->clases()->exists()) {
                $this->fail('ciclo', 'Primero generá las clases del período original.');
            }
            $cycle->fecha_fin_original = $cycle->fecha_fin_original ?? $previousEnd;
            $cycle->fecha_fin = $newEnd;
            $cycle->save();
            $result = $this->generator->generate($cycle, $previousEnd->copy()->addDay());

            return ['cycle' => $cycle->fresh()->load('horarios'), 'created' => $result['created']];
        });
    }

    public function changeScheduleTime(Ciclo $ciclo, Horario $horario, string $time, bool $notify)
    {
        $result = DB::transaction(function () use ($ciclo, $horario, $time, $notify) {
            $ciclo = Ciclo::whereKey($ciclo->id)->lockForUpdate()->firstOrFail();
            $schedule = $ciclo->horarios()->where('horarios.id', $horario->id)->lockForUpdate()->first();
            if (!$schedule) {
                $this->fail('horario', 'El horario no pertenece a este ciclo.');
            }

            $now = Carbon::now(config('app.timezone'));
            $newTime = $time.':00';
            $todayClasses = Clase::where('ciclo_id', $ciclo->id)
                ->where('horario_id', $horario->id)
                ->where('estado', 'programada')
                ->whereDate('fecha', $now->toDateString())
                ->lockForUpdate()->get();
            foreach ($todayClasses as $class) {
                if (($class->hora_inicio > $now->format('H:i:s')) !== ($newTime > $now->format('H:i:s'))) {
                    $this->fail('hora_inicio', 'El nuevo horario no puede mover una clase de hoy hacia el pasado ni modificar una clase que ya comenzó.');
                }
            }

            $classes = Clase::where('ciclo_id', $ciclo->id)
                ->where('horario_id', $horario->id)
                ->where('estado', 'programada')
                ->where(function ($query) use ($now) {
                    $query->whereDate('fecha', '>', $now->toDateString())
                        ->orWhere(function ($today) use ($now) {
                            $today->whereDate('fecha', $now->toDateString())
                                ->where('hora_inicio', '>', $now->format('H:i:s'));
                        });
                })->orderBy('id')->lockForUpdate()->get();
            if ($classes->isEmpty()) {
                $this->fail('horario', 'No hay próximas clases programadas para este horario.');
            }
            $changedClasses = $classes->filter(function ($class) use ($newTime) {
                return $class->hora_inicio !== $newTime;
            });
            if ($changedClasses->isEmpty() && ($schedule->pivot->hora_inicio ?? $schedule->hora_inicio) === $newTime) {
                $this->fail('hora_inicio', 'El horario ya tiene esa hora de inicio.');
            }

            $reservations = $notify
                ? Reserva::whereIn('clase_id', $changedClasses->pluck('id'))->where('estado', 'reservada')
                    ->with(['yoguini', 'clase'])->orderBy('id')->lockForUpdate()->get()
                : collect();

            Clase::whereIn('id', $changedClasses->pluck('id'))->update(['hora_inicio' => $newTime]);
            $ciclo->horarios()->updateExistingPivot($horario->id, ['hora_inicio' => $newTime]);

            return ['classes' => $changedClasses->count(), 'reservations' => $reservations, 'cycle_name' => $ciclo->nombre];
        });

        $sent = 0;
        $failed = [];
        $eventId = (string) Str::uuid();
        foreach ($result['reservations']->groupBy('user_id') as $userId => $reservations) {
            $student = $reservations->first()->yoguini;
            $dates = $reservations->map(function ($reservation) {
                return $reservation->clase->fecha->format('d/m/Y');
            })->unique()->sort()->implode(', ');
            $text = "Hola {$student->nombre},\n\n"
                ."Cambió la hora de tus clases del ciclo {$result['cycle_name']}.\n"
                ."Nueva hora: {$time}. Fechas afectadas: {$dates}.\n\n"
                ."Tus reservas se mantienen. Consultá tu cuenta para ver los detalles.";
            if (app(ResendApiMailer::class)->send((string) $student->email, 'Cambio de horario de clases', $text, "cycle-time/{$eventId}/{$userId}", 'cycle_schedule_change')) {
                $sent++;
            } else {
                $failed[] = ['nombre' => trim($student->nombre.' '.$student->apellido), 'email' => $student->email];
            }
        }

        return ['clases_actualizadas' => $result['classes'], 'avisos_enviados' => $sent, 'avisos_fallidos' => $failed];
    }

    private function lockActiveSchedules(array $scheduleIds)
    {
        $scheduleIds = array_values(array_unique(array_map('intval', $scheduleIds)));
        sort($scheduleIds);

        $activeIds = Horario::whereIn('id', $scheduleIds)
            ->where('activo', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->map(function ($id) {
                return (int) $id;
            })
            ->all();

        if ($activeIds !== $scheduleIds) {
            $this->fail('horario_ids', 'Every selected schedule must exist and be active.');
        }

        return $scheduleIds;
    }

    private function validateScheduleCount(array $scheduleIds, $weeklyClasses)
    {
        if (count($scheduleIds) !== (int) $weeklyClasses) {
            $this->fail('horario_ids', 'Select exactly the number of weekly classes required by this cycle.');
        }
    }

    private function fail($key, $message)
    {
        throw ValidationException::withMessages([$key => [$message]]);
    }
}