<?php

namespace App\Services;

use App\Models\Yoguini;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class EmailVerificationService
{
    private const CODE_LIFETIME_MINUTES = 15;
    private const MAX_CODE_ATTEMPTS = 5;
    private const MAX_EMAIL_REQUESTS_PER_HOUR = 3;

    public function __construct(private ResendApiMailer $mailer)
    {
    }

    public function sendCode(Yoguini $user): void
    {
        if ($user->email_verified_at !== null) {
            return;
        }

        $normalizedEmail = mb_strtolower(trim((string) $user->email));
        $rateLimitKey = 'email-verification:'.hash('sha256', $normalizedEmail);

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_EMAIL_REQUESTS_PER_HOUR)) {
            return;
        }

        RateLimiter::hit($rateLimitKey, 3600);
        $now = now();
        DB::table('email_verification_codes')->where('expires_at', '<=', $now)->delete();

        $code = (string) random_int(100000, 999999);
        $codeHash = Hash::make($code);

        DB::table('email_verification_codes')->updateOrInsert(
            ['user_id' => $user->getKey()],
            [
                'code_hash' => $codeHash,
                'expires_at' => $now->copy()->addMinutes(self::CODE_LIFETIME_MINUTES),
                'attempts' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $userId = $user->getKey();
        $recipient = (string) $user->email;
        $pending = true;
        app()->terminating(function () use ($userId, $recipient, $code, $codeHash, &$pending) {
            if (!$pending) {
                return;
            }

            $pending = false;
            $sent = $this->mailer->send(
                $recipient,
                'Verificá tu correo electrónico',
                "Tu código para verificar el correo es: {$code}\n\n"
                    .'Vence en 15 minutos. Si no creaste esta cuenta, ignorá este correo.',
                'email-verification-'.$userId.'-'.Str::uuid(),
                'email_verification'
            );

            if (!$sent) {
                DB::table('email_verification_codes')
                    ->where('user_id', $userId)
                    ->where('code_hash', $codeHash)
                    ->delete();
            }
        });
    }

    public function verify(string $email, string $code): bool
    {
        $normalizedEmail = mb_strtolower(trim($email));

        return DB::transaction(function () use ($normalizedEmail, $code): bool {
            $user = Yoguini::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->lockForUpdate()
                ->first();

            if (!$user) {
                return false;
            }

            if ($user->email_verified_at !== null) {
                DB::table('email_verification_codes')->where('user_id', $user->getKey())->delete();
                return false;
            }

            $verificationCode = DB::table('email_verification_codes')
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if (!$verificationCode) {
                return false;
            }

            if (now()->greaterThanOrEqualTo(Carbon::parse($verificationCode->expires_at))
                || $verificationCode->attempts >= self::MAX_CODE_ATTEMPTS) {
                DB::table('email_verification_codes')->where('id', $verificationCode->id)->delete();
                return false;
            }

            if (!Hash::check($code, $verificationCode->code_hash)) {
                DB::table('email_verification_codes')
                    ->where('id', $verificationCode->id)
                    ->increment('attempts');

                if ($verificationCode->attempts + 1 >= self::MAX_CODE_ATTEMPTS) {
                    DB::table('email_verification_codes')->where('id', $verificationCode->id)->delete();
                }

                return false;
            }

            $user->email_verified_at = now();
            $user->save();
            DB::table('email_verification_codes')->where('id', $verificationCode->id)->delete();

            return true;
        });
    }
}
