<?php

namespace App\Services;

use App\Models\Yoguini;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PasswordResetService
{
    private const CODE_LIFETIME_MINUTES = 15;
    private const MAX_CODE_ATTEMPTS = 5;
    private const MAX_EMAIL_REQUESTS_PER_HOUR = 3;

    public function __construct(private ResendApiMailer $mailer)
    {
    }

    public function sendCode(string $email): void
    {
        $normalizedEmail = mb_strtolower(trim($email));
        $rateLimitKey = 'password-reset-email:'.hash('sha256', $normalizedEmail);

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_EMAIL_REQUESTS_PER_HOUR)) {
            return;
        }

        RateLimiter::hit($rateLimitKey, 3600);
        DB::table('password_reset_codes')->where('expires_at', '<=', now())->delete();
        $user = Yoguini::query()
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();

        if (!$user) {
            return;
        }

        $code = (string) random_int(100000, 999999);
        $codeHash = Hash::make($code);
        $now = now();

        DB::table('password_reset_codes')->updateOrInsert(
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
        $recipient = $user->email;
        $pending = true;
        app()->terminating(function () use ($userId, $recipient, $code, $codeHash, &$pending) {
            if (!$pending) {
                return;
            }

            $pending = false;
            $sent = $this->mailer->send(
                $recipient,
                'Código para recuperar tu contraseña',
                "Tu código para restablecer la contraseña es: {$code}\n\n"
                    .'Vence en 15 minutos. Si no solicitaste este cambio, ignorá este correo.',
                'password-reset-'.$userId.'-'.Str::uuid(),
                'password_reset'
            );

            if (!$sent) {
                DB::table('password_reset_codes')
                    ->where('user_id', $userId)
                    ->where('code_hash', $codeHash)
                    ->delete();
            }
        });
    }

    public function reset(string $email, string $code, string $password): bool
    {
        $normalizedEmail = mb_strtolower(trim($email));

        return DB::transaction(function () use ($normalizedEmail, $code, $password): bool {
            $user = Yoguini::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->first();

            if (!$user) {
                return false;
            }

            $resetCode = DB::table('password_reset_codes')
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if (!$resetCode) {
                return false;
            }

            if (now()->greaterThanOrEqualTo(Carbon::parse($resetCode->expires_at))
                || $resetCode->attempts >= self::MAX_CODE_ATTEMPTS) {
                DB::table('password_reset_codes')->where('id', $resetCode->id)->delete();
                return false;
            }

            if (!Hash::check($code, $resetCode->code_hash)) {
                DB::table('password_reset_codes')
                    ->where('id', $resetCode->id)
                    ->increment('attempts');

                return false;
            }

            $user->password = Hash::make($password);
            $user->save();
            $user->tokens()->delete();
            DB::table('password_reset_codes')->where('id', $resetCode->id)->delete();

            return true;
        });
    }
}
