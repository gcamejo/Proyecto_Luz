<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Client\ConnectionException;
use Tests\TestCase;

class PublicContactTest extends TestCase
{
    public function test_public_endpoint_needs_no_authentication_and_validates_strictly(): void
    {
        $this->postJson('/api/public/contact', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'correo', 'rubro', 'mensaje', 'acepta_privacidad']);

        $this->postJson('/api/public/contact', [
            'nombre' => 'A',
            'correo' => 'no-es-correo',
            'rubro' => '<script>',
            'mensaje' => 'short',
            'acepta_privacidad' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'correo', 'rubro', 'mensaje']);
    }

    public function test_contact_validation_rejects_excessive_lengths_and_newlines_in_name(): void
    {
        $payload = $this->validPayload();
        $payload['nombre'] = str_repeat('A', 101);
        $payload['correo'] = str_repeat('a', 242).'@example.test';
        $payload['mensaje'] = str_repeat('m', 3001);

        $this->postJson('/api/public/contact', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'correo', 'mensaje']);

        $payload = $this->validPayload();
        $payload['nombre'] = "Ana\nReply-To: attacker@example.test";

        $this->postJson('/api/public/contact', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre']);
    }

    public function test_contact_requires_privacy_consent_and_rejects_filled_honeypot(): void
    {
        Http::fake();
        $payload = $this->validPayload();
        unset($payload['acepta_privacidad']);

        $this->postJson('/api/public/contact', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['acepta_privacidad']);

        $payload = $this->validPayload();
        $payload['company_website'] = 'https://spam.example.test';

        $this->postJson('/api/public/contact', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['company_website']);

        Http::assertNothingSent();
    }

    public function test_success_sends_text_payload_with_fake_http_and_no_auth(): void
    {
        $this->configureContactResend();
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'contact_test'], 200),
        ]);

        $this->postJson('/api/public/contact', $this->validPayload())
            ->assertOk()
            ->assertJson(['message' => 'Tu consulta fue recibida correctamente.']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.resend.com/emails'
                && $request->data()['from'] === 'contacto@contact.example.test'
                && $request->data()['to'] === ['consultas@example.test']
                && $request->data()['reply_to'] === 'ana@example.test'
                && $request->data()['subject'] === 'Nueva consulta de contacto'
                && str_contains($request->data()['text'], 'Nombre: Ana Pérez')
                && str_contains($request->data()['text'], 'Rubro: Yoga')
                && !isset($request->data()['html']);
        });
    }

    public function test_missing_contact_configuration_is_an_explicit_503_error(): void
    {
        Cache::flush();
        config([
            'mail.contact_recipient_email' => '',
            'services.resend.api_key' => '',
            'services.resend.contact_from' => '',
        ]);
        Http::fake();

        $this->postJson('/api/public/contact', $this->validPayload())
            ->assertStatus(503)
            ->assertJson(['code' => 'contact_service_unconfigured']);

        Http::assertNothingSent();
    }

    public function test_resend_failure_returns_generic_error_without_logging_or_exposing_contact_data(): void
    {
        $this->configureContactResend();
        $payload = $this->validPayload();
        $payload['nombre'] = 'Nombre privado';
        $payload['correo'] = 'visitante-privada@example.test';
        $payload['mensaje'] = 'Mensaje privado para verificar que no se exponga.';

        Log::shouldReceive('warning')
            ->once()
            ->with('Resend HTTP email transport failed.', \Mockery::on(function (array $context) use ($payload) {
                $loggedContext = json_encode($context);

                return $context['purpose'] === 'public-contact'
                    && !str_contains($loggedContext, $payload['nombre'])
                    && !str_contains($loggedContext, $payload['correo'])
                    && !str_contains($loggedContext, $payload['mensaje']);
            }));
        Http::fake(function () {
            throw new ConnectionException('temporary connection failure');
        });

        $response = $this->postJson('/api/public/contact', $payload);
        $response->assertStatus(503)
            ->assertJson(['code' => 'contact_service_failed']);
        $response->assertDontSee($payload['nombre'])
            ->assertDontSee($payload['correo'])
            ->assertDontSee($payload['mensaje'])
            ->assertDontSee('consultas@example.test');
    }

    public function test_distinct_messages_from_the_same_ip_are_both_sent(): void
    {
        $this->configureContactResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'contact_test'], 200)]);

        $payload = $this->validPayload();
        $this->postJson('/api/public/contact', $payload)->assertOk();
        $payload['mensaje'] = 'Quisiera consultar por los horarios.';
        $this->postJson('/api/public/contact', $payload)->assertOk();

        Http::assertSentCount(2);
        $requests = Http::recorded()->map(fn ($pair) => $pair[0]);
        $this->assertNotSame(
            $requests[0]->header('Idempotency-Key'),
            $requests[1]->header('Idempotency-Key')
        );
    }

    public function test_endpoint_is_throttled_by_ip_and_supports_cors(): void
    {
        Cache::flush();
        RateLimiter::clear('public-contact|127.0.0.1');
        $this->configureContactResend();
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'contact_test'], 200)]);
        $payload = $this->validPayload();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/public/contact', $payload)->assertOk();
        }
        $this->postJson('/api/public/contact', $payload)->assertStatus(429);

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type',
        ])->options('/api/public/contact')
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }

    private function configureContactResend(): void
    {
        config([
            'mail.contact_recipient_email' => 'consultas@example.test',
            'services.resend.api_key' => 'test-resend-key',
            'services.resend.contact_from' => 'contacto@contact.example.test',
        ]);
    }

    private function validPayload(): array
    {
        return [
            'nombre' => 'Ana Pérez',
            'correo' => 'ana@example.test',
            'rubro' => 'Yoga',
            'mensaje' => 'Quisiera consultar por las clases.',
            'acepta_privacidad' => true,
            'company_website' => '',
        ];
    }
}
