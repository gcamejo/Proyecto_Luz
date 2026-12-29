<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ciclo extends Model
{
    use HasFactory, SoftDeletes;

    public const TIPO_YOGA = 'yoga';
    public const TIPO_BALANCE_FITBOARD = 'balance_fitboard';
    public const TIPO_OTROS = 'otros';

    protected $attributes = [
        'tipo' => self::TIPO_YOGA,
        'descripcion' => null,
    ];

    protected $fillable = [
        'nombre',
        'tipo',
        'descripcion',
        'fecha_inicio',
        'fecha_fin',
        'fecha_fin_original',
        'clases_por_semana',
        'precio',
        'precio_clase_individual',
        'activo',
    ];

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
        'fecha_fin_original' => 'date:Y-m-d',
        'clases_por_semana' => 'integer',
        'precio' => 'decimal:2',
        'precio_clase_individual' => 'decimal:2',
        'activo' => 'boolean',
    ];

    public function clases()
    {
        return $this->hasMany(Clase::class);
    }

    public function horarios()
    {
        return $this->belongsToMany(Horario::class, 'ciclo_horarios')->withPivot('hora_inicio');
    }

    public function inscripciones()
    {
        return $this->hasMany(Inscripcion::class);
    }

    public function cuotas()
    {
        return $this->hasMany(CicloCuota::class)->orderBy('desde');
    }

    // `precio` es la cuota inicial; los aumentos quedan en `cuotas` desde el mes indicado.
    public function cuotaPara(string $month): string
    {
        $change = $this->cuotas->filter(function ($fee) use ($month) {
            return $fee->desde->format('Y-m') <= $month;
        })->last();

        return $change ? $change->precio : $this->precio;
    }

    public function cuotaActual(): string
    {
        return $this->cuotaPara(now(config('app.timezone'))->format('Y-m'));
    }

    public function proximaCuota(): ?array
    {
        $month = now(config('app.timezone'))->format('Y-m');
        $next = $this->cuotas->first(function ($fee) use ($month) {
            return $fee->desde->format('Y-m') > $month;
        });

        return $next ? ['desde' => $next->desde->format('Y-m'), 'precio' => $next->precio] : null;
    }
}