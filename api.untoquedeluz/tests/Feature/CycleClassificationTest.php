<?php

namespace Tests\Feature;

use App\Models\Clase;
use App\Models\Ciclo;
use App\Models\Horario;
use App\Models\Inscripcion;
use App\Models\Reserva;
use App\Models\Yoguini;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CycleClassificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-09 08:00:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_migration_marks_all_existing_cycles_as_yoga_without_inferring_names()
    {
        $migration = require database_path('migrations/2026_12_22_030000_add_tipo_and_descripcion_to_ciclos_table.php');
        $migration->down();

        foreach (['Balance Fitboard', 'Otros', 'Yoga'] as $name) {
            DB::table('ciclos')->insert([
                'nombre' => $name,
                'fecha_inicio' => '2026-10-01',
                'fecha_fin' => '2026-10-31',
                'clases_por_semana' => 1,
                'precio' => 1000,
                'deleted_at' => $name === 'Otros' ? '2026-10-01 00:00:00' : null,
            ]);
        }

        $migration->up();
        $cycles = DB::table('ciclos')->orderBy('id')->get();
        $this->assertCount(3, $cycles);
        foreach ($cycles as $cycle) {
            $this->assertSame('yoga', $cycle->tipo);
            $this->assertNull($cycle->descripcion);
        }
    }

    public function test_admin_creation_updates_and_student_resource_preserve_compatibility()
    {
        $admin = Yoguini::factory()->create(['perfil' => 'Admin']);
        $schedule = $this->schedule();
        $this->actingAs($admin, 'sanctum');

        $legacy = $this->postJson('/api/booking/admin/cycles', $this->payload($schedule))
            ->assertCreated()->assertJsonPath('tipo', 'yoga')->assertJsonPath('descripcion', null);
        $this->assertDatabaseHas('ciclos', ['id' => $legacy->json('id'), 'tipo' => 'yoga']);

        $balance = $this->postJson('/api/booking/admin/cycles', array_merge($this->payload($schedule), [
            'tipo' => 'balance_fitboard',
            'descripcion' => 'Entrenamiento de equilibrio',
        ]))->assertCreated()->assertJsonPath('tipo', 'balance_fitboard')
            ->assertJsonPath('descripcion', 'Entrenamiento de equilibrio');
        $id = $balance->json('id');

        $this->patchJson("/api/booking/admin/cycles/{$id}", ['nombre' => 'Actualizado'])
            ->assertOk()->assertJsonPath('tipo', 'balance_fitboard')
            ->assertJsonPath('descripcion', 'Entrenamiento de equilibrio');
        $this->getJson("/api/booking/admin/cycles/{$id}")->assertOk()
            ->assertJsonPath('tipo', 'balance_fitboard')->assertJsonPath('descripcion', 'Entrenamiento de equilibrio');
        $this->getJson('/api/booking/admin/cycles')->assertOk()
            ->assertJsonFragment(['tipo' => 'balance_fitboard', 'descripcion' => 'Entrenamiento de equilibrio']);

        $student = Yoguini::factory()->create();
        $this->actingAs($student, 'sanctum');
        $this->getJson('/api/booking/cycles/active')->assertOk()
            ->assertJsonFragment(['tipo' => 'balance_fitboard', 'descripcion' => 'Entrenamiento de equilibrio'])
            ->assertJsonFragment(['tipo' => 'yoga', 'descripcion' => null]);

        $this->actingAs($admin, 'sanctum');
        $this->patchJson("/api/booking/admin/cycles/{$id}", ['tipo' => 'otros', 'descripcion' => null])
            ->assertOk()->assertJsonPath('tipo', 'otros')->assertJsonPath('descripcion', null);
        $this->assertDatabaseHas('ciclos', ['id' => $id, 'tipo' => 'otros', 'descripcion' => null]);
    }

    public function test_admin_validates_type_and_optional_description_on_create_and_update()
    {
        $this->actingAs(Yoguini::factory()->create(['perfil' => 'Admin']), 'sanctum');
        $payload = $this->payload($this->schedule());
        $id = $this->postJson('/api/booking/admin/cycles', $payload)->assertCreated()->json('id');

        foreach (['Yoga', 'balance-fitboard', 'unknown', null, ['yoga']] as $type) {
            $this->postJson('/api/booking/admin/cycles', array_merge($payload, ['tipo' => $type]))
                ->assertUnprocessable()->assertJsonValidationErrors('tipo');
            $this->patchJson("/api/booking/admin/cycles/{$id}", ['tipo' => $type])
                ->assertUnprocessable()->assertJsonValidationErrors('tipo');
        }

        foreach ([str_repeat('a', 2001), ['not a string']] as $description) {
            $this->postJson('/api/booking/admin/cycles', array_merge($payload, ['descripcion' => $description]))
                ->assertUnprocessable()->assertJsonValidationErrors('descripcion');
            $this->patchJson("/api/booking/admin/cycles/{$id}", ['descripcion' => $description])
                ->assertUnprocessable()->assertJsonValidationErrors('descripcion');
        }
        $this->patchJson("/api/booking/admin/cycles/{$id}", ['descripcion' => str_repeat('a', 2000)])
            ->assertOk();
        $this->assertDatabaseHas('ciclos', ['id' => $id, 'tipo' => 'yoga']);
    }

    public function test_admin_classes_include_cycle_name_and_type_even_when_archived()
    {
        $schedule = $this->schedule();
        foreach (['yoga', 'balance_fitboard', 'otros'] as $index => $type) {
            $cycle = Ciclo::create(array_merge($this->cycleAttributes(), [
                'nombre' => "Ciclo $type",
                'tipo' => $type,
            ]));
            Clase::create([
                'ciclo_id' => $cycle->id, 'horario_id' => $schedule->id,
                'fecha' => '2026-10-'.(13 + $index), 'hora_inicio' => '10:00:00',
                'duracion_min' => 60, 'cupo' => 8, 'estado' => 'programada',
            ]);
            if ($type === 'otros') {
                $cycle->delete();
            }
        }

        $this->actingAs(Yoguini::factory()->create(['perfil' => 'Admin']), 'sanctum');
        $response = $this->getJson('/api/booking/admin/classes')->assertOk()->assertJsonCount(3);
        foreach (['yoga', 'balance_fitboard', 'otros'] as $index => $type) {
            $response->assertJsonPath("$index.ciclo.nombre", "Ciclo $type")
                ->assertJsonPath("$index.ciclo.tipo", $type);
        }
    }

    public function test_public_endpoints_are_isolated_by_type_and_keep_the_same_safe_schema()
    {
        foreach (['yoga', 'balance_fitboard', 'otros'] as $tipo) {
            $cycle = Ciclo::create(array_merge($this->cycleAttributes(), [
                'nombre' => $tipo === 'yoga' ? 'Balance en el nombre' : 'Yoga en el nombre',
                'tipo' => $tipo,
                'descripcion' => "Descripción $tipo",
            ]));
            $schedule = $this->schedule();
            Clase::create([
                'ciclo_id' => $cycle->id, 'horario_id' => $schedule->id,
                'fecha' => '2026-10-13', 'hora_inicio' => '10:00:00', 'duracion_min' => 60,
                'profesor' => 'Dato privado', 'cupo' => 8, 'estado' => 'programada',
            ]);
        }

        $yoga = $this->getJson('/api/public/yoga/cycles?tipo=balance_fitboard')->assertOk()->assertJsonCount(1, 'cycles');
        $balance = $this->getJson('/api/public/balance-fitboard/cycles?tipo=yoga')->assertOk()->assertJsonCount(1, 'cycles');
        $this->assertSame('Descripción yoga', $yoga->json('cycles.0.descripcion'));
        $this->assertSame('Balance en el nombre', $yoga->json('cycles.0.nombre'));
        $this->assertSame('Descripción balance_fitboard', $balance->json('cycles.0.descripcion'));
        $this->assertSame('Yoga en el nombre', $balance->json('cycles.0.nombre'));

        foreach ([$yoga, $balance] as $response) {
            $cycle = $response->json('cycles.0');
            $keys = ['id', 'nombre', 'descripcion', 'fecha_inicio', 'fecha_fin', 'clases_por_semana', 'hay_lugares', 'horarios'];
            if ($response === $balance) {
                $keys = array_merge($keys, ['precio', 'proxima_cuota', 'precio_clase_individual', 'clases']);
                $this->assertSame('1000.00', $cycle['precio']);
                $this->assertSame('500.00', $cycle['precio_clase_individual']);
                $this->assertEqualsCanonicalizing(['id', 'fecha', 'hora_inicio', 'duracion_min', 'disponibles'], array_keys($cycle['clases'][0]));
            }
            $this->assertEqualsCanonicalizing(
                $keys,
                array_keys($cycle)
            );
            $this->assertEqualsCanonicalizing(['dia', 'hora_inicio', 'duracion_min', 'hay_lugares'], array_keys($cycle['horarios'][0]));
        }
    }

    public function test_balance_returns_only_future_scheduled_classes_with_real_availability()
    {
        $cycle = Ciclo::create(array_merge($this->cycleAttributes(), ['tipo' => 'balance_fitboard']));
        $schedule = $this->schedule();
        $makeClass = function ($date, $time, $state = 'programada') use ($cycle, $schedule) {
            return Clase::create([
                'ciclo_id' => $cycle->id, 'horario_id' => $schedule->id, 'fecha' => $date,
                'hora_inicio' => $time, 'duracion_min' => 60, 'profesor' => 'Privado',
                'cupo' => 2, 'estado' => $state,
            ]);
        };
        $past = $makeClass('2026-10-08', '10:00:00');
        $today = $makeClass('2026-10-09', '09:30:00');
        $future = $makeClass('2026-10-13', '10:15:00');
        $cancelled = $makeClass('2026-10-20', '10:00:00', 'cancelada');

        foreach ([
            'paused' => ['activo' => false],
            'expired' => ['fecha_fin' => '2026-10-08'],
            'archived' => [],
        ] as $state => $attributes) {
            $hidden = Ciclo::create(array_merge($this->cycleAttributes(), ['tipo' => 'balance_fitboard'], $attributes));
            if ($state === 'archived') {
                $hidden->delete();
            }
            Clase::create([
                'ciclo_id' => $hidden->id, 'horario_id' => $this->schedule()->id, 'fecha' => '2026-10-13',
                'hora_inicio' => '10:00:00', 'duracion_min' => 60, 'cupo' => 2, 'estado' => 'programada',
            ]);
        }

        foreach (['reservada', 'asistio', 'cancelada_con_aviso'] as $state) {
            $student = Yoguini::factory()->create();
            $enrollment = Inscripcion::create([
                'user_id' => $student->id, 'ciclo_id' => $cycle->id, 'estado' => 'activa', 'precio' => 1000,
            ]);
            Reserva::create([
                'inscripcion_id' => $enrollment->id, 'user_id' => $student->id,
                'clase_id' => $future->id, 'tipo' => 'regular', 'estado' => $state,
            ]);
        }

        $response = $this->getJson('/api/public/balance-fitboard/cycles')->assertOk()
            ->assertJsonCount(1, 'cycles')->assertJsonCount(2, 'cycles.0.clases')
            ->assertJsonPath('cycles.0.clases.0.id', $today->id)
            ->assertJsonPath('cycles.0.clases.0.disponibles', 2)
            ->assertJsonPath('cycles.0.clases.1.id', $future->id)
            ->assertJsonPath('cycles.0.clases.1.fecha', '2026-10-13')
            ->assertJsonPath('cycles.0.clases.1.hora_inicio', '10:15')
            ->assertJsonPath('cycles.0.clases.1.duracion_min', 60)
            ->assertJsonPath('cycles.0.clases.1.disponibles', 0);
        $this->assertNotContains($past->id, array_column($response->json('cycles.0.clases'), 'id'));
        $this->assertNotContains($cancelled->id, array_column($response->json('cycles.0.clases'), 'id'));
    }

    public function test_public_endpoints_share_the_existing_throttle()
    {
        for ($i = 0; $i < 15; $i++) {
            $this->getJson('/api/public/yoga/cycles')->assertOk();
            $this->getJson('/api/public/balance-fitboard/cycles')->assertOk();
        }
        $this->getJson('/api/public/balance-fitboard/cycles')->assertStatus(429);
        $this->getJson('/api/public/yoga/cycles')->assertStatus(429);
    }

    private function schedule()
    {
        return Horario::create([
            'dia_semana' => 2, 'hora_inicio' => '10:00:00', 'duracion_min' => 60,
            'cupo' => 8, 'activo' => true,
        ]);
    }

    private function cycleAttributes()
    {
        return [
            'nombre' => 'Ciclo', 'fecha_inicio' => '2026-10-01', 'fecha_fin' => '2026-10-31',
            'clases_por_semana' => 1, 'precio' => 1000, 'precio_clase_individual' => 500, 'activo' => true,
        ];
    }

    private function payload(Horario $schedule)
    {
        return array_merge($this->cycleAttributes(), ['horario_ids' => [$schedule->id]]);
    }
}
