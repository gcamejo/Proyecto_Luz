<?php

namespace App\Http\Requests\Booking\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ChangeCycleScheduleTimeRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'hora_inicio' => 'required|date_format:H:i',
            'avisar' => 'required|boolean',
        ];
    }
}
