<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Actividade;
use App\Services\ActividadEncuentroValidation;
use App\Services\ActividadDeletionService;
use App\Http\Resources\Payments\PagoIndependienteResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ActividadController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $now = now(config('app.timezone'));
        $Actividades = Actividade::with(['encuentros' => function ($query) use ($now) {
            $query->where('estado', 'activo')
                ->where(function ($query) use ($now) {
                    $query->where('fecha', '>', $now->toDateString())
                        ->orWhere(function ($query) use ($now) {
                            $query->where('fecha', $now->toDateString())->where('hora_inicio', '>', $now->format('H:i:s'));
                        });
                })->withCount('reservasActivas')->orderBy('fecha')->orderBy('hora_inicio');
        }])->get();
        $Actividades->each(function ($actividad) {
            $actividad->setRelation('encuentros', $actividad->encuentros->map(fn ($encuentro) => ActividadEncuentroController::publicData($encuentro)));
        });
        
        return $Actividades;
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request)
    {
        $validated = $request->validate([
            'urlImagen' => 'nullable|string|max:30',
            'titulo' => 'nullable|string|max:30',
            'descripcion' => 'nullable|string|max:500',
            'horarios' => 'nullable|string|max:30',
            'encuentro' => 'sometimes|required|array',
        ]);

        $encuentro = isset($validated['encuentro']) ? ActividadEncuentroValidation::validate($validated['encuentro']) : null;
        $Actividad = DB::transaction(function () use ($validated, $encuentro) {
            $actividad = Actividade::create([
                'urlImagen' => $validated['urlImagen'] ?? 'logo_principal.jpg',
                'titulo' => $validated['titulo'] ?? null,
                'descripcion' => $validated['descripcion'] ?? null,
                'horarios' => $validated['horarios'] ?? null,
            ]);
            if ($encuentro !== null) {
                $actividad->encuentros()->create($encuentro);
            }
            return $actividad;
        });
        return response()->json($Actividad, 201);
    }
    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function storeFile(Request $request)
    {
        
        if($request->file('file'))
        {
        $archivo = $request->file('file');
        $ext = $archivo->getClientOriginalExtension();
        $nombreImagen = 'actividad_'.now()->format('Ymd_His').'.'.$ext;
        $archivo->storeAs('img', $nombreImagen, 'public');
        return $nombreImagen ;
        
        }
    }
    

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $Actividad = Actividade::find($id);
        return $Actividad;
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $Actividad = Actividade::findOrFail($id);
        $validated = $request->validate([
            'urlImagen' => 'nullable|string|max:30',
            'titulo' => 'nullable|string|max:30',
            'descripcion' => 'nullable|string|max:500',
            'horarios' => 'nullable|string|max:30',
        ]);

        $Actividad->fill($validated);
        $Actividad->save();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function deleteImpact($actividad, ActividadDeletionService $service)
    {
        $impact = $service->impact($actividad);
        $impact['pagos'] = PagoIndependienteResource::collection($impact['pagos'])->resolve();
        return response()->json($impact);
    }

    public function destroy(Request $request, $id, ActividadDeletionService $service)
    {
        $data = $request->validate([
            'pagos' => 'sometimes|array',
            'pagos.*' => 'required|array',
            'pagos.*.id' => 'required|integer|min:1|distinct',
            'pagos.*.eliminar' => ['required', function ($attribute, $value, $fail) {
                if (!is_bool($value)) {
                    $fail('La decisión debe ser un booleano.');
                }
            }],
        ]);
        $Actividad = $service->delete($id, $data['pagos'] ?? []);

        $nombreImagen = $Actividad->urlImagen;
        $path = 'img/'.$nombreImagen;
        $mensaje = 'No se elimino archivo';

        if($path != 'img/logo_principal.jpg')
        {
            if(Storage::disk('public')->exists($path))
            {                
                Storage::disk('public')->delete($path);
                $mensaje='Se elimino el archivo '.$path;
            }
        }
        
        return [
                'codigo' => 200,
                'mensaje' => $mensaje
                ];
    }
}
