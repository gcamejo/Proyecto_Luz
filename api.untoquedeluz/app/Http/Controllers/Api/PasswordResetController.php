<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ResendApiMailer;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

class PasswordResetController extends Controller
{
    public function forgot(Request $request, ResendApiMailer $mailer): JsonResponse
    {
        $validated = $request->validate(['email' => 'required|string|email|max:100']);

        Password::broker('users')->sendResetLink($validated, function ($user, $token) use ($mailer) {
            $baseUrl = rtrim((string) config('app.frontend_url'), '/');
            $scheme = parse_url($baseUrl, PHP_URL_SCHEME);

            if (!filter_var($baseUrl, FILTER_VALIDATE_URL)
                || !in_array($scheme, ['http', 'https'], true)
                || (config('app.env') === 'production' && $scheme !== 'https')
                || parse_url($baseUrl, PHP_URL_QUERY) !== null
                || parse_url($baseUrl, PHP_URL_FRAGMENT) !== null
                || parse_url($baseUrl, PHP_URL_USER) !== null) {
                Log::error('Password reset delivery failed: frontend URL is not configured correctly.');
                return;
            }

            $url = $baseUrl.'/recuperar-contrasena?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], '', '&', PHP_QUERY_RFC3986);

            try {
                $sent = $mailer->send(
                    $user->getEmailForPasswordReset(),
                    'Recuperar contraseña',
                    "Para recuperar tu contraseña, abrí este enlace:\n\n{$url}\n\n"
                        ."El enlace vence en ".config('auth.passwords.users.expire')." minutos y se puede usar una sola vez.\n"
                        .'Si no solicitaste recuperar tu contraseña, ignorá este correo.',
                    'password-reset-'.Str::uuid(),
                    'password_reset'
                );
            } catch (Throwable) {
                $sent = false;
            }

            if (!$sent) {
                // Do not log the recipient, URL, token or transport exception message.
                Log::error('Password reset delivery failed.');
            }
        });

        return response()->json([
            'message' => 'Si el correo está registrado, intentaremos enviar un enlace. El envío puede fallar; si no llega, intentá nuevamente más tarde.',
        ], 202);
    }

    public function reset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|string|email|max:100',
            'token' => 'required|string|max:255',
            'password' => 'required|string|min:8|max:100|confirmed',
        ]);

        $status = DB::transaction(function () use ($validated) {
            $broker = Password::broker('users');
            $model = app(config('auth.providers.users.model'));
            $user = $model->newQuery()->where('email', $validated['email'])->lockForUpdate()->first();

            // Lock before the broker's reads, so concurrent resets cannot reuse a token.
            DB::table(config('auth.passwords.users.table'))
                ->where('email', $user ? $user->getEmailForPasswordReset() : $validated['email'])
                ->lockForUpdate()
                ->first();

            return $broker->reset($validated, function ($user, $password) {
                $user->password = Hash::make($password);
                $user->save();
                $user->tokens()->delete();
                event(new PasswordReset($user));
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => 'El enlace es inválido o ha vencido.'], 422);
        }

        return response()->json(['message' => 'La contraseña se actualizó correctamente.']);
    }
}
