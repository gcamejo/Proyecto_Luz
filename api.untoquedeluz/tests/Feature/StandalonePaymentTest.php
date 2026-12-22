<?php

namespace Tests\Feature;

use App\Models\Actividade;
use App\Models\Pago;
use App\Models\Yoguini;
use App\Services\PagoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StandalonePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/payments/admin/standalone-payments';
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-14 12:00:00', config('app.timezone')));
        $this->admin = Yoguini::factory()->create(['perfil' => 'Admin']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payment(array $extra = []): array
    {
        return array_merge([
            'nombre' => 'Invitada Ejemplo', 'concepto' => 'Aporte libre',
            'monto' => '150.25', 'fecha_pago' => '2026-10-14', 'metodo' => 'efectivo',
        ], $extra);
    }

    private function reservation(): array
    {
        $activity = Actividade::create(['titulo' => 'Taller']);
        $encounter = $activity->encuentros()->create([
            'fecha' => '2099-12-30', 'hora_inicio' => '18:30', 'cupo' => 3,
            'precio' => '100.50', 'sena' => '25.00', 'estado' => 'activo',
        ]);
        $reservation = $encounter->reservas()->create([
            'email' => 'guest@example.test', 'telefono' => '123456', 'estado' => 'pendiente_sena',
            'precio' => '100.50', 'sena' => '25.00', 'privacidad_version' => 'test',
            'privacidad_aceptada_en' => now(),
        ]);
        return [$activity, $encounter, $reservation];
    }

    public function test_guest_payment_filters_and_student_ledger_remain_independent(): void
    {
        $student = Yoguini::factory()->create();
        app(PagoService::class)->registrar($student, [
            'monto' => '300.00', 'fecha_pago' => '2026-10-14', 'metodo' => 'efectivo',
        ], $this->admin);
        $this->actingAs($this->admin, 'sanctum');
        $before = $this->getJson('/api/payments/admin/summary?periodo=2026-10')->assertOk()->json();
        $account = $this->getJson('/api/payments/admin/students/'.$student->id)->assertOk()->json();

        $response = $this->postJson(self::URL, $this->payment(['monto' => 150.25, 'referencia' => 'R1', 'nota' => 'Nota']))
            ->assertCreated()->assertJsonPath('nombre', 'Invitada Ejemplo')
            ->assertJsonPath('monto', '150.25')->assertJsonPath('estado', 'vigente')
            ->assertJsonPath('actividad', null)->assertJsonPath('reserva', null)
            ->assertJsonPath('registrado_por', $this->admin->id);
        $id = $response->json('id');
        $this->postJson(self::URL, $this->payment(['fecha_pago' => '2026-09-30']))->assertCreated();
        $this->getJson(self::URL.'?periodo=2026-10')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id);
        $this->getJson(self::URL.'?periodo=2026-13')->assertUnprocessable();
        $this->assertSame($before, $this->getJson('/api/payments/admin/summary?periodo=2026-10')->json());
        $this->assertSame($account, $this->getJson('/api/payments/admin/students/'.$student->id)->json());
        $this->assertSame(1, Pago::count());
        $this->patchJson(self::URL.'/'.$id.'/void', ['motivo' => 'Error'])->assertOk();
        $this->assertSame($before, $this->getJson('/api/payments/admin/summary?periodo=2026-10')->json());
        $this->assertSame($account, $this->getJson('/api/payments/admin/students/'.$student->id)->json());
    }

    public function test_linked_payment_preserves_reservation_and_exposes_related_data(): void
    {
        [$activity, $encounter, $reservation] = $this->reservation();
        $this->actingAs($this->admin, 'sanctum');
        $data = $this->payment(['concepto' => null, 'actividad_id' => $activity->id, 'reserva_id' => $reservation->id]);
        $id = $this->postJson(self::URL, $data)->assertCreated()
            ->assertJsonPath('actividad.titulo', 'Taller')
            ->assertJsonPath('reserva.email', 'guest@example.test')
            ->assertJsonPath('reserva.encuentro.fecha', '2099-12-30')
            ->assertJsonPath('reserva.encuentro.hora_inicio', '18:30')
            ->assertJsonPath('reserva.encuentro.id', $encounter->id)->json('id');
        $this->assertSame('pendiente_sena', $reservation->fresh()->estado);
        $this->getJson(self::URL.'?actividad_id='.$activity->id.'&reserva_id='.$reservation->id)
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id);
        $this->patchJson(self::URL.'/'.$id.'/void', ['motivo' => 'Error de carga'])->assertOk()
            ->assertJsonPath('estado', 'anulado')->assertJsonPath('anulado_por', $this->admin->id)
            ->assertJsonPath('motivo_anulacion', 'Error de carga')->assertJsonPath('reserva.email', 'guest@example.test');
        $this->assertNotNull($this->getJson(self::URL.'?estado=anulado')->json('0.anulado_en'));
        $this->assertSame('pendiente_sena', $reservation->fresh()->estado);
        $this->patchJson(self::URL.'/'.$id.'/void', ['motivo' => 'Otra razón'])->assertUnprocessable();
        $this->assertDatabaseHas('pagos_independientes', ['id' => $id, 'motivo_anulacion' => 'Error de carga', 'estado' => 'anulado']);
    }

    public function test_validation_and_activity_reservation_consistency(): void
    {
        [$activity, , $reservation] = $this->reservation();
        [$other] = $this->reservation();
        $this->actingAs($this->admin, 'sanctum');
        foreach ([
            ['nombre' => ' '], ['concepto' => null], ['monto' => '0'], ['monto' => '1.001'],
            ['monto' => '10000000000'], ['fecha_pago' => '2026-10-15'], ['metodo' => 'tarjeta'],
            ['actividad_id' => 99999], ['actividad_id' => [$activity->id], 'reserva_id' => $reservation->id],
            ['actividad_id' => $other->id, 'reserva_id' => $reservation->id],
            ['reserva_id' => $reservation->id], ['actividad_id' => $activity->id, 'reserva_id' => 99999],
        ] as $invalid) {
            $this->postJson(self::URL, $this->payment($invalid))->assertUnprocessable();
        }
        $this->assertDatabaseCount('pagos_independientes', 0);
        $id = $this->postJson(self::URL, $this->payment(['actividad_id' => $activity->id, 'concepto' => null]))
            ->assertCreated()->json('id');
        $this->patchJson(self::URL.'/'.$id.'/void', [])->assertUnprocessable();
        $this->patchJson(self::URL.'/99999/void', ['motivo' => 'Error'])->assertNotFound();

        $informative = Actividade::create(['titulo' => 'Sin encuentros']);
        $this->postJson(self::URL, $this->payment(['actividad_id' => $informative->id]))->assertCreated();
        $this->deleteJson('/api/actividades/'.$informative->id)->assertStatus(409);
    }

    public function test_booking_for_a_registered_student_does_not_generate_student_credit(): void
    {
        [$activity, , $reservation] = $this->reservation();
        $student = Yoguini::factory()->create();
        $reservation->update(['user_id' => $student->id, 'estado' => 'confirmada']);
        $this->actingAs($this->admin, 'sanctum');
        $id = $this->postJson(self::URL, $this->payment([
            'actividad_id' => $activity->id, 'reserva_id' => $reservation->id, 'concepto' => null,
        ]))->assertCreated()->json('id');
        $this->assertSame('confirmada', $reservation->fresh()->estado);
        $this->assertSame(0, app(PagoService::class)->creditCents($student->id));
        $this->patchJson(self::URL.'/'.$id.'/void', ['motivo' => 'Error'])->assertOk();
        $this->assertSame('confirmada', $reservation->fresh()->estado);
        $this->assertSame(0, app(PagoService::class)->creditCents($student->id));
    }

    public function test_all_endpoints_require_admin_and_legal_consent(): void
    {
        $routes = [['GET', self::URL], ['POST', self::URL], ['PATCH', self::URL.'/1/void']];
        foreach ($routes as [$method, $url]) {
            $this->json($method, $url)->assertUnauthorized();
        }
        $student = Yoguini::factory()->create();
        $this->actingAs($student, 'sanctum');
        foreach ($routes as [$method, $url]) {
            $this->json($method, $url)->assertForbidden();
        }
        $this->admin->consentimientos()->delete();
        $this->actingAs($this->admin, 'sanctum');
        foreach ($routes as [$method, $url]) {
            $this->json($method, $url)->assertStatus(428);
        }
    }
}
