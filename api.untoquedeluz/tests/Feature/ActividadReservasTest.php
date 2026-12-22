<?php

namespace Tests\Feature;

use App\Models\Actividade;
use App\Models\Yoguini;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActividadReservasTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Yoguini
    {
        return Yoguini::factory()->create(['perfil' => 'Admin']);
    }

    private function data(array $overrides = []): array
    {
        return array_merge(['fecha' => '2099-12-30', 'hora_inicio' => '18:30', 'cupo' => 1, 'precio' => '100.50', 'sena' => '25.00'], $overrides);
    }

    private function encounter(array $overrides = []): int
    {
        $activity = Actividade::create(['titulo' => 'Taller']);
        return $activity->encuentros()->create($this->data($overrides))->id;
    }

    private function contact(string $email = 'guest@example.test'): array
    {
        return ['email' => $email, 'telefono' => '123456', 'acepta_privacidad' => true];
    }

    public function test_create_is_atomic_and_legacy_creation_returns_id(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $this->postJson('/api/actividades', ['titulo' => 'Mal', 'encuentro' => $this->data(['sena' => '101'])])->assertUnprocessable();
        $this->assertDatabaseCount('actividades', 0);
        $id = $this->postJson('/api/actividades', ['titulo' => 'Taller', 'encuentro' => $this->data()])->assertCreated()->json('id');
        $this->assertDatabaseHas('actividad_encuentros', ['actividad_id' => $id, 'precio' => '100.50']);
        $legacy = $this->postJson('/api/actividades', ['titulo' => 'Informativa'])->assertCreated()->json('id');
        $this->assertDatabaseMissing('actividad_encuentros', ['actividad_id' => $legacy]);
        $this->deleteJson('/api/actividades/'.$id)->assertOk()->assertJsonPath('codigo', 200);
        $this->assertDatabaseMissing('actividad_encuentros', ['actividad_id' => $id]);
    }

    public function test_guest_booking_capacity_duplicate_cancellation_and_snapshot(): void
    {
        $id = $this->encounter();
        $url = "/api/actividad-encuentros/$id/reservas";
        $reserva = $this->postJson($url, $this->contact('  Guest@Example.test '))->assertCreated()
            ->assertJsonMissingPath('email')->json('id');
        $this->assertDatabaseHas('actividad_reservas', [
            'id' => $reserva, 'email' => 'guest@example.test', 'user_id' => null,
            'estado' => 'pendiente_sena', 'precio' => '100.50', 'sena' => '25.00',
            'privacidad_version' => config('legal.policy_version'),
        ]);
        $this->assertNotNull(DB::table('actividad_reservas')->where('id', $reserva)->value('privacidad_aceptada_en'));
        $this->postJson($url, $this->contact('GUEST@example.test'))->assertStatus(409);
        $this->postJson($url, $this->contact('otro@example.test'))->assertStatus(409);
        $this->getJson('/api/actividades')->assertOk()->assertJsonPath('0.encuentros.0.disponibles', 0)
            ->assertJsonMissing(['email' => 'guest@example.test'])->assertJsonMissing(['telefono' => '123456']);

        $this->actingAs($this->admin(), 'sanctum');
        $this->patchJson("/api/admin/actividad-encuentros/$id", ['precio' => '200.00', 'sena' => '50'])->assertOk();
        $this->patchJson("/api/admin/actividad-reservas/$reserva", ['estado' => 'confirmada'])->assertOk();
        $this->patchJson("/api/admin/actividad-reservas/$reserva", ['estado' => 'confirmada'])->assertOk();
        $this->patchJson("/api/admin/actividad-reservas/$reserva", ['estado' => 'cancelada'])->assertOk();
        $this->patchJson("/api/admin/actividad-reservas/$reserva", ['estado' => 'cancelada'])->assertOk();
        $this->patchJson("/api/admin/actividad-reservas/$reserva", ['estado' => 'confirmada'])->assertStatus(409);
        $this->postJson($url, $this->contact())->assertCreated();
        $this->assertDatabaseHas('actividad_reservas', ['id' => $reserva, 'precio' => '100.50', 'sena' => '25.00']);
        $this->assertDatabaseHas('actividad_reservas', ['encuentro_id' => $id, 'estado' => 'pendiente_sena', 'precio' => '200.00', 'sena' => '50.00']);
        $this->assertDatabaseCount('actividad_reservas', 2);
    }

    public function test_sanctum_user_export_and_delete_protection(): void
    {
        $id = $this->encounter();
        $user = Yoguini::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->postJson("/api/actividad-encuentros/$id/reservas", $this->contact())->assertCreated();
        $this->assertDatabaseHas('actividad_reservas', ['encuentro_id' => $id, 'user_id' => $user->id]);
        $this->withToken($token)->getJson('/api/profile/export')->assertOk()
            ->assertJsonPath('reservas_actividades.0.encuentro.actividad.titulo', 'Taller');
        $this->actingAs($this->admin(), 'sanctum')->deleteJson('/api/yoguinis/'.$user->id)->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar esta ficha porque tiene historial de reservas.');
    }

    public function test_admin_security_management_and_filters(): void
    {
        $id = $this->encounter(['cupo' => 2]);
        $actividadId = DB::table('actividad_encuentros')->where('id', $id)->value('actividad_id');
        $this->postJson("/api/actividad-encuentros/$id/reservas", $this->contact())->assertCreated();
        $this->getJson('/api/admin/actividad-reservas')->assertUnauthorized();
        $user = Yoguini::factory()->create();
        $this->actingAs($user, 'sanctum')->getJson('/api/admin/actividad-reservas')->assertForbidden();
        $user->consentimientos()->delete();
        $this->actingAs($user, 'sanctum')->getJson('/api/admin/actividad-reservas')->assertStatus(428);
        $admin = $this->admin();
        $this->actingAs($admin, 'sanctum');
        $this->getJson('/api/admin/actividad-reservas?actividad_id='.$actividadId)->assertOk()
            ->assertJsonPath('0.email', 'guest@example.test')
            ->assertJsonPath('0.encuentro.actividad.titulo', 'Taller');
        $this->getJson('/api/admin/actividad-reservas?actividad_id=999999')->assertExactJson([]);
        $this->getJson("/api/admin/actividades/$actividadId/encuentros")->assertOk()->assertJsonPath('0.disponibles', 1);
        $this->patchJson("/api/admin/actividad-encuentros/$id", ['estado' => 'cancelado'])->assertStatus(409);
        $this->patchJson("/api/admin/actividad-encuentros/$id", ['fecha' => '2099-12-31'])->assertStatus(409);
        $this->patchJson("/api/admin/actividad-encuentros/$id", ['cupo' => 0])->assertUnprocessable();
        $this->postJson("/api/admin/actividades/$actividadId/encuentros", $this->data())->assertCreated();
        $this->postJson("/api/admin/actividades/$actividadId/encuentros", $this->data(['precio' => '1.234']))->assertUnprocessable();
    }

    public function test_capacity_cannot_be_reduced_below_active_reservations(): void
    {
        $id = $this->encounter(['cupo' => 3]);
        $this->postJson("/api/actividad-encuentros/$id/reservas", $this->contact('uno@example.test'))->assertCreated();
        $this->postJson("/api/actividad-encuentros/$id/reservas", $this->contact('dos@example.test'))->assertCreated();
        $this->actingAs($this->admin(), 'sanctum');
        $this->patchJson("/api/admin/actividad-encuentros/$id", ['cupo' => 1])->assertStatus(409);
        $this->patchJson("/api/admin/actividad-encuentros/$id", ['cupo' => 2])->assertOk()->assertJsonPath('disponibles', 0);
    }

    public function test_guest_email_does_not_link_an_existing_user(): void
    {
        $id = $this->encounter();
        $user = Yoguini::factory()->create(['email' => 'guest@example.test']);
        $this->postJson("/api/actividad-encuentros/$id/reservas", $this->contact())->assertCreated();
        $this->assertDatabaseHas('actividad_reservas', ['encuentro_id' => $id, 'email' => $user->email, 'user_id' => null]);
    }

    public function test_validation_cancelled_encounters_and_privacy(): void
    {
        $id = $this->encounter();
        $this->postJson("/api/actividad-encuentros/$id/reservas", array_merge($this->contact(), ['acepta_privacidad' => false]))->assertUnprocessable();
        $this->postJson("/api/actividad-encuentros/$id/reservas", array_merge($this->contact(), ['email' => ['x']]))->assertUnprocessable();
        $this->actingAs($this->admin(), 'sanctum');
        $activityId = DB::table('actividad_encuentros')->where('id', $id)->value('actividad_id');
        $this->postJson("/api/admin/actividades/$activityId/encuentros", $this->data(['fecha' => '2000-01-01']))->assertUnprocessable();
        $this->patchJson("/api/admin/actividad-encuentros/$id", ['estado' => 'cancelado'])->assertOk();
        $this->patchJson("/api/admin/actividad-encuentros/$id", ['estado' => 'activo'])->assertStatus(409);
        $this->getJson('/api/actividades')->assertJsonPath('0.encuentros', []);
        $this->postJson("/api/actividad-encuentros/$id/reservas", $this->contact())->assertStatus(409);
    }

    public function test_public_list_excludes_past_encounters_including_earlier_today(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2030-01-02 12:00:00', config('app.timezone')));
        $activity = Actividade::create(['titulo' => 'Fechas']);
        foreach ([
            $this->data(['fecha' => '2030-01-01', 'hora_inicio' => '18:00']),
            $this->data(['fecha' => '2030-01-02', 'hora_inicio' => '11:59']),
            $this->data(['fecha' => '2030-01-02', 'hora_inicio' => '12:00']),
            $this->data(['fecha' => '2030-01-02', 'hora_inicio' => '12:01']),
        ] as $data) {
            $activity->encuentros()->create($data);
        }
        $this->getJson('/api/actividades')->assertOk()->assertJsonCount(1, '0.encuentros')
            ->assertJsonPath('0.encuentros.0.hora_inicio', '12:01');
    }

    public function test_public_reservation_rate_limit(): void
    {
        $id = $this->encounter();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/api/actividad-encuentros/$id/reservas", [])->assertUnprocessable();
        }
        $this->postJson("/api/actividad-encuentros/$id/reservas", [])->assertStatus(429);
    }
}
