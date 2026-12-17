<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Client\ConnectionException;
use Tests\TestCase;

class PublicContactTest extends TestCase
{
    public function test_public_endpoint_needs_no_authentication_and_validates_strictly(): void
    {
        $this->postJson('/api/public/contact', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'correo', 'rubro', 'mensaje']);

        $this->postJson('/api/public/contact', [
            'nombre' => 'A',
            'correo' => 'no-es-correo',
            'rubro' => '<script>',
            'mensaje' => 'short',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'correo', 'rubro', 'mensaje']);
    }

    public function test_success_sends_text_payload_with_fake_http_and_no_auth(): void
    {
        config([
            'mail.admin_notification_email' => 'admin@example.test',
            'services.resend.api_key' => 'test-resend-key',
            'services.resend.from' => 'alerts@example.test',
        ]);
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'contact_test'], 200),
        ]);

        $this->postJson('/api/public/contact', [
            'nombre' => 'Ana Pérez',
            'correo' => 'ana@example.test',
            'rubro' => 'Yoga',
            'mensaje' => 'Quisiera consultar por las clases.',
        ])
            ->assertOk()
            ->assertJson(['message' => 'Tu consulta fue recibida correctamente.']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.resend.com/emails'
                && $request->data()['subject'] === 'Nueva consulta de contacto'
                && str_contains($request->data()['text'], 'Nombre: Ana Pérez')
                && str_contains($request->data()['text'], 'Rubro: Yoga')
                && !isset($request->data()['html']);
        });
    }

    public function test_missing_recipient_and_resend_failure_are_explicit_503_errors(): void
    {
        Cache::flush();
        config([
            'mail.admin_notification_email' => '',
            'services.resend.api_key' => '',
            'services.resend.from' => '',
        ]);
        Http::fake();

        $this->postJson('/api/public/contact', [
            'nombre' => 'Ana Pérez',
            'correo' => 'ana@example.test',
            'rubro' => 'Muebles LED',
            'mensaje' => 'Quisiera consultar por un evento.',
        ])->assertStatus(503)
            ->assertJson(['code' => 'contact_service_unconfigured']);

        Http::assertNothingSent();

        config([
            'mail.admin_notification_email' => 'admin@example.test',
            'services.resend.api_key' => 'test-resend-key',
            'services.resend.from' => 'alerts@example.test',
        ]);
        Http::fake(function () {
            throw new ConnectionException('temporary connection failure');
        });
        $response = $this->postJson('/api/public/contact', [
            'nombre' => 'Ana Pérez',
            'correo' => 'ana@example.test',
            'rubro' => 'Yoga',
            'mensaje' => 'Quisiera consultar por las clases.',
        ]);
        $response->assertStatus(503)
            ->assertJson(['code' => 'contact_service_failed']);
    }

    public function test_distinct_messages_from_the_same_ip_are_both_sent(): void
    {
        config([
            'mail.admin_notification_email' => 'admin@example.test',
            'services.resend.api_key' => 'test-resend-key',
            'services.resend.from' => 'alerts@example.test',
        ]);
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'contact_test'], 200)]);

        $payload = [
            'nombre' => 'Ana Pérez',
            'correo' => 'ana@example.test',
            'rubro' => 'Yoga',
            'mensaje' => 'Quisiera consultar por las clases.',
        ];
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

        $payload = [
            'nombre' => 'Ana Pérez',
            'correo' => 'ana@example.test',
            'rubro' => 'Yoga',
            'mensaje' => 'Quisiera consultar por las clases.',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/public/contact', $payload)->assertStatus(503);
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
}
