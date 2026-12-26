<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicContactRequest;
use App\Services\ResendApiMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PublicContactController extends Controller
{
    public function store(PublicContactRequest $request, ResendApiMailer $mailer): JsonResponse
    {
        $recipient = trim((string) config('mail.contact_recipient_email'));
        $apiKey = trim((string) config('services.resend.api_key'));
        $from = trim((string) config('services.resend.contact_from'));

        if ($recipient === '' || $apiKey === '' || $from === '') {
            Log::warning('Public contact email is not configured.');
            return response()->json([
                'message' => 'El servicio de contacto no está configurado. Intentá nuevamente más tarde o usá WhatsApp.',
                'code' => 'contact_service_unconfigured',
            ], 503);
        }

        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Public contact email recipient is invalid.');
            return response()->json([
                'message' => 'El destinatario de contacto no está configurado correctamente. Intentá nuevamente más tarde.',
                'code' => 'contact_recipient_invalid',
            ], 503);
        }

        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            Log::warning('Public contact email sender is invalid.');
            return response()->json([
                'message' => 'El servicio de contacto no está configurado correctamente. Intentá nuevamente más tarde.',
                'code' => 'contact_sender_invalid',
            ], 503);
        }

        $nombre = trim((string) $request->validated('nombre'));
        $correo = trim((string) $request->validated('correo'));
        $rubro = (string) $request->validated('rubro');
        $mensaje = trim((string) $request->validated('mensaje'));

        $body = "Nueva consulta desde el formulario público\n\n"
            ."Nombre: {$nombre}\n"
            ."Correo: {$correo}\n"
            ."Rubro: {$rubro}\n"
            ."Mensaje:\n{$mensaje}";

        $sent = $mailer->send(
            $recipient,
            'Nueva consulta de contacto',
            $body,
            'contact-'.Str::uuid(),
            'public-contact',
            $from,
            $correo
        );

        if (!$sent) {
            return response()->json([
                'message' => 'No pudimos enviar tu consulta por una falla del servicio. Intentá nuevamente más tarde.',
                'code' => 'contact_service_failed',
            ], 503);
        }

        return response()->json([
            'message' => 'Tu consulta fue recibida correctamente.',
            'data' => ['rubro' => $rubro],
        ], 200);
    }
}
