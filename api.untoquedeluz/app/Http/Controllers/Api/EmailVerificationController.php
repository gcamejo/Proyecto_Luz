<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RequestEmailVerificationCodeRequest;
use App\Http\Requests\VerifyEmailCodeRequest;
use App\Models\Yoguini;
use App\Services\EmailVerificationService;
use Illuminate\Http\JsonResponse;

class EmailVerificationController extends Controller
{
    public function requestCode(
        RequestEmailVerificationCodeRequest $request,
        EmailVerificationService $verification
    ): JsonResponse {
        $email = $request->validated('email');
        $user = Yoguini::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user) {
            $verification->sendCode($user);
        }

        return response()->json([
            'message' => 'Si la cuenta existe y aún no está verificada, recibirás un código.',
        ]);
    }

    public function verify(
        VerifyEmailCodeRequest $request,
        EmailVerificationService $verification
    ): JsonResponse {
        $validated = $request->validated();

        if (!$verification->verify($validated['email'], $validated['code'])) {
            return response()->json([
                'message' => 'El código no es válido o venció. Solicitá uno nuevo e intentá nuevamente.',
                'code' => 'email_verification_code_invalid',
            ], 422);
        }

        return response()->json([
            'message' => 'Correo verificado. Ya podés iniciar sesión.',
        ]);
    }
}
