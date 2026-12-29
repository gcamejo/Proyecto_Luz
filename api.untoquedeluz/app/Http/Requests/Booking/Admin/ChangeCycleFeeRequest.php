<?php

namespace App\Http\Requests\Booking\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ChangeCycleFeeRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'precio' => 'required|numeric|min:0.01|max:99999999.99',
            'desde' => 'required|date_format:Y-m',
        ];
    }
}
