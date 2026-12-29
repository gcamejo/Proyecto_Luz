<?php

namespace App\Services;

use App\Models\Cargo;
use App\Models\Clase;
use App\Models\Ciclo;
use App\Models\Inscripcion;
use App\Models\PagoAplicacion;
use App\Models\Reserva;
use App\Models\Yoguini;
use App\Services\Concerns\LocksStudent;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CargoService
{
    use LocksStudent;

    // Quien se inscribe después del día 15 paga media cuota por ese mes ya empezado.
    public function monthlyFeeCents(Ciclo $ciclo, string $month, Carbon $enrolledAt): int
    {
        $cents = Money::cents($ciclo->cuotaPara($month));

        return $month === $enrolledAt->format('Y-m') && $enrolledAt->day > 15 ? (int) round($cents / 2) : $cents;
    }

    public function createMonthly(Inscripcion $inscripcion, Ciclo $ciclo, string $month, int $cents)
    {
        if ($cents <= 0) {
            return null;
        }

        $period = Carbon::createFromFormat('!Y-m', $month, config('app.timezone'));
        $amount = Money::decimal($cents);

        return Cargo::create([
            'user_id' => $inscripcion->user_id,
            'inscripcion_id' => $inscripcion->id,
            'ciclo_id' => $ciclo->id,
            'periodo' => $period->toDateString(),
            'concepto' => 'Cuota mensual: '.$ciclo->nombre.' · '.$period->format('m/Y'),
            'monto_original' => $amount,
            'descuento' => '0.00',
            'monto_final' => $amount,
            'estado' => Cargo::PENDIENTE,
        ]);
    }

    /** Crea las cuotas que falten, una por cada mes con clases reservadas. Devuelve cuántas creó. */
    public function createForEnrollment(Inscripcion $inscripcion, Ciclo $ciclo): int
    {
        $months = Reserva::with('clase')->where('inscripcion_id', $inscripcion->id)->where('tipo', 'regular')->get()
            ->map(function ($reservation) {
                return $reservation->clase->fecha->format('Y-m');
            })->unique()->sort();
        $charged = Cargo::where('inscripcion_id', $inscripcion->id)->get()->map(function ($charge) {
            return $charge->periodo->format('Y-m');
        });

        $created = 0;
        foreach ($months->diff($charged) as $month) {
            $cents = $this->monthlyFeeCents($ciclo, $month, $inscripcion->created_at);
            if ($this->createMonthly($inscripcion, $ciclo, $month, $cents)) {
                $created++;
            }
        }

        return $created;
    }

    public function voidFutureForEnrollment(Inscripcion $inscripcion, Yoguini $by): array
    {
        $now = Carbon::now(config('app.timezone'));
        $charges = Cargo::where('inscripcion_id', $inscripcion->id)
            ->where('estado', Cargo::PENDIENTE)
            ->whereDate('periodo', '>', $now->copy()->startOfMonth()->toDateString())
            ->lockForUpdate()
            ->get();
        foreach ($charges as $charge) {
            $charge->estado = Cargo::ANULADO;
            $charge->anulado_en = $now;
            $charge->anulado_por = $by->id;
            $charge->motivo_anulacion = 'Baja del alumno';
            $charge->save();
        }

        return $charges->map(function ($charge) {
            return $charge->periodo->format('Y-m');
        })->all();
    }

    public function createForIndividualClass(Inscripcion $inscripcion, Ciclo $ciclo, Clase $class)
    {
        if (Money::cents($ciclo->precio_clase_individual) <= 0) {
            return null;
        }

        $amount = Money::decimal(Money::cents($ciclo->precio_clase_individual));

        return Cargo::create([
            'user_id' => $inscripcion->user_id,
            'inscripcion_id' => $inscripcion->id,
            'ciclo_id' => $ciclo->id,
            'periodo' => Carbon::parse($class->fecha->toDateString())->startOfMonth()->toDateString(),
            'concepto' => 'Clase individual: '.$ciclo->nombre.' · '.$class->fecha->toDateString(),
            'monto_original' => $amount,
            'descuento' => '0.00',
            'monto_final' => $amount,
            'estado' => Cargo::PENDIENTE,
        ]);
    }

    public function generateMissingForCycle(Ciclo $ciclo)
    {
        return DB::transaction(function () use ($ciclo) {
            $cycle = Ciclo::whereKey($ciclo->id)->lockForUpdate()->firstOrFail();
            if (Money::cents($cycle->precio) <= 0 && $cycle->cuotas->isEmpty()) {
                return ['creados' => 0, 'omitidos' => 0, 'sin_precio' => true];
            }

            $enrollments = Inscripcion::where('ciclo_id', $cycle->id)
                ->where('tipo', 'ciclo')
                ->where('estado', '!=', 'cancelada')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $created = 0;
            $skipped = 0;
            foreach ($enrollments as $enrollment) {
                $new = $this->createForEnrollment($enrollment, $cycle);
                $created += $new;
                $skipped += $new ? 0 : 1;
            }

            return ['creados' => $created, 'omitidos' => $skipped, 'sin_precio' => false];
        });
    }

    /**
     * Cambia la cuota desde un mes y actualiza las cuotas generadas que todavía no tienen pagos.
     * Los cargos con un importe distinto al de la cuota anterior se consideran manuales y no se tocan.
     */
    public function changeMonthlyFee(Ciclo $ciclo, string $from, string $price): array
    {
        return DB::transaction(function () use ($ciclo, $from, $price) {
            $cycle = Ciclo::whereKey($ciclo->id)->lockForUpdate()->firstOrFail();
            if ($from < Carbon::now(config('app.timezone'))->format('Y-m')) {
                $this->fail('desde', 'La nueva cuota no puede aplicarse a meses anteriores.');
            }
            $newCents = Money::cents($price);
            $fromDate = $from.'-01';

            $query = Cargo::where('ciclo_id', $cycle->id)
                ->whereDate('periodo', '>=', $fromDate)
                ->where('estado', '!=', Cargo::ANULADO)
                ->whereHas('inscripcion', function ($enrollment) {
                    $enrollment->where('tipo', 'ciclo');
                });
            foreach ((clone $query)->distinct()->orderBy('user_id')->pluck('user_id') as $userId) {
                $this->lockStudent($userId);
            }
            $charges = $query->with('inscripcion')->orderBy('id')->lockForUpdate()->get();
            $previous = [];
            foreach ($charges as $charge) {
                $month = $charge->periodo->format('Y-m');
                $previous[$month] = Money::cents($cycle->cuotaPara($month));
            }

            $cycle->cuotas()->whereDate('desde', '>=', $fromDate)->delete();
            $cycle->cuotas()->create(['desde' => $fromDate, 'precio' => Money::decimal($newCents)]);

            $result = ['cargos_actualizados' => 0, 'con_pagos' => 0, 'importe_manual' => 0];
            foreach ($charges as $charge) {
                $month = $charge->periodo->format('Y-m');
                $original = Money::cents($charge->monto_original);
                $enrolledAt = $charge->inscripcion->created_at;
                $half = $month === $enrolledAt->format('Y-m') && $enrolledAt->day > 15
                    && $original === (int) round($previous[$month] / 2);
                if (!$half && $original !== $previous[$month]) {
                    $result['importe_manual']++;
                    continue;
                }
                if ($charge->estado !== Cargo::PENDIENTE) {
                    $result['con_pagos']++;
                    continue;
                }
                $amount = $half ? (int) round($newCents / 2) : $newCents;
                $discount = min(Money::cents($charge->descuento), $amount);
                $charge->monto_original = Money::decimal($amount);
                $charge->descuento = Money::decimal($discount);
                $charge->monto_final = Money::decimal($amount - $discount);
                $charge->save();
                $this->recalculate($charge);
                $result['cargos_actualizados']++;
            }

            return $result;
        });
    }

    public function createManual(Yoguini $alumno, array $data)
    {
        return DB::transaction(function () use ($alumno, $data) {
            $this->lockStudent($alumno->id);
            $amount = Money::decimal(Money::cents($data['monto_original']));
            $period = Carbon::parse($data['periodo'])->startOfMonth()->toDateString();
            $enrollment = null;
            if (!empty($data['inscripcion_id'])) {
                $enrollment = Inscripcion::whereKey($data['inscripcion_id'])->lockForUpdate()->firstOrFail();
                if ((int) $enrollment->user_id !== (int) $alumno->id) {
                    $this->fail('inscripcion_id', 'La inscripción no pertenece al alumno.');
                }
                if (!empty($data['ciclo_id']) && (int) $data['ciclo_id'] !== (int) $enrollment->ciclo_id) {
                    $this->fail('ciclo_id', 'El ciclo no corresponde a la inscripción.');
                }
                if (Cargo::where('inscripcion_id', $enrollment->id)->whereDate('periodo', $period)->exists()) {
                    $this->fail('periodo', 'Ya existe un cargo para esta inscripción y este mes, incluso si está anulado.');
                }
                $cycle = $enrollment->ciclo;
                if ($cycle->fecha_fin_original
                    && $period > $cycle->fecha_fin_original->copy()->startOfMonth()->toDateString()
                    && DB::table('inscripcion_meses_extension')->where('inscripcion_id', $enrollment->id)
                        ->where('periodo', $period)->exists()) {
                    $this->fail('periodo', 'El alumno ya se inscribió gratis a este mes; no se puede agregar un cargo posterior.');
                }
            }

            return Cargo::create([
                'user_id' => $alumno->id,
                'inscripcion_id' => $enrollment ? $enrollment->id : null,
                'ciclo_id' => $enrollment ? $enrollment->ciclo_id : ($data['ciclo_id'] ?? null),
                'periodo' => $period,
                'concepto' => $data['concepto'],
                'monto_original' => $amount,
                'descuento' => '0.00',
                'monto_final' => $amount,
                'vence_el' => $data['vence_el'] ?? null,
                'estado' => Cargo::PENDIENTE,
            ])->fresh(['yoguini', 'ciclo', 'inscripcion', 'aplicaciones']);
        });
    }

    public function applyDiscount(Cargo $cargo, $discount, $reason)
    {
        return DB::transaction(function () use ($cargo, $discount, $reason) {
            $this->lockStudent(Cargo::findOrFail($cargo->id)->user_id);
            $locked = Cargo::whereKey($cargo->id)->lockForUpdate()->firstOrFail();
            if ($locked->estado === Cargo::ANULADO) {
                $this->fail('cargo', 'A voided charge cannot be discounted.');
            }

            $discountCents = Money::cents($discount);
            $original = Money::cents($locked->monto_original);
            if ($discountCents > 0 && trim((string) $reason) === '') {
                $this->fail('motivo_descuento', 'A reason is required for a discount.');
            }
            if ($discountCents > $original) {
                $this->fail('descuento', 'The discount cannot exceed the original amount.');
            }
            $newFinal = $original - $discountCents;
            if ($newFinal < $locked->appliedCents()) {
                $this->fail('descuento', 'The final amount cannot be lower than the amount already applied ('.Money::decimal($locked->appliedCents()).').');
            }

            $locked->descuento = Money::decimal($discountCents);
            $locked->motivo_descuento = $discountCents > 0 ? trim($reason) : null;
            $locked->monto_final = Money::decimal($newFinal);
            $locked->save();
            $this->recalculate($locked);

            return $locked->fresh(['yoguini', 'ciclo', 'inscripcion', 'aplicaciones']);
        });
    }

    public function void(Cargo $cargo, $reason, Yoguini $admin)
    {
        return DB::transaction(function () use ($cargo, $reason, $admin) {
            $this->lockStudent(Cargo::findOrFail($cargo->id)->user_id);
            $locked = Cargo::whereKey($cargo->id)->lockForUpdate()->firstOrFail();
            if ($locked->estado === Cargo::ANULADO) {
                $this->fail('cargo', 'The charge is already voided.');
            }
            $hasApplications = PagoAplicacion::where('cargo_id', $locked->id)
                ->where('estado', PagoAplicacion::VIGENTE)
                ->exists();
            if ($hasApplications) {
                $this->fail('cargo', 'Remove the applied payments from this charge before voiding it.');
            }

            $locked->estado = Cargo::ANULADO;
            $locked->anulado_en = Carbon::now(config('app.timezone'));
            $locked->anulado_por = $admin->id;
            $locked->motivo_anulacion = trim($reason);
            $locked->save();

            return $locked->fresh(['yoguini', 'ciclo', 'inscripcion', 'aplicaciones']);
        });
    }

    public function recalculate(Cargo $cargo)
    {
        $cargo->unsetRelation('aplicaciones');
        if ($cargo->estado === Cargo::ANULADO) {
            return $cargo;
        }

        $applied = $cargo->appliedCents();
        $balance = $cargo->finalCents() - $applied;
        $status = $balance <= 0 ? Cargo::PAGADO : ($applied > 0 ? Cargo::PARCIAL : Cargo::PENDIENTE);
        if ($cargo->estado !== $status) {
            $cargo->estado = $status;
            $cargo->save();
        }

        return $cargo;
    }

    public function list(Carbon $period, array $filters)
    {
        $query = Cargo::with(['yoguini', 'ciclo', 'inscripcion', 'aplicaciones'])
            ->whereDate('periodo', $period->copy()->startOfMonth()->toDateString());

        if (!empty($filters['estado'])) {
            $query->where('estado', $filters['estado']);
        }
        if (!empty($filters['ciclo_id'])) {
            $query->where('ciclo_id', $filters['ciclo_id']);
        }
        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (!empty($filters['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($filters['q'])).'%';
            $query->whereHas('yoguini', function ($student) use ($term) {
                $student->where('nombre', 'like', $term)
                    ->orWhere('apellido', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        return $query->orderBy('user_id')->orderBy('id')->get();
    }
}
