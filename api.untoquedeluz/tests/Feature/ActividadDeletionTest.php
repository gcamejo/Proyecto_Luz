<?php

namespace Tests\Feature;

use App\Models\Actividade;
use App\Models\PagoIndependiente;
use App\Models\Yoguini;
use App\Services\PagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActividadDeletionTest extends TestCase
{
    use RefreshDatabase;

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Yoguini::factory()->create(['perfil' => 'Admin']);
    }

    private function fixture(string $state = 'cancelada'): array
    {
        $activity = Actividade::create(['titulo' => 'Taller']);
        $encounter = $activity->encuentros()->create([
            'fecha' => '2099-12-30', 'hora_inicio' => '18:30', 'cupo' => 3,
            'precio' => '100.50', 'sena' => '25.00', 'estado' => 'activo',
        ]);
        $reservation = $encounter->reservas()->create([
            'email' => 'guest@example.test', 'telefono' => '123456', 'estado' => $state,
            'precio' => '100.50', 'sena' => '25.00', 'privacidad_version' => 'test',
            'privacidad_aceptada_en' => now(),
        ]);
        return [$activity, $encounter, $reservation];
    }

    private function payment(array $extra = []): PagoIndependiente
    {
        return PagoIndependiente::create(array_merge([
            'nombre' => 'Invitada', 'concepto' => 'Aporte',
            'monto' => '100.50', 'fecha_pago' => '2026-01-01', 'metodo' => 'efectivo',
            'nota' => 'Nota original', 'registrado_por' => $this->admin->id,
        ], $extra));
    }

    public function test_both_routes_require_admin_and_legal_consent(): void
    {
        [$activity] = $this->fixture();
        $impact = "/api/admin/actividades/{$activity->id}/delete-impact";
        $delete = "/api/actividades/{$activity->id}";
        $this->getJson($impact)->assertUnauthorized();
        $this->deleteJson($delete)->assertUnauthorized();
        $this->actingAs(Yoguini::factory()->create(), 'sanctum');
        $this->getJson($impact)->assertForbidden();
        $this->deleteJson($delete)->assertForbidden();
        $this->admin->consentimientos()->delete();
        $this->actingAs($this->admin, 'sanctum');
        $this->getJson($impact)->assertStatus(428);
        $this->deleteJson($delete)->assertStatus(428);
        $this->assertDatabaseHas('actividades', ['id' => $activity->id]);
    }

    public function test_pending_and_confirmed_reservations_block_deletion_without_changing_anything(): void
    {
        $this->actingAs($this->admin, 'sanctum');
        foreach (['pendiente_sena', 'confirmada'] as $state) {
            [$activity, $encounter, $reservation] = $this->fixture($state);
            $payment = $this->payment(['actividad_id' => $activity->id, 'reserva_id' => $reservation->id]);
            $this->getJson("/api/admin/actividades/{$activity->id}/delete-impact")
                ->assertOk()->assertJsonPath('reservas_activas', 1)
                ->assertJsonPath('pagos.0.id', $payment->id);
            $this->deleteJson("/api/actividades/{$activity->id}", [
                'pagos' => [['id' => $payment->id, 'eliminar' => true]],
            ])->assertStatus(409);
            $this->assertDatabaseHas('actividades', ['id' => $activity->id]);
            $this->assertDatabaseHas('actividad_encuentros', ['id' => $encounter->id]);
            $this->assertDatabaseHas('actividad_reservas', ['id' => $reservation->id, 'estado' => $state]);
            $this->assertDatabaseHas('pagos_independientes', ['id' => $payment->id]);
        }
    }

    public function test_cancelled_bookings_and_selected_payments_are_deleted_and_history_preserved(): void
    {
        [$activity, $encounter, $reservation] = $this->fixture();
        $keep = $this->payment(['actividad_id' => $activity->id, 'reserva_id' => $reservation->id, 'concepto' => null]);
        $remove = $this->payment(['actividad_id' => $activity->id]);
        // Include dependencies linked only through a reservation, even if old data is inconsistent.
        $indirect = $this->payment(['reserva_id' => $reservation->id, 'concepto' => 'Seña']);
        [$otherActivity, , $otherReservation] = $this->fixture();
        $unrelated = $this->payment(['actividad_id' => $otherActivity->id, 'reserva_id' => $otherReservation->id]);
        $student = Yoguini::factory()->create();
        $studentPayment = app(PagoService::class)->registrar($student, [
            'monto' => '300.00', 'fecha_pago' => '2026-01-01', 'metodo' => 'efectivo',
        ], $this->admin);

        $this->actingAs($this->admin, 'sanctum');
        $this->getJson("/api/admin/actividades/{$activity->id}/delete-impact")
            ->assertOk()->assertJsonPath('reservas_activas', 0)->assertJsonCount(3, 'pagos')
            ->assertJsonPath('pagos.0.nombre', 'Invitada')->assertJsonPath('pagos.0.monto', '100.50')
            ->assertJsonPath('pagos.0.fecha_pago', '2026-01-01')->assertJsonPath('pagos.0.estado', 'vigente');
        $this->deleteJson("/api/actividades/{$activity->id}", ['pagos' => [
            ['id' => $keep->id, 'eliminar' => false],
            ['id' => $remove->id, 'eliminar' => true],
            ['id' => $indirect->id, 'eliminar' => false],
        ]])->assertOk()->assertJsonPath('codigo', 200);

        $this->assertDatabaseMissing('actividades', ['id' => $activity->id]);
        $this->assertDatabaseMissing('actividad_encuentros', ['id' => $encounter->id]);
        $this->assertDatabaseMissing('actividad_reservas', ['id' => $reservation->id]);
        $this->assertDatabaseMissing('pagos_independientes', ['id' => $remove->id]);
        $this->assertDatabaseHas('pagos_independientes', ['id' => $keep->id, 'actividad_id' => null, 'reserva_id' => null, 'nota' => 'Nota original']);
        $this->assertDatabaseHas('pagos_independientes', ['id' => $unrelated->id, 'actividad_id' => $otherActivity->id, 'reserva_id' => $otherReservation->id]);
        $this->assertDatabaseHas('pagos', ['id' => $studentPayment['pago']->id]);
        $payments = $this->getJson('/api/payments/admin/standalone-payments')->assertOk()->json();
        $kept = collect($payments)->firstWhere('id', $keep->id);
        $this->assertSame('Taller', $kept['historial_eliminacion'][0]['actividad']['titulo']);
        $this->assertSame($activity->id, $kept['historial_eliminacion'][0]['actividad']['id']);
        $this->assertSame('Taller', $kept['historial_eliminacion'][0]['concepto']);
        $this->assertSame($reservation->id, $kept['historial_eliminacion'][0]['reserva']['id']);
        $this->assertSame('guest@example.test', $kept['historial_eliminacion'][0]['reserva']['email']);
        $this->assertSame('123456', $kept['historial_eliminacion'][0]['reserva']['telefono']);
        $this->assertSame('2099-12-30', $kept['historial_eliminacion'][0]['reserva']['encuentro']['fecha']);
        $this->assertSame('Nota original', $kept['nota']);
        $this->assertNull($kept['actividad']);
        $this->assertNull($kept['reserva']);
        $this->assertSame('Seña', collect($payments)->firstWhere('id', $indirect->id)['historial_eliminacion'][0]['concepto']);
        $this->patchJson("/api/payments/admin/standalone-payments/{$keep->id}/void", ['motivo' => 'Error'])
            ->assertOk()->assertJsonPath('historial_eliminacion.0.actividad.titulo', 'Taller');
    }

    public function test_stale_missing_extra_and_invalid_decisions_do_not_delete_anything(): void
    {
        [$activity, $encounter, $reservation] = $this->fixture();
        $one = $this->payment(['actividad_id' => $activity->id]);
        $this->actingAs($this->admin, 'sanctum');
        $url = "/api/actividades/{$activity->id}";
        $this->getJson("/api/admin/actividades/{$activity->id}/delete-impact")->assertJsonCount(1, 'pagos');
        $two = $this->payment(['actividad_id' => $activity->id]);
        $this->deleteJson($url)->assertStatus(409);
        $this->deleteJson($url, ['pagos' => [['id' => $one->id, 'eliminar' => true]]])->assertStatus(409);
        $this->deleteJson($url, ['pagos' => [
            ['id' => $one->id, 'eliminar' => true], ['id' => $two->id, 'eliminar' => false],
            ['id' => 99999, 'eliminar' => true],
        ]])->assertStatus(409);
        $this->deleteJson($url, ['pagos' => [['id' => $one->id, 'eliminar' => 'false']]])->assertUnprocessable();
        $this->deleteJson($url, ['pagos' => [
            ['id' => $one->id, 'eliminar' => true], ['id' => $one->id, 'eliminar' => false],
        ]])->assertUnprocessable();
        $this->assertDatabaseHas('actividades', ['id' => $activity->id]);
        $this->assertDatabaseHas('actividad_encuentros', ['id' => $encounter->id]);
        $this->assertDatabaseHas('actividad_reservas', ['id' => $reservation->id]);
        $this->assertDatabaseHas('pagos_independientes', ['id' => $one->id]);
        $this->assertDatabaseHas('pagos_independientes', ['id' => $two->id]);
    }

    public function test_without_payments_legacy_empty_body_and_empty_array_are_accepted(): void
    {
        $this->actingAs($this->admin, 'sanctum');
        [$first] = $this->fixture();
        [$second] = $this->fixture();
        $this->getJson("/api/admin/actividades/{$first->id}/delete-impact")
            ->assertExactJson(['reservas_activas' => 0, 'pagos' => []]);
        $this->deleteJson("/api/actividades/{$first->id}")->assertOk()->assertJsonStructure(['codigo', 'mensaje']);
        $this->deleteJson("/api/actividades/{$second->id}", ['pagos' => []])->assertOk();
        $this->getJson("/api/admin/actividades/{$first->id}/delete-impact")->assertNotFound();
        $this->deleteJson("/api/actividades/{$first->id}")->assertNotFound();
    }

    public function test_an_unexpected_reservation_state_fails_closed(): void
    {
        [$activity, , $reservation] = $this->fixture('desconocida');
        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/actividades/{$activity->id}")->assertStatus(409);
        $this->assertDatabaseHas('actividad_reservas', ['id' => $reservation->id, 'estado' => 'desconocida']);
    }

    public function test_cross_linked_payment_keeps_unrelated_activity_and_accumulates_snapshots(): void
    {
        [$first, , $reservation] = $this->fixture();
        [$second] = $this->fixture();
        $payment = $this->payment(['actividad_id' => $second->id, 'reserva_id' => $reservation->id]);
        $this->actingAs($this->admin, 'sanctum');
        $decision = ['pagos' => [['id' => $payment->id, 'eliminar' => false]]];
        $this->deleteJson("/api/actividades/{$first->id}", $decision)->assertOk();
        $this->assertDatabaseHas('pagos_independientes', [
            'id' => $payment->id, 'actividad_id' => $second->id, 'reserva_id' => null,
        ]);
        $this->deleteJson("/api/actividades/{$second->id}", $decision)->assertOk();
        $history = $payment->fresh()->historial_eliminacion;
        $this->assertCount(2, $history);
        $this->assertSame($first->id, $history[0]['actividad']['id']);
        $this->assertSame($reservation->id, $history[0]['reserva']['id']);
        $this->assertSame($second->id, $history[1]['actividad']['id']);
        $this->assertNull($history[1]['reserva']);
    }

    public function test_database_failure_rolls_back_payment_changes_and_deletions(): void
    {
        [$activity, $encounter, $reservation] = $this->fixture();
        $keep = $this->payment(['actividad_id' => $activity->id, 'reserva_id' => $reservation->id]);
        $remove = $this->payment(['actividad_id' => $activity->id]);
        DB::unprepared("CREATE TRIGGER fail_activity_delete BEFORE DELETE ON actividad_encuentros BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/actividades/{$activity->id}", ['pagos' => [
            ['id' => $keep->id, 'eliminar' => false], ['id' => $remove->id, 'eliminar' => true],
        ]])->assertStatus(500);
        $this->assertDatabaseHas('actividades', ['id' => $activity->id]);
        $this->assertDatabaseHas('actividad_encuentros', ['id' => $encounter->id]);
        $this->assertDatabaseHas('actividad_reservas', ['id' => $reservation->id]);
        $this->assertDatabaseHas('pagos_independientes', ['id' => $keep->id, 'actividad_id' => $activity->id, 'reserva_id' => $reservation->id, 'historial_eliminacion' => null]);
        $this->assertDatabaseHas('pagos_independientes', ['id' => $remove->id]);
    }
}
