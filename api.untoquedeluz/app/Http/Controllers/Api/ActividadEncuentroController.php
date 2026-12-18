<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Actividade;
use App\Models\ActividadEncuentro;
use App\Models\ActividadReserva;
use App\Services\ActividadEncuentroValidation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ActividadEncuentroController extends Controller
{
    public static function publicData(ActividadEncuentro $encuentro): array
    {
        return [
            'id' => $encuentro->id,
            'fecha' => $encuentro->fecha,
            'hora_inicio' => $encuentro->hora_inicio,
            'cupo' => $encuentro->cupo,
            'precio' => $encuentro->precio,
            'sena' => $encuentro->sena,
            'disponibles' => max(0, $encuentro->cupo - $encuentro->reservas_activas_count),
            'estado' => $encuentro->estado,
        ];
    }

    public function index(Actividade $actividad)
    {
        return $actividad->encuentros()->withCount('reservasActivas')->orderBy('fecha')->orderBy('hora_inicio')
            ->get()->map(fn ($encuentro) => self::publicData($encuentro));
    }

    public function store(Request $request, Actividade $actividad)
    {
        $data = ActividadEncuentroValidation::validate($request->all());
        $encuentro = DB::transaction(function () use ($actividad, $data) {
            $actividad = Actividade::whereKey($actividad->id)->lockForUpdate()->firstOrFail();
            return $actividad->encuentros()->create($data);
        });
        $encuentro->reservas_activas_count = 0;
        return response()->json(self::publicData($encuentro), 201);
    }

    public function update(Request $request, ActividadEncuentro $encuentro)
    {
        $input = $request->validate([
            'fecha' => 'sometimes|required|date_format:Y-m-d',
            'hora_inicio' => 'sometimes|required|date_format:H:i',
            'cupo' => 'sometimes|required|integer|min:1|max:10000',
            'precio' => 'sometimes|required',
            'sena' => 'sometimes|required',
            'estado' => 'sometimes|required|in:activo,cancelado',
        ]);
        $updated = DB::transaction(function () use ($encuentro, $input) {
            $encuentro = ActividadEncuentro::whereKey($encuentro->id)->lockForUpdate()->firstOrFail();
            if ($encuentro->estado === 'cancelado' && ($input['estado'] ?? 'cancelado') !== 'cancelado') {
                abort(409, 'Un encuentro cancelado no se puede reactivar.');
            }
            $data = array_merge([
                'fecha' => $encuentro->fecha,
                'hora_inicio' => substr($encuentro->hora_inicio, 0, 5),
                'cupo' => $encuentro->cupo,
                'precio' => $encuentro->precio,
                'sena' => $encuentro->sena,
                'estado' => $encuentro->estado,
            ], $input);
            $dateChanged = $data['fecha'] !== $encuentro->fecha || $data['hora_inicio'] !== substr($encuentro->hora_inicio, 0, 5);
            $data = ActividadEncuentroValidation::validate($data, true, $data['estado'] === 'activo' || $dateChanged);
            $occupied = $encuentro->reservasActivas()->count();
            if ($data['cupo'] < $occupied || ($occupied && ($dateChanged || $data['estado'] === 'cancelado'))) {
                abort(409, 'El cambio afecta reservas activas; cancélelas primero.');
            }
            $encuentro->update($data);
            $encuentro->reservas_activas_count = $occupied;
            return $encuentro;
        });
        return self::publicData($updated);
    }

    public function reservar(Request $request, ActividadEncuentro $encuentro)
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'email' => 'required|email|max:100',
            'telefono' => 'required|string|max:30',
            'acepta_privacidad' => 'required|accepted|boolean',
        ]);
        $user = Auth::guard('sanctum')->user();
        $reserva = DB::transaction(function () use ($encuentro, $data, $user) {
            $encuentro = ActividadEncuentro::whereKey($encuentro->id)->lockForUpdate()->firstOrFail();
            $when = Carbon::parse($encuentro->fecha.' '.$encuentro->hora_inicio, config('app.timezone'));
            if ($encuentro->estado !== 'activo' || $when->lessThanOrEqualTo(now(config('app.timezone')))) {
                abort(409, 'El encuentro no está disponible.');
            }
            if ($encuentro->reservasActivas()->where('email', $data['email'])->exists()) {
                abort(409, 'Ya existe una reserva activa para este correo.');
            }
            if ($encuentro->reservasActivas()->count() >= $encuentro->cupo) {
                abort(409, 'No hay cupos disponibles.');
            }
            return $encuentro->reservas()->create([
                'user_id' => $user?->id,
                'email' => $data['email'],
                'telefono' => trim($data['telefono']),
                'estado' => 'pendiente_sena',
                'precio' => $encuentro->precio,
                'sena' => $encuentro->sena,
                'privacidad_version' => (string) config('legal.policy_version'),
                'privacidad_aceptada_en' => now(config('app.timezone')),
            ]);
        }, 3);
        return response()->json(['id' => $reserva->id, 'estado' => $reserva->estado], 201);
    }

    public function reservas(Request $request)
    {
        $data = $request->validate(['actividad_id' => 'sometimes|required|integer|min:1']);
        return ActividadReserva::query()->select(['id', 'encuentro_id', 'email', 'telefono', 'estado', 'precio', 'sena'])
            ->with(['encuentro:id,actividad_id,fecha,hora_inicio', 'encuentro.actividad:id,titulo'])
            ->when(isset($data['actividad_id']), fn ($query) => $query->whereHas('encuentro', fn ($query) => $query->where('actividad_id', $data['actividad_id'])))
            ->orderBy('id')->get();
    }

    public function updateReserva(Request $request, ActividadReserva $reserva)
    {
        $data = $request->validate(['estado' => 'required|in:confirmada,cancelada']);
        $reserva = DB::transaction(function () use ($reserva, $data) {
            ActividadEncuentro::whereKey($reserva->encuentro_id)->lockForUpdate()->firstOrFail();
            $reserva = ActividadReserva::whereKey($reserva->id)->lockForUpdate()->firstOrFail();
            if ($reserva->estado === $data['estado']) {
                return $reserva;
            }
            if ($reserva->estado === 'cancelada') {
                abort(409, 'Una reserva cancelada no se puede reactivar.');
            }
            $reserva->update($data);
            return $reserva;
        }, 3);
        return response()->json(['id' => $reserva->id, 'estado' => $reserva->estado]);
    }
}
