<?php

namespace Tests\Feature;

use App\Models\Yoguini;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'app.frontend_url' => 'https://frontend.example.test',
            'services.resend.api_key' => 'test-key',
            'services.resend.from' => 'alerts@example.test',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.resend.com/emails' => function ($request) {
                if (config('test.resend_exception', false)) {
                    throw new ConnectionException('Sensitive response: '.$request->data()['text']);
                }

                return Http::response([
                    'name' => config('test.resend_name', 'test_response'),
                    'message' => $request->data()['text'],
                ], config('test.resend_status', 200));
            },
        ]);
    }

    public function test_request_is_generic_and_sends_a_secure_link_only_to_registered_email(): void
    {
        $user = Yoguini::factory()->create(['email' => 'student+test@example.test']);
        $response = $this->postJson('/api/password/forgot', ['email' => $user->email])->assertStatus(202);
        $unknown = $this->postJson('/api/password/forgot', ['email' => 'unknown@example.test'])->assertStatus(202);
        $this->assertSame($response->json(), $unknown->json());

        Http::assertSentCount(1);
        $request = Http::recorded()->first()[0];
        $this->assertSame([$user->email], $request->data()['to']);
        $token = $this->tokenFromMessage();
        $stored = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        $this->assertNotSame($token, $stored->token);
        $this->assertTrue(Hash::check($token, $stored->token));
        $this->assertStringContainsString('email=student%2Btest%40example.test', $request->data()['text']);
        $this->assertStringContainsString('https://frontend.example.test/recuperar-contrasena?token=', $request->data()['text']);
    }

    public function test_valid_token_updates_password_and_cannot_be_reused(): void
    {
        $user = Yoguini::factory()->create(['password' => Hash::make('old-password')]);
        $token = $this->requestToken($user);
        $payload = $this->resetPayload($user->email, $token);

        $this->postJson('/api/password/reset', $payload)
            ->assertOk()->assertExactJson(['message' => 'La contraseña se actualizó correctamente.']);
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        $payload['password'] = $payload['password_confirmation'] = 'another-password';
        $this->postJson('/api/password/reset', $payload)
            ->assertStatus(422)->assertExactJson(['message' => 'El enlace es inválido o ha vencido.']);
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_invalid_expired_and_wrong_email_tokens_do_not_change_password(): void
    {
        $user = Yoguini::factory()->create(['password' => Hash::make('old-password')]);
        $token = $this->requestToken($user);

        $this->postJson('/api/password/reset', $this->resetPayload($user->email, 'invalid'))
            ->assertStatus(422)->assertExactJson(['message' => 'El enlace es inválido o ha vencido.']);
        $this->postJson('/api/password/reset', $this->resetPayload('unknown@example.test', $token))
            ->assertStatus(422)->assertExactJson(['message' => 'El enlace es inválido o ha vencido.']);
        $this->travel(61)->minutes();
        $this->postJson('/api/password/reset', $this->resetPayload($user->email, $token))
            ->assertStatus(422)->assertExactJson(['message' => 'El enlace es inválido o ha vencido.']);
        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_successful_reset_revokes_only_the_users_sanctum_tokens(): void
    {
        $user = Yoguini::factory()->create();
        $other = Yoguini::factory()->create();
        $first = $user->createToken('first')->plainTextToken;
        $second = $user->createToken('second')->plainTextToken;
        $otherToken = $other->createToken('other')->plainTextToken;
        $token = $this->requestToken($user);

        $this->postJson('/api/password/reset', $this->resetPayload($user->email, 'invalid'))->assertStatus(422);
        $this->assertSame(2, $user->tokens()->count());
        $this->withToken($first)->getJson('/api/profile')->assertOk();
        Auth::forgetGuards();

        $this->postJson('/api/password/reset', $this->resetPayload($user->email, $token))->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, $other->tokens()->count());
        Auth::forgetGuards();
        $this->withToken($first)->getJson('/api/profile')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($second)->getJson('/api/profile')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($otherToken)->getJson('/api/profile')->assertOk();
    }

    public function test_reset_rolls_back_password_and_sanctum_revocation_if_transaction_fails(): void
    {
        $user = Yoguini::factory()->create(['password' => Hash::make('old-password')]);
        $user->createToken('existing');
        $token = $this->requestToken($user);
        Event::listen(PasswordReset::class, function ($event) use ($user) {
            $this->assertSame(0, $user->tokens()->count());
            $this->assertTrue(Hash::check('new-password', $event->user->password));
            throw new \RuntimeException('Simulated transaction failure');
        });

        $this->withoutExceptionHandling();
        try {
            $this->postJson('/api/password/reset', $this->resetPayload($user->email, $token));
            $this->fail('The simulated failure should propagate.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated transaction failure', $exception->getMessage());
        }

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
        $this->assertSame(1, $user->tokens()->count());
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_delivery_failure_is_logged_without_leaking_account_existence_or_secrets(): void
    {
        $user = Yoguini::factory()->create();
        config(['test.resend_status' => 500]);
        Log::spy();

        $failed = $this->postJson('/api/password/forgot', ['email' => $user->email])->assertStatus(202);
        $unknown = $this->postJson('/api/password/forgot', ['email' => 'unknown@example.test'])->assertStatus(202);
        $this->assertSame($failed->json(), $unknown->json());
        Log::shouldHaveReceived('error')->once()->with('Password reset delivery failed.');
        Http::assertSentCount(1);
    }

    public function test_resend_failure_logs_neither_provider_response_nor_recovery_message(): void
    {
        $user = Yoguini::factory()->create();
        config(['test.resend_status' => 500, 'test.resend_name' => str_repeat('a', 64)]);
        Log::spy();

        $this->postJson('/api/password/forgot', ['email' => $user->email])->assertStatus(202);
        Log::shouldHaveReceived('warning')->once()->with('Resend HTTP email transport failed.', [
            'purpose' => 'password_reset',
            'exception_type' => RequestException::class,
        ]);
        Log::shouldHaveReceived('warning')->once();
        Log::shouldHaveReceived('error')->once()->with('Password reset delivery failed.');
        Log::shouldHaveReceived('error')->once();
    }

    public function test_resend_exception_message_with_recovery_url_is_not_logged(): void
    {
        $user = Yoguini::factory()->create();
        config(['test.resend_exception' => true]);
        Log::spy();

        $this->postJson('/api/password/forgot', ['email' => $user->email])->assertStatus(202);
        Log::shouldHaveReceived('warning')->once()->with('Resend HTTP email transport failed.', [
            'purpose' => 'password_reset',
            'exception_type' => ConnectionException::class,
        ]);
        Log::shouldHaveReceived('warning')->once();
        Log::shouldHaveReceived('error')->once()->with('Password reset delivery failed.');
        Log::shouldHaveReceived('error')->once();
    }

    public function test_missing_frontend_url_is_logged_without_sending(): void
    {
        $user = Yoguini::factory()->create();
        config(['app.frontend_url' => '']);
        Log::spy();
        $this->postJson('/api/password/forgot', ['email' => $user->email])->assertStatus(202);
        Http::assertNothingSent();
        Log::shouldHaveReceived('error')->once()->with('Password reset delivery failed: frontend URL is not configured correctly.');
    }

    public function test_failed_delivery_can_be_retried_after_broker_throttle(): void
    {
        $user = Yoguini::factory()->create();
        config(['test.resend_status' => 500]);
        $this->postJson('/api/password/forgot', ['email' => $user->email])->assertStatus(202);
        $oldToken = $this->tokenFromMessage();

        config(['test.resend_status' => 200]);
        $this->travel(61)->seconds();
        $this->postJson('/api/password/forgot', ['email' => $user->email])->assertStatus(202);
        Http::assertSentCount(2);
        $request = Http::recorded()->last()[0];
        preg_match('~https://frontend\.example\.test/recuperar-contrasena\?[^\s]+~', $request->data()['text'], $matches);
        parse_str(parse_url($matches[0], PHP_URL_QUERY), $query);
        $this->assertNotSame($oldToken, $query['token']);
        $this->postJson('/api/password/reset', $this->resetPayload($user->email, $oldToken))->assertStatus(422);
        $this->postJson('/api/password/reset', $this->resetPayload($user->email, $query['token']))->assertOk();
    }

    public function test_insecure_frontend_url_is_rejected_in_production(): void
    {
        $user = Yoguini::factory()->create();
        config(['app.env' => 'production', 'app.frontend_url' => 'http://frontend.example.test']);
        Log::spy();

        $this->postJson('/api/password/forgot', ['email' => $user->email])->assertStatus(202);
        Http::assertNothingSent();
        Log::shouldHaveReceived('error')->once()->with('Password reset delivery failed: frontend URL is not configured correctly.');
    }

    public function test_requests_are_validated(): void
    {
        $this->postJson('/api/password/forgot', ['email' => 'invalid'])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
        $this->postJson('/api/password/reset', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'token', 'password']);
        $this->postJson('/api/password/reset', [
            'email' => 'student@example.test', 'token' => 'abc', 'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
        Http::assertNothingSent();
    }

    public function test_endpoints_are_rate_limited_for_known_and_unknown_accounts(): void
    {
        $user = Yoguini::factory()->create();
        foreach ([$user->email, 'unknown@example.test'] as $email) {
            for ($i = 0; $i < 3; $i++) {
                $this->postJson('/api/password/forgot', ['email' => $email])->assertStatus(202);
            }
            $this->postJson('/api/password/forgot', ['email' => $email])->assertStatus(429)
                ->assertExactJson(['message' => 'Too Many Attempts.'])->assertHeader('Retry-After');
        }
        Http::assertSentCount(1);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/password/reset', $this->resetPayload($user->email, 'invalid'))->assertStatus(422);
        }
        $this->postJson('/api/password/reset', $this->resetPayload($user->email, 'invalid'))->assertStatus(429)
            ->assertExactJson(['message' => 'Too Many Attempts.'])->assertHeader('Retry-After');
    }

    private function requestToken(Yoguini $user): string
    {
        $this->postJson('/api/password/forgot', ['email' => $user->email])->assertStatus(202);
        return $this->tokenFromMessage();
    }

    private function tokenFromMessage(): string
    {
        $text = Http::recorded()->first()[0]->data()['text'];
        preg_match('~https://frontend\.example\.test/recuperar-contrasena\?[^\s]+~', $text, $matches);
        $this->assertNotEmpty($matches);
        parse_str(parse_url($matches[0], PHP_URL_QUERY), $query);
        return $query['token'];
    }

    private function resetPayload(string $email, string $token): array
    {
        return [
            'email' => $email,
            'token' => $token,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ];
    }
}
