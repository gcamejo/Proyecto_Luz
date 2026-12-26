<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompletePasswordResetRequest;
use App\Http\Requests\RequestPasswordResetCodeRequest;
use App\Services\PasswordResetService;
use Illuminate\Http\JsonResponse;

class PasswordResetController extends Controller
{
    public function requestCode(
        RequestPasswordResetCodeRequest $request,
        PasswordResetService $passwordReset
    ): JsonResponse {
        $passwordReset->sendCode($request->validated('email'));

        return response()->json([
            'message' => 'Si el correo corresponde a una cuenta, recibirás un código para continuar.',
        ]);
    }

    public function complete(
        CompletePasswordResetRequest $request,
        PasswordResetService $passwordReset
    ): JsonResponse {
        $validated = $request->validated();
        $reset = $passwordReset->reset(
            $validated['email'],
            $validated['code'],
            $validated['password']
        );

        if (!$reset) {
            return response()->json([
                'message' => 'El código no es válido o venció. Solicitá uno nuevo e intentá nuevamente.',
                'code' => 'password_reset_code_invalid',
            ], 422);
        }

        return response()->json([
            'message' => 'La contraseña se actualizó. Ya podés iniciar sesión.',
        ]);
    }
}
