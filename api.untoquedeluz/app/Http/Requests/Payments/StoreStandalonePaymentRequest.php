<?php

namespace App\Http\Requests\Payments;

use App\Http\Requests\Payments\Concerns\NormalizesMoneyInput;
use App\Rules\MoneyAmount;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StoreStandalonePaymentRequest extends FormRequest
{
    use NormalizesMoneyInput;

    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $this->normalizeMoney(['monto']);
    }

    public function rules()
    {
        $actividadId = filter_var($this->input('actividad_id'), FILTER_VALIDATE_INT) ?: 0;

        return [
            'nombre' => ['required', 'string', 'max:255'],
            'actividad_id' => ['bail', 'nullable', 'required_with:reserva_id', 'integer', 'exists:actividades,id'],
            'reserva_id' => [
                'bail', 'nullable', 'integer',
                Rule::exists('actividad_reservas', 'id')->whereIn('encuentro_id',
                    DB::table('actividad_encuentros')->select('id')->where('actividad_id', $actividadId)
                ),
            ],
            'concepto' => ['nullable', 'required_without:actividad_id', 'string', 'max:255'],
            'monto' => ['required', new MoneyAmount()],
            'fecha_pago' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Carbon::now(config('app.timezone'))->toDateString()],
            'metodo' => ['required', 'in:efectivo,transferencia,otro'],
            'referencia' => ['nullable', 'string', 'max:255'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
