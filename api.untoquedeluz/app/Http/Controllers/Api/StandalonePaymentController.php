<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\StoreStandalonePaymentRequest;
use App\Http\Requests\Payments\VoidWithReasonRequest;
use App\Http\Resources\Payments\PagoIndependienteResource;
use App\Models\Actividade;
use App\Models\ActividadEncuentro;
use App\Models\ActividadReserva;
use App\Models\PagoIndependiente;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StandalonePaymentController extends Controller
{
    private const RELATIONS = ['actividad:id,titulo', 'reserva:id,encuentro_id,email,estado', 'reserva.encuentro:id,fecha,hora_inicio'];

    public function index(Request $request)
    {
        $data = $request->validate([
            'periodo' => ['nullable', 'date_format:Y-m'],
            'estado' => ['nullable', 'in:vigente,anulado'],
            'actividad_id' => ['nullable', 'integer', 'min:1'],
            'reserva_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = PagoIndependiente::with(self::RELATIONS);
        if (!empty($data['periodo'])) {
            $start = Carbon::createFromFormat('Y-m-d', $data['periodo'].'-01', config('app.timezone'))->startOfDay();
            $query->where('fecha_pago', '>=', $start->toDateString())
                ->where('fecha_pago', '<', $start->copy()->addMonth()->toDateString());
        }
        foreach (['estado', 'actividad_id', 'reserva_id'] as $filter) {
            if (isset($data[$filter])) {
                $query->where($filter, $data[$filter]);
            }
        }

        return response()->json(PagoIndependienteResource::collection(
            $query->orderByDesc('fecha_pago')->orderByDesc('id')->get()
        )->resolve());
    }

    public function store(StoreStandalonePaymentRequest $request)
    {
        $data = $request->validated();
        $data['registrado_por'] = $request->user()->id;
        $payment = DB::transaction(function () use ($data) {
            // Serialize with activity deletion, which locks the same row.
            if (!empty($data['actividad_id'])) {
                Actividade::whereKey($data['actividad_id'])->lockForUpdate()->firstOrFail();
            }
            if (!empty($data['reserva_id'])) {
                // Validation ran before the transaction; recheck while holding the
                // same encounter/reservation locks used by activity deletion.
                $encuentroId = ActividadReserva::whereKey($data['reserva_id'])->value('encuentro_id');
                $encuentro = ActividadEncuentro::whereKey($encuentroId)->lockForUpdate()->first();
                $reserva = ActividadReserva::whereKey($data['reserva_id'])->lockForUpdate()->first();
                if (!$encuentro || !$reserva || $reserva->encuentro_id != $encuentro->id
                    || $encuentro->actividad_id != $data['actividad_id']) {
                    throw ValidationException::withMessages(['reserva_id' => 'La reserva ya no pertenece a la actividad.']);
                }
            }
            return PagoIndependiente::create($data);
        }, 3);

        return response()->json((new PagoIndependienteResource($payment->fresh(self::RELATIONS)))->resolve(), 201);
    }

    public function void(VoidWithReasonRequest $request, $standalonePayment)
    {
        $payment = DB::transaction(function () use ($request, $standalonePayment) {
            $payment = PagoIndependiente::whereKey($standalonePayment)->lockForUpdate()->firstOrFail();
            if ($payment->estado !== PagoIndependiente::VIGENTE) {
                throw ValidationException::withMessages(['pago' => 'The payment is already voided.']);
            }
            $payment->estado = PagoIndependiente::ANULADO;
            $payment->anulado_en = now(config('app.timezone'));
            $payment->anulado_por = $request->user()->id;
            $payment->motivo_anulacion = trim($request->validated()['motivo']);
            $payment->save();
            return $payment;
        }, 3);

        return response()->json((new PagoIndependienteResource($payment->load(self::RELATIONS)))->resolve());
    }
}
