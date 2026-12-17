<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:2', 'max:100'],
            'correo' => ['required', 'string', 'email:rfc', 'max:254'],
            'rubro' => ['required', 'string', Rule::in(['Yoga', 'Muebles LED'])],
            'mensaje' => ['required', 'string', 'min:10', 'max:3000'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Indicá tu nombre.',
            'nombre.min' => 'El nombre debe tener al menos 2 caracteres.',
            'correo.required' => 'Indicá tu correo electrónico.',
            'correo.email' => 'Ingresá un correo electrónico válido.',
            'rubro.in' => 'Seleccioná un rubro válido.',
            'mensaje.required' => 'Escribí tu consulta.',
            'mensaje.min' => 'El mensaje debe tener al menos 10 caracteres.',
            'mensaje.max' => 'El mensaje no puede superar los 3000 caracteres.',
        ];
    }
}
