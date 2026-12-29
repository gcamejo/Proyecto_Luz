<?php

namespace App\Services;

use App\Models\Cargo;
use App\Models\Ciclo;
use App\Models\Clase;
use App\Models\Inscripcion;
use App\Models\Reserva;
use App\Models\Yoguini;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InscripcionExtensionService
{
    public function availableMonths(Inscripcion $enrollment): array
    {
        $cycle = $enrollment->ciclo;
        if ($enrollment->tipo !== 'ciclo' || $enrollment->estado !== 'activa'
            || !$cycle || !$cycle->activo || !$cycle->fecha_fin_original) {
            return [];
        }

        $months = $this->availableClasses($enrollment, $cycle)->get()->groupBy(function ($class) {
            return $class->fecha->format('Y-m');
        });
        $registered = DB::table('inscripcion_meses_extension')->where('inscripcion_id', $enrollment->id)
            ->pluck('periodo')->map(function ($period) {
                return substr((string) $period, 0, 7);
            })->all();
        $charges = Cargo::where('inscripcion_id', $enrollment->id)->get()->keyBy(function ($charge) {
            return $charge->periodo->format('Y-m');
        });

        $reserved = $this->reservedMonths($enrollment);
        $cargos = app(CargoService::class);
        $now = Carbon::now(config('app.timezone'));

        return $months->map(function ($classes, $month) use ($cycle, $registered, $charges, $reserved, $cargos, $now) {
            $existingCharge = $charges->get($month);
            $price = $existingCharge || in_array($month, $registered, true) || in_array($month, $reserved, true)
                ? '0.00'
                : Money::decimal($cargos->monthlyFeeCents($cycle, $month, $now));
            return [
                'periodo' => $month,
                'clases' => $classes->count(),
                'precio' => $price,
                'motivo_bloqueo' => $existingCharge && $existingCharge->estado === Cargo::ANULADO
                    ? 'El cargo de este mes está anulado. Contactá a administración.'
                    : null,
            ];
        })->values()->all();
    }

    public function enroll(Yoguini $student, Inscripcion $enrollment, string $month, string $acceptedPrice): array
    {
        return DB::transaction(function () use ($student, $enrollment, $month, $acceptedPrice) {
            $cycle = Ciclo::whereKey($enrollment->ciclo_id)->lockForUpdate()->firstOrFail();
            Yoguini::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $enrollment = Inscripcion::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            if ((int) $enrollment->user_id !== (int) $student->id) {
                abort(403);
            }
            if ($enrollment->tipo !== 'ciclo' || $enrollment->estado !== 'activa' || !$cycle->activo || !$cycle->fecha_fin_original) {
                $this->fail('inscripcion', 'La inscripción no está habilitada para meses adicionales.');
            }

            $period = Carbon::createFromFormat('!Y-m', $month, config('app.timezone'))->startOfMonth();
            $classes = $this->availableClasses($enrollment, $cycle)
                ->whereBetween('fecha', [$period->toDateString(), $period->copy()->endOfMonth()->toDateString()])
                ->orderBy('id')->lockForUpdate()->get();
            if ($classes->isEmpty()) {
                $this->fail('periodo', 'No hay clases adicionales disponibles para inscribirte en ese mes.');
            }
            foreach ($classes as $class) {
                $occupied = Reserva::where('clase_id', $class->id)->whereIn('estado', ['reservada', 'asistio'])->count();
                if ($occupied >= $class->cupo) {
                    $this->fail('clases', 'Una o más clases del mes no tienen cupo; no se realizó la inscripción.');
                }
            }

            $periodDate = $period->toDateString();
            $registered = DB::table('inscripcion_meses_extension')
                ->where('inscripcion_id', $enrollment->id)->where('periodo', $periodDate)->exists();
            $charge = Cargo::where('inscripcion_id', $enrollment->id)->where('periodo', $periodDate)->first();
            if ($charge && $charge->estado === Cargo::ANULADO) {
                $this->fail('periodo', 'El cargo de este mes está anulado. Contactá a administración antes de inscribirte.');
            }
            $newCharge = !$registered && !$charge && !in_array($month, $this->reservedMonths($enrollment), true);
            $cargos = app(CargoService::class);
            $price = $newCharge ? $cargos->monthlyFeeCents($cycle, $month, Carbon::now(config('app.timezone'))) : 0;
            if (Money::cents($acceptedPrice) !== $price) {
                $this->fail('precio_aceptado', 'El precio cambió. Actualizá la página y revisá el nuevo importe antes de inscribirte.');
            }
            if ($newCharge) {
                $charge = $cargos->createMonthly($enrollment, $cycle, $month, $price);
            }
            if (!$registered) {
                DB::table('inscripcion_meses_extension')->insert([
                    'inscripcion_id' => $enrollment->id,
                    'periodo' => $periodDate,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            foreach ($classes as $class) {
                Reserva::create([
                    'inscripcion_id' => $enrollment->id,
                    'user_id' => $student->id,
                    'clase_id' => $class->id,
                    'tipo' => 'regular',
                    'estado' => 'reservada',
                ]);
            }

            return ['clases_reservadas' => $classes->count(), 'cargo_creado' => $charge && $charge->wasRecentlyCreated];
        });
    }

    private function reservedMonths(Inscripcion $enrollment): array
    {
        return Reserva::with('clase')->where('inscripcion_id', $enrollment->id)->where('tipo', 'regular')->get()
            ->map(function ($reservation) {
                return $reservation->clase->fecha->format('Y-m');
            })->unique()->all();
    }

    private function availableClasses(Inscripcion $enrollment, Ciclo $cycle)
    {
        $now = Carbon::now(config('app.timezone'));
        $scheduleIds = $enrollment->horarios()->pluck('horarios.id');
        return Clase::where('ciclo_id', $cycle->id)->whereIn('horario_id', $scheduleIds)
            ->whereDate('fecha', '>', $cycle->fecha_fin_original->toDateString())
            ->where('estado', 'programada')
            ->where(function ($query) use ($now) {
                $query->whereDate('fecha', '>', $now->toDateString())
                    ->orWhere(function ($today) use ($now) {
                        $today->whereDate('fecha', $now->toDateString())->where('hora_inicio', '>', $now->format('H:i:s'));
                    });
            })
            ->whereDoesntHave('reservas', function ($query) use ($enrollment) {
                $query->where('user_id', $enrollment->user_id);
            })->orderBy('fecha')->orderBy('hora_inicio');
    }

    private function fail(string $field, string $message): void
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
