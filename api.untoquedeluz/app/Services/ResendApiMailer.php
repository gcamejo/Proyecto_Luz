<?php

namespace App\Services;

use App\Support\ResendSslPolicy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ResendApiMailer
{
    private const ENDPOINT = 'https://api.resend.com/emails';
    private const TIMEOUT_SECONDS = 5;

    public function send(
        string $recipient,
        string $subject,
        string $text,
        string $idempotencyKey,
        string $purpose,
        ?string $fromOverride = null,
        ?string $replyTo = null
    )
    {
        $apiKey = trim((string) config('services.resend.api_key'));
        $from = trim((string) ($fromOverride ?? config('services.resend.from')));
        $caBundle = trim((string) config('services.resend.ca_bundle'));

        if ($apiKey === '' || $from === '' || trim($recipient) === '') {
            Log::warning('Resend email skipped because configuration is incomplete.', [
                'purpose' => $purpose,
            ]);
            return false;
        }

        if ($caBundle !== '' && !is_file($caBundle)) {
            Log::warning('Resend CA bundle is not available.', [
                'purpose' => $purpose,
            ]);
            return false;
        }

        try {
            $request = Http::acceptJson();

            if ($caBundle !== '') {
                $request = $request->withOptions(['verify' => $caBundle]);
            }

            if (!ResendSslPolicy::shouldVerify((string) config('app.env'), (bool) config('services.resend.verify_ssl', true))) {
                $request = $request->withoutVerifying();
            }

            $payload = [
                'from' => $from,
                'to' => [$recipient],
                'subject' => $subject,
                'text' => $text,
            ];

            if ($replyTo !== null) {
                $payload['reply_to'] = trim($replyTo);
            }

            $response = $request
                ->withToken($apiKey)
                ->withHeaders(['Idempotency-Key' => substr($idempotencyKey, 0, 256)])
                ->timeout(self::TIMEOUT_SECONDS)
                ->retry(2, 250, function ($exception) {
                    return $exception instanceof ConnectionException;
                })
                ->post(self::ENDPOINT, $payload);

            if ($response->successful()) {
                return true;
            }

            $context = [
                'purpose' => $purpose,
                'status' => $response->status(),
            ];
            // A provider response could echo the recovery token in its error fields.
            if ($purpose !== 'password_reset') {
                $errorType = $response->json('name');
                if (!is_string($errorType) || !preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $errorType)) {
                    $errorType = 'http_error';
                }
                $context['error_type'] = $errorType;
            }
            Log::warning('Resend HTTP email request failed.', $context);

            return false;
        } catch (Throwable $exception) {
            Log::warning('Resend HTTP email transport failed.', [
                'purpose' => $purpose,
                'exception_type' => get_class($exception),
            ]);

            return false;
        }
    }
}
