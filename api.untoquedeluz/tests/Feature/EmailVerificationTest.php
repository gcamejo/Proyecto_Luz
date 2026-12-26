<?php

namespace Tests\Feature;

use App\Models\Yoguini;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_sends_a_hashed_code_from_the_account_sender_and_keeps_login_blocked(): void
    {
        $this->configureResend();
        Notification::fake();
        config(['mail.admin_notification_email' => '']);
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'verification_test'], 200)]);

        $response = $this->postJson('/api/yoguinis', [
            'nombre' => 'Nueva',
            'apellido' => 'Alumna',
            'direccion' => 'Calle 1',
            'numero' => 123,
            'telefono' => '555-0100',
            'fechaNacimiento' => '1990-01-01',
            'email' => 'new-student@example.test',
            'password' => 'secure-password',
            'acepta_legal' => true,
        ])->assertCreated()
            ->assertJsonPath('email_verified_at', null);

        $user = Yoguini::findOrFail($response->json('id'));
        $this->assertDatabaseHas('email_verification_codes', ['user_id' => $user->id]);
        Http::assertSent(function (Request $request) use ($user) {
            return $request->data()['from'] === 'notificaciones@example.test'
                && $request->data()['to'] === [$user->email]
                && $request->data()['subject'] === 'Verificá tu correo electrónico';
        });

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'secure-password',
        ])->assertOk()
            ->assertJsonPath('status_code', 403)
            ->assertJsonPath('code', 'email_not_verified')
            ->assertJsonPath('access_token', null);
    }

    public function test_code_is_verified_once_and_login_then_issues_a_token(): void
    {
        $user = Yoguini::factory()->create([
            'email' => 'verify@example.test',
            'email_verified_at' => null,
            'password' => Hash::make('secure-password'),
        ]);
        $this->configureResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'verification_test'], 200)]);

        $this->postJson('/api/email/verification-code', ['email' => $user->email])->assertOk()
            ->assertDontSee($user->email);

        Http::assertSent(function (Request $request) use ($user) {
            return $request->data()['from'] === 'notificaciones@example.test'
                && $request->data()['to'] === [$user->email]
                && $request->data()['subject'] === 'Verificá tu correo electrónico';
        });
        $request = Http::recorded()->first()[0];
        preg_match('/\b(\d{6})\b/', $request->data()['text'], $matches);
        $code = $matches[1];
        $storedCode = DB::table('email_verification_codes')->where('user_id', $user->id)->first();
        $this->assertNotSame($code, $storedCode->code_hash);
        $this->assertTrue(Hash::check($code, $storedCode->code_hash));

        $this->postJson('/api/email/verify', ['email' => $user->email, 'code' => $code])
            ->assertOk()
            ->assertJsonPath('message', 'Correo verificado. Ya podés iniciar sesión.');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseMissing('email_verification_codes', ['user_id' => $user->id]);

        $this->postJson('/api/email/verify', ['email' => $user->email, 'code' => $code])->assertUnprocessable();
        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'secure-password',
        ])->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonStructure(['access_token']);
    }

    public function test_admin_created_account_also_requires_email_verification(): void
    {
        $admin = Yoguini::factory()->create(['perfil' => 'Admin']);
        $this->configureResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'verification_test'], 200)]);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/yoguinis', [
                'nombre' => 'Creada',
                'apellido' => 'Por Admin',
                'direccion' => 'Calle 2',
                'numero' => 456,
                'telefono' => '555-0101',
                'fechaNacimiento' => '1991-02-02',
                'email' => 'admin-created@example.test',
                'password' => 'secure-password',
            ])->assertCreated()
            ->assertJsonPath('email_verified_at', null);

        $user = Yoguini::findOrFail($response->json('id'));
        $this->assertDatabaseHas('email_verification_codes', ['user_id' => $user->id]);
        Http::assertSent(function (Request $request) use ($user) {
            return $request->data()['to'] === [$user->email]
                && $request->data()['subject'] === 'Verificá tu correo electrónico';
        });
    }

    public function test_invalid_and_expired_codes_cannot_verify_an_account(): void
    {
        $user = Yoguini::factory()->create([
            'email' => 'invalid-code@example.test',
            'email_verified_at' => null,
        ]);
        $this->configureResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'verification_test'], 200)]);

        $this->postJson('/api/email/verification-code', ['email' => $user->email])->assertOk();
        $request = Http::recorded()->first()[0];
        preg_match('/\b(\d{6})\b/', $request->data()['text'], $matches);
        $code = $matches[1];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/email/verify', ['email' => $user->email, 'code' => '000000'])
                ->assertUnprocessable()
                ->assertJsonPath('code', 'email_verification_code_invalid');
        }

        $this->postJson('/api/email/verify', ['email' => $user->email, 'code' => $code])->assertUnprocessable();
        $this->assertNull($user->fresh()->email_verified_at);

        RateLimiter::clear('email-verification:'.hash('sha256', mb_strtolower($user->email)));
        $this->postJson('/api/email/verification-code', ['email' => $user->email])->assertOk();
        DB::table('email_verification_codes')
            ->where('user_id', $user->id)
            ->update(['expires_at' => now()->subMinute()]);

        $request = Http::recorded()->last()[0];
        preg_match('/\b(\d{6})\b/', $request->data()['text'], $expiredMatches);
        $this->postJson('/api/email/verify', [
            'email' => $user->email,
            'code' => $expiredMatches[1],
        ])->assertUnprocessable();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_request_endpoint_is_generic_for_unknown_email_and_throttled_by_ip(): void
    {
        $this->configureResend();
        Http::fake();
        RateLimiter::clear('email-verification-request|127.0.0.1');
        $payload = ['email' => 'not-registered@example.test'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/email/verification-code', $payload)
                ->assertOk()
                ->assertExactJson([
                    'message' => 'Si la cuenta existe y aún no está verificada, recibirás un código.',
                ])
                ->assertDontSee($payload['email']);
        }

        $this->postJson('/api/email/verification-code', $payload)->assertStatus(429);
        Http::assertNothingSent();
    }

    public function test_changing_email_requires_verification_and_revokes_existing_tokens(): void
    {
        $this->configureResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'verification_test'], 200)]);
        $user = Yoguini::factory()->create(['email' => 'old@example.test']);
        $token = $user->createToken('profile-session');

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->patchJson('/api/profile', ['email' => 'new@example.test'])
            ->assertOk()
            ->assertJsonPath('email_verified_at', null);

        $this->assertDatabaseHas('yoguinis', [
            'id' => $user->id,
            'email' => 'new@example.test',
            'email_verified_at' => null,
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        $this->assertDatabaseHas('email_verification_codes', ['user_id' => $user->id]);
        Http::assertSent(function (Request $request) {
            return $request->data()['to'] === ['new@example.test']
                && $request->data()['subject'] === 'Verificá tu correo electrónico';
        });
    }

    private function configureResend(): void
    {
        config([
            'services.resend.api_key' => 'test-resend-key',
            'services.resend.from' => 'notificaciones@example.test',
        ]);
    }
}
