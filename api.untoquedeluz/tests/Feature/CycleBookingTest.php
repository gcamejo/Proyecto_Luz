<?php

namespace Tests\Feature;

use App\Models\Clase;
use App\Models\Ciclo;
use App\Models\Configuracion;
use App\Models\Feriado;
use App\Models\Horario;
use App\Models\Inscripcion;
use App\Models\Recuperacion;
use App\Models\Reserva;
use App\Models\Yoguini;
use App\Services\GenerateCycleClasses;
use App\Services\CargoService;
use App\Services\PagoService;
use App\Services\RecuperacionService;
use App\Services\ResendApiMailer;
use App\Services\ReservaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CycleBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'America/Argentina/Buenos_Aires']);
        Carbon::setTestNow(Carbon::parse('2026-10-01 08:00:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_generation_is_idempotent_skips_holidays_and_accepts_single_day_cycles()
    {
        $tuesdayOne = $this->schedule(2);
        $tuesdayTwo = $this->schedule(2);
        $wednesday = $this->schedule(3);
        $thursday = $this->schedule(4);
        Feriado::create(['fecha' => '2026-10-07', 'descripcion' => 'Holiday']);

        $singleDay = $this->cycle('2026-10-06', '2026-10-06', 2);
        $singleDay->horarios()->sync([$tuesdayOne->id, $tuesdayTwo->id]);
        $generator = app(GenerateCycleClasses::class);
        $first = $generator->generate($singleDay);
        $second = $generator->generate($singleDay);

        $this->assertSame(['created' => 2, 'skipped' => 0], $first);
        $this->assertSame(['created' => 0, 'skipped' => 2], $second);
        $this->assertDatabaseCount('clases', 2);
        $this->assertDatabaseHas('clases', ['ciclo_id' => $singleDay->id, 'horario_id' => $tuesdayOne->id]);
        $this->assertDatabaseHas('clases', ['ciclo_id' => $singleDay->id, 'horario_id' => $tuesdayTwo->id]);

        $holidayRange = $this->cycle('2026-10-07', '2026-10-08', 2);
        $holidayRange->horarios()->sync([$wednesday->id, $thursday->id]);
        $generator->generate($holidayRange);
        $this->assertDatabaseMissing('clases', ['ciclo_id' => $holidayRange->id, 'horario_id' => $wednesday->id]);
        $this->assertDatabaseHas('clases', [
            'ciclo_id' => $holidayRange->id,
            'horario_id' => $thursday->id,
            'fecha' => '2026-10-08',
        ]);
    }

    public function test_booking_time_rules_use_buenos_aires_application_timezone()
    {
        $this->assertSame('America/Argentina/Buenos_Aires', config('app.timezone'));
        $this->assertSame('America/Argentina/Buenos_Aires', Carbon::now()->timezoneName);
    }

    public function test_generation_reuses_a_cancelled_class_slot_without_deleting_its_history()
    {
        $student = $this->yoguini();
        $schedule = $this->schedule(3);
        $archivedCycle = $this->cycle('2026-10-08', '2026-10-31');
        $archivedCycle->update(['activo' => false]);
        $enrollment = $this->enrollment($student, $archivedCycle);
        $cancelledClass = $this->makeClass($archivedCycle, $schedule, '2026-10-14', '10:00:00', [
            'estado' => 'cancelada',
        ]);
        $reservation = $this->reserve($student, $enrollment, $cancelledClass, 'cancelada_con_aviso');
        $archivedCycle->delete();

        $replacementCycle = $this->cycle('2026-10-14', '2026-10-31');
        $replacementCycle->horarios()->sync([$schedule->id]);
        $result = app(GenerateCycleClasses::class)->generate($replacementCycle);

        $this->assertSame(['created' => 3, 'skipped' => 0], $result);
        $this->assertSame('cancelada', $cancelledClass->fresh()->estado);
        $this->assertDatabaseHas('reservas', [
            'id' => $reservation->id,
            'clase_id' => $cancelledClass->id,
            'estado' => 'cancelada_con_aviso',
        ]);
        $this->assertDatabaseHas('clases', [
            'ciclo_id' => $replacementCycle->id,
            'horario_id' => $schedule->id,
            'fecha' => '2026-10-14',
            'estado' => 'programada',
        ]);
    }

    public function test_generation_rejects_a_schedule_date_owned_by_another_cycle()
    {
        $schedule = $this->schedule(2);
        $firstCycle = $this->cycle('2026-10-06', '2026-10-06');
        $secondCycle = $this->cycle('2026-10-06', '2026-10-06');
        $firstCycle->horarios()->sync([$schedule->id]);
        $secondCycle->horarios()->sync([$schedule->id]);
        $generator = app(GenerateCycleClasses::class);
        $generator->generate($firstCycle);

        try {
            $generator->generate($secondCycle);
            $this->fail('Expected overlapping schedule generation to be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('horarios', $exception->errors());
        }

        $this->assertDatabaseHas('clases', ['ciclo_id' => $firstCycle->id, 'horario_id' => $schedule->id]);
        $this->assertDatabaseMissing('clases', ['ciclo_id' => $secondCycle->id, 'horario_id' => $schedule->id]);
    }

    public function test_admin_cycle_creation_requires_and_persists_selected_schedules()
    {
        $admin = $this->yoguini('Admin');
        $tuesday = $this->schedule(2);
        $thursday = $this->schedule(4);
        $this->actingAs($admin, 'sanctum');
        $payload = [
            'nombre' => 'Selected schedules',
            'fecha_inicio' => '2026-10-06',
            'fecha_fin' => '2026-10-30',
            'clases_por_semana' => 2,
            'horario_ids' => [$tuesday->id, $thursday->id],
            'precio' => 1000,
            'precio_clase_individual' => 500,
        ];

        $response = $this->postJson('/api/booking/admin/cycles', $payload)
            ->assertCreated()
            ->assertJsonCount(2, 'horarios')
            ->assertJsonPath('precio_clase_individual', '500.00');

        $cycleId = $response->json('id');
        $this->assertDatabaseHas('ciclo_horarios', ['ciclo_id' => $cycleId, 'horario_id' => $tuesday->id]);
        $this->assertDatabaseHas('ciclo_horarios', ['ciclo_id' => $cycleId, 'horario_id' => $thursday->id]);

        $friday = $this->schedule(5);
        $this->patchJson("/api/booking/admin/cycles/{$cycleId}", [
            'clases_por_semana' => 1,
            'horario_ids' => [$friday->id],
        ])->assertOk();
        $this->assertDatabaseMissing('ciclo_horarios', ['ciclo_id' => $cycleId, 'horario_id' => $tuesday->id]);
        $this->assertDatabaseMissing('ciclo_horarios', ['ciclo_id' => $cycleId, 'horario_id' => $thursday->id]);
        $this->assertDatabaseHas('ciclo_horarios', ['ciclo_id' => $cycleId, 'horario_id' => $friday->id]);

        $this->postJson('/api/booking/admin/cycles', array_merge($payload, [
            'nombre' => 'Wrong schedule count',
            'clases_por_semana' => 1,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['horario_ids']);
    }

    public function test_second_cycle_generates_only_its_selected_schedule()
    {
        $firstSchedule = $this->schedule(2);
        $secondSchedule = $this->schedule(2, ['hora_inicio' => '11:00:00']);
        $firstCycle = $this->cycle('2026-10-06', '2026-10-06');
        $secondCycle = $this->cycle('2026-10-06', '2026-10-06');
        $firstCycle->horarios()->sync([$firstSchedule->id]);
        $secondCycle->horarios()->sync([$secondSchedule->id]);
        $generator = app(GenerateCycleClasses::class);

        $first = $generator->generate($firstCycle);
        $second = $generator->generate($secondCycle);

        $this->assertSame(['created' => 1, 'skipped' => 0], $first);
        $this->assertSame(['created' => 1, 'skipped' => 0], $second);
        $this->assertDatabaseCount('clases', 2);
        $this->assertDatabaseHas('clases', ['ciclo_id' => $firstCycle->id, 'horario_id' => $firstSchedule->id]);
        $this->assertDatabaseHas('clases', ['ciclo_id' => $secondCycle->id, 'horario_id' => $secondSchedule->id]);
        $this->assertDatabaseMissing('clases', ['ciclo_id' => $firstCycle->id, 'horario_id' => $secondSchedule->id]);
        $this->assertDatabaseMissing('clases', ['ciclo_id' => $secondCycle->id, 'horario_id' => $firstSchedule->id]);
    }

    public function test_admin_cannot_change_cycle_dates_after_classes_are_generated()
    {
        $admin = $this->yoguini('Admin');
        $cycle = $this->cycle('2026-10-06', '2026-10-20');
        $schedule = $this->schedule(2);
        $cycle->horarios()->sync([$schedule->id]);
        $this->makeClass($cycle, $schedule, '2026-10-06', '10:00:00');
        $replacementSchedule = $this->schedule(3);
        $this->actingAs($admin, 'sanctum');

        $this->patchJson("/api/booking/admin/cycles/{$cycle->id}", ['fecha_inicio' => '2026-10-07'])
            ->assertUnprocessable()->assertJsonValidationErrors(['fecha_inicio']);

        $this->patchJson("/api/booking/admin/cycles/{$cycle->id}", ['horario_ids' => [$replacementSchedule->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['horario_ids']);

        $this->assertDatabaseHas('ciclos', ['id' => $cycle->id, 'fecha_inicio' => '2026-10-06']);
    }

    public function test_admin_changes_only_future_classes_of_the_selected_cycle_and_preserves_reservations()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $schedule = $this->schedule(2);
        $cycle = $this->cycle('2026-09-29', '2026-10-20');
        $otherCycle = $this->cycle('2026-10-20', '2026-10-20');
        $cycle->horarios()->sync([$schedule->id]);
        $otherCycle->horarios()->sync([$schedule->id]);
        $past = $this->makeClass($cycle, $schedule, '2026-09-29', '10:00:00', ['estado' => 'realizada']);
        $future = $this->makeClass($cycle, $schedule, '2026-10-06', '10:00:00');
        $cancelled = $this->makeClass($cycle, $schedule, '2026-10-13', '10:00:00', ['estado' => 'cancelada']);
        $other = $this->makeClass($otherCycle, $schedule, '2026-10-20', '10:00:00');
        $reservation = $this->reserve($student, $this->enrollment($student, $cycle), $future);
        $this->mock(ResendApiMailer::class)->shouldNotReceive('send');

        $this->actingAs($admin, 'sanctum')->patchJson("/api/booking/admin/cycles/{$cycle->id}/schedules/{$schedule->id}/time", [
            'hora_inicio' => '11:30', 'avisar' => false,
        ])->assertOk()->assertJsonPath('clases_actualizadas', 1)->assertJsonPath('avisos_enviados', 0);

        $this->assertSame('10:00:00', $past->fresh()->hora_inicio);
        $this->assertSame('11:30:00', $future->fresh()->hora_inicio);
        $this->assertSame('10:00:00', $cancelled->fresh()->hora_inicio);
        $this->assertSame('10:00:00', $other->fresh()->hora_inicio);
        $this->assertSame('10:00:00', $schedule->fresh()->hora_inicio);
        $this->assertDatabaseHas('reservas', ['id' => $reservation->id, 'clase_id' => $future->id, 'estado' => 'reservada']);
        $this->assertDatabaseHas('ciclo_horarios', ['ciclo_id' => $cycle->id, 'horario_id' => $schedule->id, 'hora_inicio' => '11:30:00']);
        $this->assertDatabaseHas('ciclo_horarios', ['ciclo_id' => $otherCycle->id, 'horario_id' => $schedule->id, 'hora_inicio' => null]);
    }

    public function test_schedule_change_is_used_in_public_classes_regeneration_and_new_enrollment()
    {
        $admin = $this->yoguini('Admin');
        $schedule = $this->schedule(2);
        $cycle = $this->cycle('2026-10-06', '2026-10-13');
        $cycle->horarios()->sync([$schedule->id]);
        $this->makeClass($cycle, $schedule, '2026-10-06', '10:00:00');

        $this->actingAs($admin, 'sanctum')->patchJson("/api/booking/admin/cycles/{$cycle->id}/schedules/{$schedule->id}/time", [
            'hora_inicio' => '12:00', 'avisar' => false,
        ])->assertOk();
        $this->postJson("/api/booking/admin/cycles/{$cycle->id}/classes/generate")->assertOk()->assertJsonPath('created', 1);
        $this->assertDatabaseHas('clases', ['ciclo_id' => $cycle->id, 'fecha' => '2026-10-13', 'hora_inicio' => '12:00:00']);
        $this->getJson('/api/public/yoga/cycles')->assertOk()->assertJsonPath('cycles.0.horarios.0.hora_inicio', '12:00');

        $student = $this->yoguini();
        $this->actingAs($student, 'sanctum')->getJson('/api/booking/cycles/active')
            ->assertOk()->assertJsonPath('0.clases.0.horario.hora_inicio', '12:00:00');
        $this->postJson("/api/booking/cycles/{$cycle->id}/enroll", ['horario_ids' => [$schedule->id]])->assertCreated();
        $this->assertSame(2, Reserva::where('user_id', $student->id)->count());
    }

    public function test_schedule_change_reports_failed_optional_notices_once_per_affected_student()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $secondStudent = $this->yoguini();
        $schedule = $this->schedule(2);
        $cycle = $this->cycle('2026-10-06', '2026-10-13');
        $cycle->horarios()->sync([$schedule->id]);
        $enrollment = $this->enrollment($student, $cycle);
        foreach (['2026-10-06', '2026-10-13'] as $date) {
            $this->reserve($student, $enrollment, $this->makeClass($cycle, $schedule, $date, '10:00:00'));
        }
        $class = Clase::where('ciclo_id', $cycle->id)->orderBy('fecha')->first();
        $this->reserve($secondStudent, $this->enrollment($secondStudent, $cycle), $class);
        $this->mock(ResendApiMailer::class)->shouldReceive('send')->twice()
            ->andReturnUsing(function ($recipient, $subject, $text) use ($student) {
                $this->assertStringContainsString('11:00', $text);
                $this->assertStringContainsString('06/10/2026', $text);
                return $recipient !== $student->email;
            });

        $this->actingAs($admin, 'sanctum')->patchJson("/api/booking/admin/cycles/{$cycle->id}/schedules/{$schedule->id}/time", [
            'hora_inicio' => '11:00', 'avisar' => true,
        ])->assertOk()->assertJsonPath('clases_actualizadas', 2)
            ->assertJsonPath('avisos_enviados', 1)->assertJsonPath('avisos_fallidos.0.email', $student->email);
        $this->assertSame(2, Clase::where('ciclo_id', $cycle->id)->where('hora_inicio', '11:00:00')->count());
    }

    public function test_schedule_change_rejects_non_admin_invalid_schedule_and_today_time_crossing()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $schedule = $this->schedule(4);
        $other = $this->schedule(4);
        $cycle = $this->cycle('2026-10-01', '2026-10-08');
        $cycle->horarios()->sync([$schedule->id]);
        $class = $this->makeClass($cycle, $schedule, '2026-10-01', '10:00:00');
        $payload = ['hora_inicio' => '07:00', 'avisar' => false];

        $this->actingAs($student, 'sanctum')->patchJson("/api/booking/admin/cycles/{$cycle->id}/schedules/{$schedule->id}/time", $payload)->assertForbidden();
        $this->actingAs($admin, 'sanctum')->patchJson("/api/booking/admin/cycles/{$cycle->id}/schedules/{$other->id}/time", $payload)->assertUnprocessable();
        $this->patchJson("/api/booking/admin/cycles/{$cycle->id}/schedules/{$schedule->id}/time", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['hora_inicio']);
        $this->assertSame('10:00:00', $class->fresh()->hora_inicio);
    }

    public function test_extension_preserves_existing_bookings_and_charges_only_when_student_joins_month()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $schedule = $this->schedule(2);
        $cycle = $this->cycle('2026-10-06', '2026-10-20');
        $cycle->horarios()->sync([$schedule->id]);
        app(GenerateCycleClasses::class)->generate($cycle);
        $this->actingAs($student, 'sanctum');
        $enrollmentId = $this->postJson("/api/booking/cycles/{$cycle->id}/enroll", [
            'horario_ids' => [$schedule->id],
        ])->assertCreated()->json('id');
        $this->assertSame(3, Reserva::where('inscripcion_id', $enrollmentId)->count());

        $this->actingAs($admin, 'sanctum')->postJson("/api/booking/admin/cycles/{$cycle->id}/extend", [
            'fecha_fin' => '2026-11-17',
        ])->assertOk()->assertJsonPath('created', 4);
        $this->assertSame('2026-10-20', $cycle->fresh()->fecha_fin_original->toDateString());
        $this->assertSame('2026-11-17', $cycle->fresh()->fecha_fin->toDateString());
        $this->assertSame(3, Reserva::where('inscripcion_id', $enrollmentId)->count());
        $this->assertSame(1, \App\Models\Cargo::where('inscripcion_id', $enrollmentId)->count());

        $this->actingAs($student, 'sanctum')->getJson('/api/booking/me')->assertOk()
            ->assertJsonPath('inscripciones.0.meses_extension_disponibles.0.periodo', '2026-10')
            ->assertJsonPath('inscripciones.0.meses_extension_disponibles.0.precio', '0.00')
            ->assertJsonPath('inscripciones.0.meses_extension_disponibles.1.periodo', '2026-11')
            ->assertJsonPath('inscripciones.0.meses_extension_disponibles.1.precio', '1000.00');
        $this->postJson("/api/booking/enrollments/{$enrollmentId}/extension-months", ['periodo' => '2026-10', 'precio_aceptado' => '0.00'])
            ->assertCreated()->assertJsonPath('clases_reservadas', 1)->assertJsonPath('cargo_creado', false);
        $this->postJson("/api/booking/enrollments/{$enrollmentId}/extension-months", ['periodo' => '2026-11', 'precio_aceptado' => '900.00'])
            ->assertUnprocessable()->assertJsonValidationErrors(['precio_aceptado']);
        $this->assertSame(1, \App\Models\Cargo::where('inscripcion_id', $enrollmentId)->count());
        $this->postJson("/api/booking/enrollments/{$enrollmentId}/extension-months", ['periodo' => '2026-11', 'precio_aceptado' => '1000.00'])
            ->assertCreated()->assertJsonPath('clases_reservadas', 3)->assertJsonPath('cargo_creado', true);
        $this->assertDatabaseHas('cargos', ['inscripcion_id' => $enrollmentId, 'periodo' => '2026-11-01', 'monto_final' => 1000]);
        $this->postJson("/api/booking/enrollments/{$enrollmentId}/extension-months", ['periodo' => '2026-11', 'precio_aceptado' => '0.00'])
            ->assertUnprocessable();
        $this->assertSame(2, \App\Models\Cargo::where('inscripcion_id', $enrollmentId)->count());

        $this->actingAs($admin, 'sanctum')->postJson("/api/booking/admin/cycles/{$cycle->id}/extend", [
            'fecha_fin' => '2026-11-24',
        ])->assertOk()->assertJsonPath('created', 1);
        $this->actingAs($student, 'sanctum')->postJson("/api/booking/enrollments/{$enrollmentId}/extension-months", [
            'periodo' => '2026-11', 'precio_aceptado' => '0.00',
        ])->assertCreated()->assertJsonPath('cargo_creado', false)->assertJsonPath('clases_reservadas', 1);
        $this->assertSame(2, \App\Models\Cargo::where('inscripcion_id', $enrollmentId)->count());

        $newStudent = $this->yoguini();
        $newEnrollmentId = $this->actingAs($newStudent, 'sanctum')->postJson("/api/booking/cycles/{$cycle->id}/enroll", [
            'horario_ids' => [$schedule->id],
        ])->assertCreated()->json('id');
        $this->assertSame(8, Reserva::where('inscripcion_id', $newEnrollmentId)->count());
        $this->assertSame(2, \App\Models\Cargo::where('inscripcion_id', $newEnrollmentId)->count());
    }

    public function test_enrollment_charges_each_month_with_half_fee_after_day_15_and_drop_voids_future_months()
    {
        Carbon::setTestNow(Carbon::parse('2026-10-16 08:00:00', config('app.timezone')));
        $student = $this->yoguini();
        $schedule = $this->schedule(2);
        $cycle = $this->cycle('2026-10-06', '2026-12-29');
        $cycle->horarios()->sync([$schedule->id]);
        app(GenerateCycleClasses::class)->generate($cycle);
        $this->actingAs($student, 'sanctum');
        $enrollmentId = $this->postJson("/api/booking/cycles/{$cycle->id}/enroll", [
            'horario_ids' => [$schedule->id],
        ])->assertCreated()->json('id');

        $charges = function () use ($enrollmentId) {
            return \App\Models\Cargo::where('inscripcion_id', $enrollmentId)->orderBy('periodo')->get()
                ->map(function ($charge) {
                    return [$charge->periodo->format('Y-m'), (float) $charge->monto_final, $charge->estado];
                })->all();
        };
        $this->assertSame([
            ['2026-10', 500.0, 'pendiente'], ['2026-11', 1000.0, 'pendiente'], ['2026-12', 1000.0, 'pendiente'],
        ], $charges());

        $this->postJson("/api/booking/enrollments/{$enrollmentId}/cancel")->assertOk();
        $this->assertSame(['pendiente', 'anulado', 'anulado'], array_column($charges(), 2));
        $this->assertSame(0, Recuperacion::where('inscripcion_id', $enrollmentId)
            ->whereDate('vence_en', '>', '2026-10-31')->count());
    }

    public function test_extension_conflict_and_full_month_leave_no_partial_changes()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $schedule = $this->schedule(2, ['cupo' => 1]);
        $cycle = $this->cycle('2026-10-06', '2026-10-06');
        $cycle->horarios()->sync([$schedule->id]);
        app(GenerateCycleClasses::class)->generate($cycle);
        $enrollment = $this->enrollment($student, $cycle);
        $enrollment->horarios()->sync([$schedule->id]);

        $otherCycle = $this->cycle('2026-11-03', '2026-11-03');
        $conflict = $this->makeClass($otherCycle, $schedule, '2026-11-03', '10:00:00');
        $this->actingAs($admin, 'sanctum')->postJson("/api/booking/admin/cycles/{$cycle->id}/extend", [
            'fecha_fin' => '2026-11-10',
        ])->assertUnprocessable();
        $this->assertSame('2026-10-06', $cycle->fresh()->fecha_fin->toDateString());
        $this->assertNull($cycle->fresh()->fecha_fin_original);
        $this->assertSame(1, $cycle->clases()->count());
        $conflict->update(['estado' => 'cancelada']);
        $this->postJson("/api/booking/admin/cycles/{$cycle->id}/extend", ['fecha_fin' => '2026-11-10'])->assertOk();
        $fullClass = $cycle->clases()->whereDate('fecha', '2026-11-03')->firstOrFail();
        $occupant = $this->yoguini();
        $this->reserve($occupant, $this->enrollment($occupant, $cycle), $fullClass);
        $this->actingAs($student, 'sanctum')->postJson("/api/booking/enrollments/{$enrollment->id}/extension-months", [
            'periodo' => '2026-11', 'precio_aceptado' => '1000.00',
        ])->assertUnprocessable()->assertJsonValidationErrors(['clases']);
        $this->assertDatabaseMissing('inscripcion_meses_extension', ['inscripcion_id' => $enrollment->id, 'periodo' => '2026-11-01']);
        $this->assertSame(0, Reserva::where('inscripcion_id', $enrollment->id)->count());
        $this->assertSame(0, \App\Models\Cargo::where('inscripcion_id', $enrollment->id)->count());
        $otherStudent = $this->yoguini();
        $this->actingAs($otherStudent, 'sanctum')->postJson("/api/booking/enrollments/{$enrollment->id}/extension-months", [
            'periodo' => '2026-11', 'precio_aceptado' => '1000.00',
        ])->assertForbidden();
    }

    public function test_extension_does_not_generate_past_classes_even_when_generated_again()
    {
        $admin = $this->yoguini('Admin');
        $schedule = $this->schedule(2);
        $cycle = $this->cycle('2026-09-15', '2026-09-15');
        $cycle->horarios()->sync([$schedule->id]);
        app(GenerateCycleClasses::class)->generate($cycle);

        $this->actingAs($admin, 'sanctum')->postJson("/api/booking/admin/cycles/{$cycle->id}/extend", [
            'fecha_fin' => '2026-10-13',
        ])->assertOk()->assertJsonPath('created', 2);
        $this->postJson("/api/booking/admin/cycles/{$cycle->id}/classes/generate")->assertOk()->assertJsonPath('created', 0);
        $this->assertDatabaseMissing('clases', ['ciclo_id' => $cycle->id, 'fecha' => '2026-09-22']);
        $this->assertDatabaseMissing('clases', ['ciclo_id' => $cycle->id, 'fecha' => '2026-09-29']);
        $this->assertSame(3, $cycle->clases()->count());
    }

    public function test_fee_increase_updates_unpaid_future_charges_and_applies_to_new_enrollments()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $schedule = $this->schedule(2);
        $cycle = $this->cycle('2026-10-06', '2027-01-26');
        $cycle->horarios()->sync([$schedule->id]);
        app(GenerateCycleClasses::class)->generate($cycle);
        $enroll = function ($user) use ($cycle, $schedule) {
            return $this->actingAs($user, 'sanctum')->postJson("/api/booking/cycles/{$cycle->id}/enroll", [
                'horario_ids' => [$schedule->id],
            ])->assertCreated()->json('id');
        };
        $amounts = function ($enrollmentId) {
            return \App\Models\Cargo::where('inscripcion_id', $enrollmentId)->orderBy('periodo')->get()
                ->map(function ($charge) {
                    return (float) $charge->monto_final;
                })->all();
        };
        $enrollmentId = $enroll($student);
        $charges = \App\Models\Cargo::where('inscripcion_id', $enrollmentId)->orderBy('periodo')->get();
        app(PagoService::class)->registrar($student, [
            'monto' => '1000.00', 'fecha_pago' => '2026-10-01', 'metodo' => 'efectivo', 'cargo_id' => $charges[2]->id,
        ], $admin);
        app(CargoService::class)->applyDiscount($charges[3], '100.00', 'Beca');

        $this->actingAs($admin, 'sanctum')->postJson("/api/booking/admin/cycles/{$cycle->id}/fee", [
            'precio' => 1500, 'desde' => '2026-09',
        ])->assertUnprocessable()->assertJsonValidationErrors(['desde']);
        $this->postJson("/api/booking/admin/cycles/{$cycle->id}/fee", ['precio' => 1500, 'desde' => '2026-11'])
            ->assertOk()->assertJson(['cargos_actualizados' => 2, 'con_pagos' => 1, 'importe_manual' => 0]);
        $this->assertSame([1000.0, 1500.0, 1000.0, 1400.0], $amounts($enrollmentId));
        $this->assertSame([1000.0, 1500.0, 1500.0, 1500.0], $amounts($enroll($this->yoguini())));

        $this->actingAs($admin, 'sanctum')->getJson('/api/booking/admin/cycles')->assertOk()
            ->assertJsonPath('0.precio', '1000.00')->assertJsonPath('0.proxima_cuota.precio', '1500.00');
        $this->patchJson("/api/booking/admin/cycles/{$cycle->id}", ['precio' => 2000])
            ->assertUnprocessable()->assertJsonValidationErrors(['precio']);
    }

    public function test_extension_migration_preserves_existing_paid_charges_and_allows_new_month()
    {
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $charge = $this->payEnrollment($student, $enrollment, $cycle);
        $migration = require database_path('migrations/2026_12_29_010000_add_cycle_extensions.php');
        $migration->down();
        $migration->up();

        $this->assertDatabaseHas('cargos', ['id' => $charge->id, 'inscripcion_id' => $enrollment->id, 'estado' => 'pagado']);
        $this->assertDatabaseHas('pago_aplicaciones', ['cargo_id' => $charge->id, 'estado' => 'vigente']);
        \App\Models\Cargo::create([
            'user_id' => $student->id, 'inscripcion_id' => $enrollment->id, 'ciclo_id' => $cycle->id,
            'periodo' => '2026-11-01', 'concepto' => 'Mes adicional', 'monto_original' => '1000.00',
            'descuento' => '0.00', 'monto_final' => '1000.00', 'estado' => 'pendiente',
        ]);
        $this->assertSame(2, \App\Models\Cargo::where('inscripcion_id', $enrollment->id)->count());
    }

    public function test_admin_can_archive_paused_cycle_after_cancelling_classes_without_erasing_history()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $class = $this->makeClass($cycle, $this->schedule(2), '2026-10-06', '10:00:00');
        $reservation = $this->reserve($student, $enrollment, $class);
        $this->actingAs($admin, 'sanctum');

        $this->deleteJson("/api/booking/admin/cycles/{$cycle->id}")->assertStatus(409);
        $this->patchJson("/api/booking/admin/cycles/{$cycle->id}", ['activo' => false])->assertOk();
        $this->deleteJson("/api/booking/admin/cycles/{$cycle->id}")->assertStatus(409);
        $this->patchJson("/api/booking/admin/classes/{$class->id}/cancel")->assertOk();
        $this->deleteJson("/api/booking/admin/cycles/{$cycle->id}")->assertNoContent();

        $this->assertSoftDeleted('ciclos', ['id' => $cycle->id]);
        $this->assertDatabaseHas('clases', ['id' => $class->id, 'estado' => 'cancelada']);
        $this->assertDatabaseHas('reservas', ['id' => $reservation->id, 'estado' => 'cancelada_con_aviso']);
        $this->assertDatabaseHas('recuperaciones', ['reserva_origen_id' => $reservation->id, 'estado' => 'disponible']);
        $this->getJson('/api/booking/admin/cycles')->assertOk()->assertJsonMissing(['id' => $cycle->id]);

        $this->actingAs($student, 'sanctum');
        $this->getJson('/api/booking/me')
            ->assertOk()
            ->assertJsonPath('inscripciones.0.ciclo.nombre', 'Cycle');
    }

    public function test_admin_can_partially_update_schedule_without_sending_time()
    {
        $admin = $this->yoguini('Admin');
        $schedule = $this->schedule(2);
        $this->actingAs($admin, 'sanctum');

        $this->patchJson("/api/booking/admin/schedules/{$schedule->id}", ['cupo' => 12])
            ->assertOk()
            ->assertJsonPath('cupo', 12)
            ->assertJsonPath('hora_inicio', '10:00:00');
    }

    public function test_admin_can_update_holiday_but_not_move_it_onto_a_generated_class_date()
    {
        $admin = $this->yoguini('Admin');
        $holiday = Feriado::create(['fecha' => '2026-10-10', 'descripcion' => 'Initial']);
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $this->makeClass($cycle, $this->schedule(2), '2026-10-12', '10:00:00');
        $this->actingAs($admin, 'sanctum');

        $this->patchJson("/api/booking/admin/holidays/{$holiday->id}", ['descripcion' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('descripcion', 'Updated');
        $this->patchJson("/api/booking/admin/holidays/{$holiday->id}", ['fecha' => '2026-10-12'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha']);
        $this->patchJson("/api/booking/admin/holidays/{$holiday->id}", ['fecha' => '2026-10-11'])
            ->assertOk()
            ->assertJsonPath('fecha', '2026-10-11');
    }

    public function test_enrollment_rejects_schedule_count_and_full_classes_without_partial_records()
    {
        $cycle = $this->cycle('2026-10-06', '2026-10-06', 1);
        $schedule = $this->schedule(2, ['cupo' => 1]);
        $extraSchedule = $this->schedule(3);
        $class = $this->makeClass($cycle, $schedule, '2026-10-06', '10:00:00');
        $owner = $this->yoguini();
        $enrollment = $this->enrollment($owner, $cycle);
        $this->reserve($owner, $enrollment, $class);
        $student = $this->yoguini();
        $this->actingAs($student, 'sanctum');

        $this->postJson("/api/booking/cycles/{$cycle->id}/enroll", [
            'horario_ids' => [$schedule->id, $extraSchedule->id],
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('inscripciones', ['user_id' => $student->id, 'ciclo_id' => $cycle->id]);

        $this->postJson("/api/booking/cycles/{$cycle->id}/enroll", [
            'horario_ids' => [$schedule->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['clases_sin_cupo']);
        $this->assertDatabaseMissing('inscripciones', ['user_id' => $student->id, 'ciclo_id' => $cycle->id]);
        $this->assertDatabaseCount('reservas', 1);
    }

    public function test_enrollment_creates_pivot_and_regular_reservations_for_all_future_classes()
    {
        $cycle = $this->cycle('2026-10-06', '2026-10-15', 2);
        $tuesday = $this->schedule(2);
        $thursday = $this->schedule(4);
        foreach (['2026-10-06', '2026-10-13'] as $date) {
            $this->makeClass($cycle, $tuesday, $date, '10:00:00');
        }
        foreach (['2026-10-08', '2026-10-15'] as $date) {
            $this->makeClass($cycle, $thursday, $date, '11:00:00');
        }
        $student = $this->yoguini();
        $this->actingAs($student, 'sanctum');

        $response = $this->postJson("/api/booking/cycles/{$cycle->id}/enroll", [
            'horario_ids' => [$tuesday->id, $thursday->id],
        ])->assertCreated();

        $enrollmentId = $response->json('id');
        $this->assertDatabaseHas('inscripcion_horarios', [
            'inscripcion_id' => $enrollmentId,
            'horario_id' => $tuesday->id,
        ]);
        $this->assertDatabaseCount('reservas', 4);
        $this->assertDatabaseHas('reservas', [
            'inscripcion_id' => $enrollmentId,
            'user_id' => $student->id,
            'tipo' => 'regular',
            'estado' => 'reservada',
        ]);
    }

    public function test_enrollment_rejects_a_schedule_with_missing_future_generated_classes()
    {
        $cycle = $this->cycle('2026-10-06', '2026-10-20', 1);
        $schedule = $this->schedule(2);
        $this->makeClass($cycle, $schedule, '2026-10-06', '10:00:00');
        $student = $this->yoguini();
        $this->actingAs($student, 'sanctum');

        $this->postJson("/api/booking/cycles/{$cycle->id}/enroll", [
            'horario_ids' => [$schedule->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['clases']);

        $this->assertDatabaseMissing('inscripciones', ['user_id' => $student->id, 'ciclo_id' => $cycle->id]);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_student_can_book_one_individual_class_at_its_configured_price()
    {
        $cycle = $this->cycle('2026-10-01', '2026-10-02');
        $cycle->update(['precio_clase_individual' => '2500.00']);
        $class = $this->makeClass($cycle, $this->schedule(4), '2026-10-01', '10:00:00');
        $student = $this->yoguini();
        $this->actingAs($student, 'sanctum');

        $this->getJson('/api/booking/cycles/active')
            ->assertOk()
            ->assertJsonPath('0.precio_clase_individual', '2500.00');

        $response = $this->postJson("/api/booking/classes/{$class->id}/enroll")
            ->assertCreated()
            ->assertJsonPath('tipo', 'individual')
            ->assertJsonPath('precio', '2500.00');
        $enrollmentId = $response->json('id');

        $this->assertDatabaseHas('inscripciones', [
            'id' => $enrollmentId,
            'user_id' => $student->id,
            'ciclo_id' => $cycle->id,
            'clase_id' => $class->id,
            'tipo' => 'individual',
            'precio' => '2500.00',
        ]);
        $this->assertDatabaseHas('reservas', [
            'inscripcion_id' => $enrollmentId,
            'user_id' => $student->id,
            'clase_id' => $class->id,
            'tipo' => 'individual',
            'estado' => 'reservada',
        ]);
        $this->assertDatabaseHas('cargos', [
            'inscripcion_id' => $enrollmentId,
            'monto_original' => '2500.00',
            'monto_final' => '2500.00',
        ]);
        $this->getJson('/api/booking/me')
            ->assertOk()
            ->assertJsonPath('inscripciones.0.tipo', 'individual')
            ->assertJsonPath('inscripciones.0.reservas.0.tipo', 'individual');

        $this->postJson("/api/booking/classes/{$class->id}/enroll")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['clase_id']);
        $this->assertDatabaseCount('inscripciones', 1);
        $this->assertDatabaseCount('reservas', 1);

        $reservationId = $response->json('reservas.0.id');
        $this->postJson("/api/booking/reservations/{$reservationId}/cancel")->assertOk();
        $this->assertDatabaseHas('inscripciones', ['id' => $enrollmentId, 'estado' => 'cancelada']);
    }

    public function test_student_can_book_multiple_individual_classes_in_the_same_cycle()
    {
        $cycle = $this->cycle('2026-10-01', '2026-10-09');
        $cycle->update(['precio_clase_individual' => '2500.00']);
        $schedule = $this->schedule(4);
        $first = $this->makeClass($cycle, $schedule, '2026-10-01', '10:00:00');
        $second = $this->makeClass($cycle, $schedule, '2026-10-08', '10:00:00');
        $student = $this->yoguini();
        $this->actingAs($student, 'sanctum');

        $this->postJson("/api/booking/classes/{$first->id}/enroll")->assertCreated();
        $this->postJson("/api/booking/classes/{$second->id}/enroll")->assertCreated();
        $this->postJson("/api/booking/classes/{$first->id}/enroll")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['clase_id']);

        $this->assertSame(2, Inscripcion::where('user_id', $student->id)
            ->where('ciclo_id', $cycle->id)->count());
        $this->assertDatabaseCount('reservas', 2);
        $this->assertDatabaseCount('cargos', 2);
    }

    public function test_cancellation_creates_credit_only_when_minimum_notice_is_met()
    {
        Configuracion::create(['clave' => 'horas_aviso_minimas', 'valor' => '24']);
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $schedule = $this->schedule(2);
        $early = $this->makeClass($cycle, $schedule, '2026-10-03', '10:00:00');
        $late = $this->makeClass($cycle, $schedule, '2026-10-01', '20:00:00');
        $earlyReservation = $this->reserve($student, $enrollment, $early);
        $lateReservation = $this->reserve($student, $enrollment, $late);

        app(ReservaService::class)->cancelReservation($student, $earlyReservation);
        app(ReservaService::class)->cancelReservation($student, $lateReservation);

        $this->assertDatabaseHas('reservas', ['id' => $earlyReservation->id, 'estado' => 'cancelada_con_aviso']);
        $this->assertDatabaseHas('reservas', ['id' => $lateReservation->id, 'estado' => 'cancelada']);
        $this->assertDatabaseHas('recuperaciones', [
            'reserva_origen_id' => $earlyReservation->id,
            'vence_en' => '2026-10-31',
            'estado' => 'disponible',
        ]);
        $this->assertDatabaseMissing('recuperaciones', ['reserva_origen_id' => $lateReservation->id]);
    }

    public function test_cancelling_october_thirtieth_a_november_class_creates_a_november_credit()
    {
        Configuracion::create(['clave' => 'horas_aviso_minimas', 'valor' => '24']);
        Carbon::setTestNow(Carbon::parse('2026-10-30 10:00:00', 'America/Argentina/Buenos_Aires'));
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-11-30');
        $enrollment = $this->enrollment($student, $cycle);
        $class = $this->makeClass($cycle, $this->schedule(4), '2026-11-05', '10:00:00');
        $reservation = $this->reserve($student, $enrollment, $class);
        $this->actingAs($student, 'sanctum');

        $this->postJson("/api/booking/reservations/{$reservation->id}/cancel")
            ->assertOk()
            ->assertJsonPath('recuperacion_generada', true);

        $this->assertDatabaseHas('recuperaciones', [
            'reserva_origen_id' => $reservation->id,
            'vence_en' => '2026-11-30',
            'estado' => 'disponible',
        ]);
    }

    public function test_enrollment_withdrawal_groups_credits_by_each_source_class_month()
    {
        Configuracion::create(['clave' => 'horas_aviso_minimas', 'valor' => '24']);
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-11-30');
        $enrollment = $this->enrollment($student, $cycle);
        $octoberReservation = $this->reserve(
            $student,
            $enrollment,
            $this->makeClass($cycle, $this->schedule(2), '2026-10-10', '10:00:00')
        );
        $novemberReservation = $this->reserve(
            $student,
            $enrollment,
            $this->makeClass($cycle, $this->schedule(4), '2026-11-05', '10:00:00')
        );
        $this->actingAs($student, 'sanctum');

        $this->postJson("/api/booking/enrollments/{$enrollment->id}/cancel")
            ->assertOk()
            ->assertJsonPath('creditos_generados', 2)
            ->assertJsonPath('creditos_por_mes.0.vence_en', '2026-10-31')
            ->assertJsonPath('creditos_por_mes.0.generados', 1)
            ->assertJsonPath('creditos_por_mes.1.vence_en', '2026-11-30')
            ->assertJsonPath('creditos_por_mes.1.generados', 1);

        $this->assertDatabaseHas('recuperaciones', ['reserva_origen_id' => $octoberReservation->id, 'vence_en' => '2026-10-31']);
        $this->assertDatabaseHas('recuperaciones', ['reserva_origen_id' => $novemberReservation->id, 'vence_en' => '2026-11-30']);
    }

    public function test_notice_threshold_at_midnight_uses_buenos_aires_timezone()
    {
        Carbon::setTestNow(Carbon::parse('2026-10-30 00:30:00', 'America/Argentina/Buenos_Aires'));
        $this->assertSame('America/Argentina/Buenos_Aires', config('app.timezone'));
        Configuracion::create(['clave' => 'horas_aviso_minimas', 'valor' => '24']);
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $class = $this->makeClass($cycle, $this->schedule(6), '2026-10-31', '00:30:00');
        $reservation = $this->reserve($student, $enrollment, $class);
        $this->actingAs($student, 'sanctum');

        $this->postJson("/api/booking/reservations/{$reservation->id}/cancel")
            ->assertOk()
            ->assertJsonPath('recuperacion_generada', true);

        $this->assertDatabaseHas('recuperaciones', [
            'reserva_origen_id' => $reservation->id,
            'vence_en' => '2026-10-31',
            'estado' => 'disponible',
        ]);
    }

    public function test_student_can_cancel_a_cycle_and_only_future_reservations_are_cancelled()
    {
        Configuracion::create(['clave' => 'horas_aviso_minimas', 'valor' => '24']);
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $eligibleReservation = $this->reserve(
            $student,
            $enrollment,
            $this->makeClass($cycle, $this->schedule(2), '2026-10-02', '10:00:00')
        );
        $lateReservation = $this->reserve(
            $student,
            $enrollment,
            $this->makeClass($cycle, $this->schedule(3), '2026-10-01', '20:00:00')
        );
        $pastReservation = $this->reserve(
            $student,
            $enrollment,
            $this->makeClass($cycle, $this->schedule(4), '2026-10-01', '07:00:00')
        );
        $this->actingAs($student, 'sanctum');

        $this->postJson("/api/booking/enrollments/{$enrollment->id}/cancel")
            ->assertOk()
            ->assertJsonPath('inscripcion.estado', 'cancelada')
            ->assertJsonPath('reservas_canceladas', 2)
            ->assertJsonPath('creditos_generados', 1)
            ->assertJsonPath('reservas_sin_credito', 1);

        $this->assertDatabaseHas('reservas', ['id' => $eligibleReservation->id, 'estado' => 'cancelada_con_aviso']);
        $this->assertDatabaseHas('reservas', ['id' => $lateReservation->id, 'estado' => 'cancelada']);
        $this->assertDatabaseHas('reservas', ['id' => $pastReservation->id, 'estado' => 'reservada']);
        $this->assertDatabaseHas('recuperaciones', ['reserva_origen_id' => $eligibleReservation->id, 'estado' => 'disponible']);
        $this->assertDatabaseMissing('recuperaciones', ['reserva_origen_id' => $lateReservation->id]);
    }

    public function test_student_cannot_cancel_another_users_enrollment()
    {
        $owner = $this->yoguini();
        $student = $this->yoguini();
        $enrollment = $this->enrollment($owner, $this->cycle('2026-10-01', '2026-10-31'));
        $this->actingAs($student, 'sanctum');

        $this->postJson("/api/booking/enrollments/{$enrollment->id}/cancel")
            ->assertForbidden();

        $this->assertDatabaseHas('inscripciones', ['id' => $enrollment->id, 'estado' => 'activa']);
    }

    public function test_my_bookings_reports_credit_eligibility_at_the_exact_notice_threshold()
    {
        Configuracion::create(['clave' => 'horas_aviso_minimas', 'valor' => '24']);
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $eligibleClass = $this->makeClass($cycle, $this->schedule(2), '2026-10-02', '08:00:00');
        $ineligibleClass = $this->makeClass($cycle, $this->schedule(3), '2026-10-02', '07:59:00');
        $eligibleReservation = $this->reserve($student, $enrollment, $eligibleClass);
        $ineligibleReservation = $this->reserve($student, $enrollment, $ineligibleClass);
        $this->actingAs($student, 'sanctum');

        $reservations = collect($this->getJson('/api/booking/me')->assertOk()->json('inscripciones'))
            ->flatMap(function ($item) {
                return $item['reservas'];
            })
            ->keyBy('id');

        $this->assertTrue($reservations[$eligibleReservation->id]['genera_credito']);
        $this->assertTrue($reservations[$eligibleReservation->id]['puede_cancelar']);
        $this->assertTrue($reservations[$eligibleReservation->id]['es_proxima']);
        $this->assertFalse($reservations[$ineligibleReservation->id]['genera_credito']);
        $this->assertTrue($reservations[$ineligibleReservation->id]['puede_cancelar']);
    }

    public function test_recovery_can_cross_cycles_but_rejects_expired_credits_and_full_classes()
    {
        $student = $this->yoguini();
        $sourceCycle = $this->cycle('2026-10-01', '2026-10-31');
        $sourceEnrollment = $this->enrollment($student, $sourceCycle);
        $this->payEnrollment($student, $sourceEnrollment, $sourceCycle);
        $schedule = $this->schedule(2);
        $sourceClass = $this->makeClass($sourceCycle, $schedule, '2026-10-02', '10:00:00');
        $sourceReservation = $this->reserve($student, $sourceEnrollment, $sourceClass, 'cancelada_con_aviso');
        $credit = $this->credit($student, $sourceEnrollment, $sourceReservation, '2026-10-31');

        $destinationCycle = $this->cycle('2026-10-15', '2026-10-31');
        $destinationSchedule = $this->schedule(4);
        $destination = $this->makeClass($destinationCycle, $destinationSchedule, '2026-10-20', '12:00:00', ['cupo' => 2]);
        $this->actingAs($student, 'sanctum');
        $response = $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertCreated();
        $this->assertSame('recuperacion', $response->json('tipo'));
        $this->assertSame($sourceEnrollment->id, $response->json('inscripcion_id'));
        $this->assertSame('usada', $credit->fresh()->estado);

        $expiredSourceClass = $this->makeClass($sourceCycle, $schedule, '2026-09-28', '10:00:00');
        $expiredReservation = $this->reserve($student, $sourceEnrollment, $expiredSourceClass, 'cancelada_con_aviso');
        $expiredCredit = $this->credit($student, $sourceEnrollment, $expiredReservation, '2026-09-30');
        $this->postJson("/api/booking/recoveries/{$expiredCredit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['recuperacion']);

        $fullDestination = $this->makeClass(
            $destinationCycle,
            $destinationSchedule,
            '2026-10-22',
            '12:00:00',
            ['cupo' => 1]
        );
        $occupant = $this->yoguini();
        $occupantEnrollment = $this->enrollment($occupant, $destinationCycle);
        $this->reserve($occupant, $occupantEnrollment, $fullDestination);
        $capacitySourceClass = $this->makeClass($sourceCycle, $schedule, '2026-10-04', '10:00:00');
        $capacityReservation = $this->reserve($student, $sourceEnrollment, $capacitySourceClass, 'cancelada_con_aviso');
        $capacityCredit = $this->credit($student, $sourceEnrollment, $capacityReservation, '2026-10-31');
        $this->postJson("/api/booking/recoveries/{$capacityCredit->id}/book", ['clase_id' => $fullDestination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['clase_id']);
        $this->assertSame('disponible', $capacityCredit->fresh()->estado);
    }

    public function test_recovery_requires_the_origin_month_fee_paid()
    {
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $source = $this->makeClass($cycle, $this->schedule(2), '2026-10-06', '10:00:00');
        $credit = $this->credit($student, $enrollment, $this->reserve($student, $enrollment, $source, 'cancelada_con_aviso'), '2026-10-31');
        $destination = $this->makeClass($cycle, $this->schedule(4), '2026-10-08', '10:00:00');
        $otherCycle = $this->cycle('2026-10-01', '2026-10-31');
        $this->payEnrollment($student, $this->enrollment($student, $otherCycle), $otherCycle);
        $this->actingAs($student, 'sanctum');

        $this->getJson('/api/booking/credits')->assertOk()->assertJsonPath('0.motivo_bloqueo_pago',
            'Para recuperar, el pago del mes de la clase de origen debe estar registrado en su totalidad. Las clases gratuitas o totalmente bonificadas no habilitan recuperaciones.');
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pago']);

        $charge = $this->monthlyCharge($enrollment, $cycle);
        $payment = [
            'monto' => '500.00', 'fecha_pago' => '2026-10-01', 'metodo' => 'efectivo', 'cargo_id' => $charge->id,
        ];
        app(PagoService::class)->registrar($student, $payment, $student);
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pago']);
        $secondPayment = app(PagoService::class)->registrar($student, $payment, $student)['pago'];
        $charge->update(['periodo' => '2026-09-01']);
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pago']);
        $charge->update(['periodo' => '2026-10-01']);
        app(PagoService::class)->anular($secondPayment, 'Pago anulado', $student);
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pago']);
        app(PagoService::class)->registrar($student, $payment, $student);
        $this->getJson('/api/booking/credits')->assertOk()->assertJsonMissingPath('0.motivo_bloqueo_pago');
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])->assertCreated();
    }

    public function test_free_and_fully_discounted_classes_cannot_be_recovered()
    {
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $source = $this->makeClass($cycle, $this->schedule(2), '2026-10-06', '10:00:00');
        $credit = $this->credit($student, $enrollment, $this->reserve($student, $enrollment, $source, 'cancelada_con_aviso'), '2026-10-31');
        $destination = $this->makeClass($cycle, $this->schedule(4), '2026-10-08', '10:00:00');
        $this->actingAs($student, 'sanctum');
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pago']);

        $charge = $this->monthlyCharge($enrollment, $cycle);
        app(CargoService::class)->applyDiscount($charge, '1000.00', 'Bonificación total');
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pago']);
        $this->assertSame('disponible', $credit->fresh()->estado);
    }

    public function test_manually_linked_current_month_charge_allows_recovery_after_payment()
    {
        $student = $this->yoguini();
        $other = $this->yoguini();
        $cycle = $this->cycle('2026-09-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $otherEnrollment = $this->enrollment($other, $cycle);
        $source = $this->makeClass($cycle, $this->schedule(2), '2026-10-06', '10:00:00');
        $credit = $this->credit($student, $enrollment, $this->reserve($student, $enrollment, $source, 'cancelada_con_aviso'), '2026-10-31');
        $destination = $this->makeClass($cycle, $this->schedule(4), '2026-10-08', '10:00:00');
        $admin = $this->yoguini('Admin');
        $this->actingAs($admin, 'sanctum');
        $payload = ['user_id' => $student->id, 'inscripcion_id' => $enrollment->id, 'periodo' => '2026-10',
            'concepto' => 'Octubre', 'monto_original' => '1000.00'];

        $this->getJson("/api/payments/admin/students/{$student->id}")
            ->assertOk()->assertJsonPath('inscripciones.0.id', $enrollment->id);
        $this->postJson('/api/payments/admin/charges', array_merge($payload, ['inscripcion_id' => $otherEnrollment->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['inscripcion_id']);
        $chargeId = $this->postJson('/api/payments/admin/charges', $payload)
            ->assertCreated()->assertJsonPath('inscripcion_id', $enrollment->id)
            ->assertJsonPath('ciclo_id', $cycle->id)->json('id');
        $this->postJson('/api/payments/admin/charges', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['periodo']);

        $this->actingAs($student, 'sanctum');
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pago']);
        app(PagoService::class)->registrar($student, [
            'monto' => '1000.00', 'fecha_pago' => '2026-10-01', 'metodo' => 'efectivo', 'cargo_id' => $chargeId,
        ], $admin);
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])->assertCreated();
    }

    public function test_debt_from_previous_months_blocks_recovery_until_paid()
    {
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-09-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $previous = $this->monthlyCharge($enrollment, $cycle, '2026-09');
        $this->payEnrollment($student, $enrollment, $cycle);
        $source = $this->makeClass($cycle, $this->schedule(2), '2026-10-06', '10:00:00');
        $credit = $this->credit($student, $enrollment, $this->reserve($student, $enrollment, $source, 'cancelada_con_aviso'), '2026-10-31');
        $destination = $this->makeClass($cycle, $this->schedule(4), '2026-10-08', '10:00:00');
        $this->actingAs($student, 'sanctum');
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonPath('errors.pago.0', 'Para recuperar no tenés que adeudar pagos de meses anteriores.');
        app(PagoService::class)->registrar($student, [
            'monto' => '1000.00', 'fecha_pago' => '2026-10-01', 'metodo' => 'efectivo', 'cargo_id' => $previous->id,
        ], $student);
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])->assertCreated();
    }

    public function test_paid_extension_of_a_free_cycle_can_be_recovered_but_a_free_extension_cannot_be_charged_later()
    {
        $student = $this->yoguini();
        $freeStudent = $this->yoguini();
        $cycle = $this->cycle('2026-09-01', '2026-10-31');
        $cycle->update(['precio' => '0.00', 'fecha_fin_original' => '2026-09-30']);
        $enrollment = $this->enrollment($student, $cycle);
        $freeEnrollment = $this->enrollment($freeStudent, $cycle);
        $manual = app(CargoService::class)->createManual($student, [
            'inscripcion_id' => $enrollment->id, 'periodo' => '2026-10', 'concepto' => 'Octubre', 'monto_original' => '1000.00',
        ]);
        foreach ([$enrollment, $freeEnrollment] as $item) {
            DB::table('inscripcion_meses_extension')->insert([
                'inscripcion_id' => $item->id, 'periodo' => '2026-10-01', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        app(PagoService::class)->registrar($student, [
            'monto' => '1000.00', 'fecha_pago' => '2026-10-01', 'metodo' => 'efectivo', 'cargo_id' => $manual->id,
        ], $student);
        $source = $this->makeClass($cycle, $this->schedule(2), '2026-10-06', '10:00:00');
        $destination = $this->makeClass($cycle, $this->schedule(4), '2026-10-08', '10:00:00');
        $credit = $this->credit($student, $enrollment, $this->reserve($student, $enrollment, $source, 'cancelada_con_aviso'), '2026-10-31');
        $freeCredit = $this->credit($freeStudent, $freeEnrollment, $this->reserve($freeStudent, $freeEnrollment, $source, 'cancelada_con_aviso'), '2026-10-31');

        $this->actingAs($student, 'sanctum')->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])->assertCreated();
        $this->actingAs($freeStudent, 'sanctum')->postJson("/api/booking/recoveries/{$freeCredit->id}/book", ['clase_id' => $destination->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['pago']);
        $this->actingAs($this->yoguini('Admin'), 'sanctum')->postJson('/api/payments/admin/charges', [
            'user_id' => $freeStudent->id, 'inscripcion_id' => $freeEnrollment->id, 'periodo' => '2026-10',
            'concepto' => 'Octubre', 'monto_original' => '1000.00',
        ])->assertUnprocessable()->assertJsonValidationErrors(['periodo']);
    }

    public function test_recovery_rejects_destinations_outside_credit_month_reserved_cancelled_and_past()
    {
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-12-31');
        $enrollment = $this->enrollment($student, $cycle);
        $this->payEnrollment($student, $enrollment, $cycle, '2026-11');
        $sourceClass = $this->makeClass($cycle, $this->schedule(2), '2026-11-05', '10:00:00');
        $sourceReservation = $this->reserve($student, $enrollment, $sourceClass, 'cancelada_con_aviso');
        $credit = $this->credit($student, $enrollment, $sourceReservation, '2026-11-30');
        $reservedDestination = $this->makeClass($cycle, $this->schedule(3), '2026-11-10', '10:00:00');
        $this->reserve($student, $enrollment, $reservedDestination);
        $cancelledDestination = $this->makeClass($cycle, $this->schedule(4), '2026-11-12', '10:00:00', ['estado' => 'cancelada']);
        $pastDestination = $this->makeClass($cycle, $this->schedule(5), '2026-09-30', '10:00:00');
        $octoberDestination = $this->makeClass($cycle, $this->schedule(6), '2026-10-20', '10:00:00');
        $decemberDestination = $this->makeClass($cycle, $this->schedule(1), '2026-12-05', '10:00:00');
        $this->actingAs($student, 'sanctum');

        foreach ([$octoberDestination, $decemberDestination, $reservedDestination, $cancelledDestination, $pastDestination] as $destination) {
            $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['clase_id']);
        }

        $this->assertSame('disponible', $credit->fresh()->estado);
    }

    public function test_recovery_class_options_include_future_classes_from_inactive_cycles()
    {
        $student = $this->yoguini();
        $inactiveCycle = $this->cycle('2026-10-01', '2026-10-31');
        $inactiveCycle->update(['activo' => false]);
        $schedule = $this->schedule(4);
        $class = $this->makeClass($inactiveCycle, $schedule, '2026-10-08', '12:00:00');
        $this->actingAs($student, 'sanctum');

        $this->getJson('/api/booking/recoveries/available-classes')
            ->assertOk()
            ->assertJsonFragment(['id' => $class->id, 'disponibles' => $class->cupo]);
    }

    public function test_recovery_class_options_exclude_classes_already_reserved_by_the_student()
    {
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $schedule = $this->schedule(4);
        $class = $this->makeClass($cycle, $schedule, '2026-10-08', '12:00:00');
        $this->reserve($student, $enrollment, $class);
        $this->actingAs($student, 'sanctum');

        $this->getJson('/api/booking/recoveries/available-classes')
            ->assertOk()
            ->assertJsonMissing(['id' => $class->id]);
    }

    public function test_cancelling_a_recovery_reservation_returns_the_same_credit_without_creating_a_new_one()
    {
        $student = $this->yoguini();
        $sourceCycle = $this->cycle('2026-10-01', '2026-10-31');
        $sourceEnrollment = $this->enrollment($student, $sourceCycle);
        $this->payEnrollment($student, $sourceEnrollment, $sourceCycle);
        $sourceSchedule = $this->schedule(2);
        $sourceClass = $this->makeClass($sourceCycle, $sourceSchedule, '2026-10-06', '10:00:00');
        $sourceReservation = $this->reserve($student, $sourceEnrollment, $sourceClass, 'cancelada_con_aviso');
        $credit = $this->credit($student, $sourceEnrollment, $sourceReservation, '2026-10-31');

        $destinationCycle = $this->cycle('2026-10-01', '2026-10-31');
        $destinationSchedule = $this->schedule(4);
        $destination = $this->makeClass($destinationCycle, $destinationSchedule, '2026-10-08', '12:00:00');
        $this->actingAs($student, 'sanctum');
        $reservation = app(RecuperacionService::class)->recover($student, $credit, $destination);

        $this->postJson("/api/booking/reservations/{$reservation->id}/cancel")
            ->assertOk()
            ->assertJsonPath('credito_devuelto', true);

        $this->assertDatabaseHas('reservas', ['id' => $reservation->id, 'estado' => 'cancelada_con_aviso']);
        $this->assertDatabaseHas('recuperaciones', [
            'id' => $credit->id,
            'estado' => 'disponible',
            'reserva_destino_id' => null,
            'vence_en' => '2026-10-31',
        ]);
        $this->assertDatabaseCount('recuperaciones', 1);
    }

    public function test_students_cannot_cancel_another_users_reservation_or_use_their_credit()
    {
        $owner = $this->yoguini();
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($owner, $cycle);
        $schedule = $this->schedule(2);
        $sourceClass = $this->makeClass($cycle, $schedule, '2026-10-02', '10:00:00');
        $sourceReservation = $this->reserve($owner, $enrollment, $sourceClass, 'cancelada_con_aviso');
        $credit = $this->credit($owner, $enrollment, $sourceReservation, '2026-10-31');
        $destination = $this->makeClass($cycle, $this->schedule(4), '2026-10-08', '12:00:00');
        $this->actingAs($student, 'sanctum');

        $this->postJson("/api/booking/reservations/{$sourceReservation->id}/cancel")
            ->assertForbidden();
        $this->postJson("/api/booking/recoveries/{$credit->id}/book", ['clase_id' => $destination->id])
            ->assertForbidden();

        $this->assertDatabaseHas('reservas', ['id' => $sourceReservation->id, 'estado' => 'cancelada_con_aviso']);
        $this->assertDatabaseHas('recuperaciones', ['id' => $credit->id, 'estado' => 'disponible']);
    }

    public function test_credits_endpoint_returns_only_the_authenticated_users_credits()
    {
        $student = $this->yoguini();
        $otherStudent = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $studentEnrollment = $this->enrollment($student, $cycle);
        $otherEnrollment = $this->enrollment($otherStudent, $cycle);
        $schedule = $this->schedule(2);
        $studentOrigin = $this->reserve($student, $studentEnrollment, $this->makeClass($cycle, $schedule, '2026-10-01', '07:00:00'), 'cancelada_con_aviso');
        $otherOrigin = $this->reserve($otherStudent, $otherEnrollment, $this->makeClass($cycle, $this->schedule(3), '2026-10-01', '07:30:00'), 'cancelada_con_aviso');
        $studentCredit = $this->credit($student, $studentEnrollment, $studentOrigin, '2026-10-31');
        $this->credit($otherStudent, $otherEnrollment, $otherOrigin, '2026-10-31');
        $this->actingAs($student, 'sanctum');

        $this->getJson('/api/booking/credits')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $studentCredit->id)
            ->assertJsonPath('0.vence_en', '2026-10-31')
            ->assertJsonPath('0.reserva_origen.clase.fecha', '2026-10-01');
    }

    public function test_admin_cancels_class_once_and_issues_one_credit_per_reservation()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $attendedStudent = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $attendedEnrollment = $this->enrollment($attendedStudent, $cycle);
        $schedule = $this->schedule(2);
        $class = $this->makeClass($cycle, $schedule, '2026-10-06', '10:00:00');
        $reservation = $this->reserve($student, $enrollment, $class);
        $attendedReservation = $this->reserve($attendedStudent, $attendedEnrollment, $class, 'asistio');
        $this->actingAs($admin, 'sanctum');

        $this->patchJson("/api/booking/admin/classes/{$class->id}/cancel")->assertOk();
        $this->patchJson("/api/booking/admin/classes/{$class->id}/cancel")->assertOk();

        $this->assertDatabaseHas('clases', ['id' => $class->id, 'estado' => 'cancelada']);
        $this->assertDatabaseHas('reservas', ['id' => $reservation->id, 'estado' => 'cancelada_con_aviso']);
        $this->assertDatabaseHas('reservas', ['id' => $attendedReservation->id, 'estado' => 'cancelada_con_aviso']);
        $this->assertDatabaseCount('recuperaciones', 2);
    }

    public function test_admin_cancelling_a_november_class_in_october_creates_a_november_credit()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-11-30');
        $enrollment = $this->enrollment($student, $cycle);
        $class = $this->makeClass($cycle, $this->schedule(4), '2026-11-05', '10:00:00');
        $reservation = $this->reserve($student, $enrollment, $class);
        $this->actingAs($admin, 'sanctum');

        $this->patchJson("/api/booking/admin/classes/{$class->id}/cancel")->assertOk();

        $this->assertDatabaseHas('recuperaciones', [
            'reserva_origen_id' => $reservation->id,
            'vence_en' => '2026-11-30',
            'estado' => 'disponible',
        ]);
    }

    public function test_admin_cannot_cancel_a_class_after_its_start_time()
    {
        $admin = $this->yoguini('Admin');
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $class = $this->makeClass($cycle, $this->schedule(2), '2026-10-01', '07:59:00');
        $this->actingAs($admin, 'sanctum');

        $this->patchJson("/api/booking/admin/classes/{$class->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['clase']);

        $this->assertDatabaseHas('clases', ['id' => $class->id, 'estado' => 'programada']);
        $this->assertDatabaseCount('recuperaciones', 0);
    }

    public function test_admin_can_filter_classes_and_fetch_class_reservations()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $otherCycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $firstClass = $this->makeClass($cycle, $this->schedule(2), '2026-10-06', '10:00:00');
        $this->makeClass($otherCycle, $this->schedule(3), '2026-10-07', '11:00:00');
        $this->reserve($student, $enrollment, $firstClass);
        $this->actingAs($admin, 'sanctum');

        $this->getJson('/api/booking/admin/cycles')
            ->assertOk()
            ->assertJsonFragment(['id' => $cycle->id]);

        $this->getJson('/api/booking/admin/classes')
            ->assertOk()
            ->assertJsonPath('0.id', $firstClass->id)
            ->assertJsonPath('0.reservas.0.yoguini.id', $student->id);

        $this->getJson("/api/booking/admin/classes?fecha=2026-10-06&ciclo_id={$cycle->id}")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $firstClass->id)
            ->assertJsonPath('0.disponibles', 9)
            ->assertJsonPath('0.reservas.0.yoguini.id', $student->id);

        $this->getJson("/api/booking/admin/classes/{$firstClass->id}/reservations")
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.yoguini.id', $student->id);
    }

    public function test_admin_cancellation_of_recovery_class_returns_original_credit_without_chaining()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $sourceCycle = $this->cycle('2026-10-01', '2026-10-31');
        $sourceEnrollment = $this->enrollment($student, $sourceCycle);
        $this->payEnrollment($student, $sourceEnrollment, $sourceCycle);
        $sourceSchedule = $this->schedule(2);
        $sourceClass = $this->makeClass($sourceCycle, $sourceSchedule, '2026-10-06', '10:00:00');
        $sourceReservation = $this->reserve($student, $sourceEnrollment, $sourceClass, 'cancelada_con_aviso');
        $credit = $this->credit($student, $sourceEnrollment, $sourceReservation, '2026-10-31');

        $destinationCycle = $this->cycle('2026-10-01', '2026-10-31');
        $destinationSchedule = $this->schedule(4);
        $destination = $this->makeClass($destinationCycle, $destinationSchedule, '2026-10-08', '12:00:00');
        $this->actingAs($student, 'sanctum');
        $recovery = app(RecuperacionService::class)->recover($student, $credit, $destination);
        $this->actingAs($admin, 'sanctum');

        $this->patchJson("/api/booking/admin/classes/{$destination->id}/cancel")->assertOk();

        $this->assertDatabaseHas('recuperaciones', [
            'id' => $credit->id,
            'estado' => 'disponible',
            'reserva_destino_id' => null,
        ]);
        $this->assertDatabaseCount('recuperaciones', 1);
        $this->assertDatabaseHas('reservas', ['id' => $recovery->id, 'estado' => 'cancelada_con_aviso']);
    }

    public function test_admin_routes_reject_non_admin_users()
    {
        $student = $this->yoguini('user');
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $schedule = $this->schedule(2);
        $class = $this->makeClass($cycle, $schedule, '2026-10-06', '10:00:00');
        $enrollment = $this->enrollment($student, $cycle);
        $reservation = $this->reserve($student, $enrollment, $class);
        $holiday = Feriado::create(['fecha' => '2026-10-10', 'descripcion' => 'Authorization test']);
        $bindingIds = [
            'clase' => $class->id,
            'ciclo' => $cycle->id,
            'horario' => $schedule->id,
            'reserva' => $reservation->id,
            'feriado' => $holiday->id,
        ];
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(function ($route) {
                return strpos($route->uri(), 'api/booking/admin/') === 0;
            })
            ->flatMap(function ($route) use ($bindingIds) {
                $uri = '/'.preg_replace_callback('/\{([^}?]+)\??\}/', function ($match) use ($bindingIds) {
                    return $bindingIds[$match[1]] ?? '1';
                }, $route->uri());
                return collect($route->methods())
                    ->filter(function ($method) {
                        return in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true);
                    })
                    ->map(function ($method) use ($uri) {
                        return [$method, $uri];
                    });
            })
            ->values();
        $this->assertNotEmpty($routes);

        foreach ($routes as [$method, $uri]) {
            $this->call($method, $uri, [], [], [], ['HTTP_ACCEPT' => 'application/json'])
                ->assertUnauthorized();
        }

        foreach ($routes as [$method, $uri]) {
            $this->actingAs($student, 'sanctum')
                ->call($method, $uri, [], [], [], ['HTTP_ACCEPT' => 'application/json'])
                ->assertForbidden();
        }

        $this->getJson('/api/yoguinis')->assertForbidden();
    }

    public function test_yoguini_with_booking_history_cannot_be_deleted()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $schedule = $this->schedule(2);
        $class = $this->makeClass($cycle, $schedule, '2026-10-06', '10:00:00');
        $this->reserve($student, $enrollment, $class);
        $this->actingAs($admin, 'sanctum');

        $this->deleteJson("/api/yoguinis/{$student->id}")
            ->assertStatus(409)
            ->assertJsonFragment(['message' => 'No se puede eliminar esta ficha porque tiene historial de reservas.']);

        $this->assertDatabaseHas('yoguinis', ['id' => $student->id]);
        $this->assertDatabaseCount('reservas', 1);
    }

    public function test_marking_absence_does_not_create_recovery_credit()
    {
        $admin = $this->yoguini('Admin');
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-10-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $schedule = $this->schedule(2);
        $class = $this->makeClass($cycle, $schedule, '2026-10-06', '10:00:00');
        $reservation = $this->reserve($student, $enrollment, $class);
        $this->actingAs($admin, 'sanctum');
        Carbon::setTestNow(Carbon::parse('2026-10-06 11:00:00', 'America/Argentina/Buenos_Aires'));

        $this->postJson("/api/booking/admin/classes/{$class->id}/complete")->assertOk();

        $this->patchJson("/api/booking/admin/reservations/{$reservation->id}/attendance", ['estado' => 'falto'])
            ->assertOk();
        $this->assertDatabaseHas('reservas', ['id' => $reservation->id, 'estado' => 'falto']);
        $this->assertDatabaseCount('recuperaciones', 0);
    }

    public function test_expiration_command_marks_only_available_credits_past_their_expiry_date()
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:30:00', 'America/Argentina/Buenos_Aires'));
        $this->assertSame('America/Argentina/Buenos_Aires', config('app.timezone'));
        $student = $this->yoguini();
        $cycle = $this->cycle('2026-09-01', '2026-10-31');
        $enrollment = $this->enrollment($student, $cycle);
        $schedule = $this->schedule(2);
        $expiredReservation = $this->reserve(
            $student,
            $enrollment,
            $this->makeClass($cycle, $schedule, '2026-09-08', '10:00:00'),
            'cancelada_con_aviso'
        );
        $availableReservation = $this->reserve(
            $student,
            $enrollment,
            $this->makeClass($cycle, $schedule, '2026-09-15', '10:00:00'),
            'cancelada_con_aviso'
        );
        $dueTodayReservation = $this->reserve(
            $student,
            $enrollment,
            $this->makeClass($cycle, $schedule, '2026-09-22', '10:00:00'),
            'cancelada_con_aviso'
        );
        $expired = $this->credit($student, $enrollment, $expiredReservation, '2026-09-30');
        $available = $this->credit($student, $enrollment, $availableReservation, '2026-10-31');
        $dueToday = $this->credit($student, $enrollment, $dueTodayReservation, '2026-10-01');

        $this->artisan('booking:expire-credits')->assertExitCode(0);
        $this->artisan('booking:expire-credits')->assertExitCode(0);

        $this->assertSame('vencida', $expired->fresh()->estado);
        $this->assertSame('disponible', $available->fresh()->estado);
        $this->assertSame('disponible', $dueToday->fresh()->estado);
        $this->assertArrayHasKey('booking:expire-credits', \Illuminate\Support\Facades\Artisan::all());
    }

    private function monthlyCharge(Inscripcion $enrollment, Ciclo $cycle, $month = '2026-10')
    {
        return app(CargoService::class)->createMonthly($enrollment, $cycle, $month, 100000);
    }

    private function payEnrollment(Yoguini $student, Inscripcion $enrollment, Ciclo $cycle, $month = '2026-10')
    {
        $charge = $this->monthlyCharge($enrollment, $cycle, $month);
        app(PagoService::class)->registrar($student, [
            'monto' => $charge->monto_final,
            'fecha_pago' => '2026-10-01',
            'metodo' => 'efectivo',
            'cargo_id' => $charge->id,
        ], $student);
        return $charge->fresh();
    }

    private function yoguini($perfil = 'user')
    {
        return Yoguini::factory()->create(['perfil' => $perfil]);
    }

    private function schedule($weekday, array $attributes = [])
    {
        return Horario::create(array_merge([
            'dia_semana' => $weekday,
            'hora_inicio' => '10:00:00',
            'duracion_min' => 60,
            'nivel' => 'General',
            'profesor' => 'Instructor',
            'cupo' => 10,
            'activo' => true,
        ], $attributes));
    }

    private function cycle($start, $end, $weeklyClasses = 1)
    {
        return Ciclo::create([
            'nombre' => 'Cycle',
            'fecha_inicio' => $start,
            'fecha_fin' => $end,
            'clases_por_semana' => $weeklyClasses,
            'precio' => '1000.00',
            'activo' => true,
        ]);
    }

    private function makeClass(Ciclo $cycle, Horario $schedule, $date, $time, array $attributes = [])
    {
        return Clase::create(array_merge([
            'ciclo_id' => $cycle->id,
            'horario_id' => $schedule->id,
            'fecha' => $date,
            'hora_inicio' => $time,
            'duracion_min' => $schedule->duracion_min,
            'nivel' => $schedule->nivel,
            'profesor' => $schedule->profesor,
            'cupo' => $schedule->cupo,
            'estado' => 'programada',
        ], $attributes));
    }

    private function enrollment(Yoguini $yoguini, Ciclo $cycle)
    {
        return Inscripcion::create([
            'user_id' => $yoguini->id,
            'ciclo_id' => $cycle->id,
            'estado' => 'activa',
            'precio' => $cycle->precio,
        ]);
    }

    private function reserve(Yoguini $yoguini, Inscripcion $enrollment, Clase $class, $state = 'reservada')
    {
        return Reserva::create([
            'inscripcion_id' => $enrollment->id,
            'user_id' => $yoguini->id,
            'clase_id' => $class->id,
            'tipo' => 'regular',
            'estado' => $state,
        ]);
    }

    private function credit(Yoguini $yoguini, Inscripcion $enrollment, Reserva $reservation, $expires)
    {
        return Recuperacion::create([
            'reserva_origen_id' => $reservation->id,
            'user_id' => $yoguini->id,
            'inscripcion_id' => $enrollment->id,
            'vence_en' => $expires,
            'estado' => 'disponible',
        ]);
    }
}