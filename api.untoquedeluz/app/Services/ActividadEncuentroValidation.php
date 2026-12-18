<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ActividadEncuentroValidation
{
    public static function validate(array $data, bool $allowEstado = false, bool $requireFuture = true): array
    {
        $rules = [
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'cupo' => ['required', 'integer', 'min:1', 'max:10000'],
            'precio' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'sena' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'regex:/^\d{1,8}(\.\d{1,2})?$/', 'lte:precio'],
        ];
        if ($allowEstado) {
            $rules['estado'] = ['required', 'in:activo,cancelado'];
        }
        $validated = Validator::make($data, $rules)->validate();
        if ($requireFuture && Carbon::createFromFormat('!Y-m-d H:i', $validated['fecha'].' '.$validated['hora_inicio'], config('app.timezone'))->lessThanOrEqualTo(now(config('app.timezone')))) {
            throw ValidationException::withMessages(['fecha' => 'El encuentro debe ser futuro.']);
        }
        return $validated;
    }
}
