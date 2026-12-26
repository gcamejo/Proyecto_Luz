<?php

namespace Tests\Feature;

use App\Models\Yoguini;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_code_is_sent_to_the_registered_email_and_only_its_hash_is_stored(): void
    {
        $user = Yoguini::factory()->create([
            'email' => 'recovery@example.test',
            'password' => Hash::make('old-password'),
        ]);
        $this->configureResend();
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'reset_test'], 200),
        ]);

        $this->postJson('/api/password/reset-code', ['email' => ' RECOVERY@example.test '])
            ->assertOk()
            ->assertExactJson([
                'message' => 'Si el correo corresponde a una cuenta, recibirás un código para continuar.',
            ]);

        Http::assertSent(function ($request) use ($user) {
            return $request->data()['from'] === 'notificaciones@example.test'
                && $request->data()['to'] === [$user->email]
                && $request->data()['subject'] === 'Código para recuperar tu contraseña'
                && str_contains($request->data()['text'], 'Vence en 15 minutos');
        });

        $request = Http::recorded()->first()[0];
        preg_match('/\b(\d{6})\b/', $request->data()['text'], $matches);
        $this->assertNotEmpty($matches[1] ?? null);

        $storedCode = DB::table('password_reset_codes')->where('user_id', $user->id)->first();
        $this->assertNotSame($matches[1], $storedCode->code_hash);
        $this->assertTrue(Hash::check($matches[1], $storedCode->code_hash));
        $this->assertSame(0, (int) $storedCode->attempts);
    }

    public function test_request_response_does_not_disclose_whether_email_exists(): void
    {
        $this->configureResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'reset_test'], 200)]);

        $existing = Yoguini::factory()->create(['email' => 'registered@example.test']);
        $existingResponse = $this->postJson('/api/password/reset-code', ['email' => $existing->email]);
        $unknownResponse = $this->postJson('/api/password/reset-code', ['email' => 'unknown@example.test']);

        $existingResponse->assertOk();
        $unknownResponse->assertOk();
        $this->assertSame($existingResponse->json(), $unknownResponse->json());
        Http::assertSentCount(1);
        $unknownResponse->assertDontSee('unknown@example.test');
    }

    public function test_valid_code_changes_password_consumes_code_and_revokes_existing_tokens(): void
    {
        $user = Yoguini::factory()->create([
            'email' => 'reset@example.test',
            'password' => Hash::make('old-password'),
        ]);
        $this->configureResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'reset_test'], 200)]);

        $this->postJson('/api/password/reset-code', ['email' => $user->email])->assertOk();
        $request = Http::recorded()->first()[0];
        preg_match('/\b(\d{6})\b/', $request->data()['text'], $matches);
        $code = $matches[1];
        $user->createToken('before-reset');

        $this->postJson('/api/password/reset', [
            'email' => $user->email,
            'code' => $code,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertOk()
            ->assertJsonPath('message', 'La contraseña se actualizó. Ya podés iniciar sesión.');

        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_codes', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);

        $this->postJson('/api/password/reset', [
            'email' => $user->email,
            'code' => $code,
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'password_reset_code_invalid');
    }

    public function test_invalid_codes_are_limited_and_expired_codes_cannot_reset_password(): void
    {
        $user = Yoguini::factory()->create([
            'email' => 'limited@example.test',
            'password' => Hash::make('old-password'),
        ]);
        $this->configureResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'reset_test'], 200)]);

        $this->postJson('/api/password/reset-code', ['email' => $user->email])->assertOk();
        $request = Http::recorded()->first()[0];
        preg_match('/\b(\d{6})\b/', $request->data()['text'], $matches);
        $code = $matches[1];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/password/reset', [
                'email' => $user->email,
                'code' => '000000',
                'password' => 'new-secure-password',
                'password_confirmation' => 'new-secure-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/password/reset', [
            'email' => $user->email,
            'code' => $code,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertUnprocessable();
        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));

        $this->postJson('/api/password/reset-code', ['email' => $user->email])->assertOk();
        DB::table('password_reset_codes')
            ->where('user_id', $user->id)
            ->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/password/reset', [
            'email' => $user->email,
            'code' => $code,
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ])->assertUnprocessable();
        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_reset_code_requests_are_throttled_by_ip(): void
    {
        RateLimiter::clear('password-reset-request|127.0.0.1');
        Http::fake();
        $payload = ['email' => 'not-registered@example.test'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/password/reset-code', $payload)->assertOk();
        }

        $this->postJson('/api/password/reset-code', $payload)->assertStatus(429);
        Http::assertNothingSent();
    }

    public function test_resend_failure_is_generic_and_does_not_leave_a_usable_code(): void
    {
        $user = Yoguini::factory()->create(['email' => 'delivery@example.test']);
        $this->configureResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['name' => 'internal_error'], 500)]);

        $this->postJson('/api/password/reset-code', ['email' => $user->email])
            ->assertOk()
            ->assertExactJson([
                'message' => 'Si el correo corresponde a una cuenta, recibirás un código para continuar.',
            ])
            ->assertDontSee($user->email);

        $this->assertDatabaseMissing('password_reset_codes', ['user_id' => $user->id]);
    }

    private function configureResend(): void
    {
        config([
            'services.resend.api_key' => 'test-resend-key',
            'services.resend.from' => 'notificaciones@example.test',
        ]);
    }
}
