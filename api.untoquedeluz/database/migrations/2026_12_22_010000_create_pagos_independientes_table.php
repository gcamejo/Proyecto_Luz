<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pagos_independientes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->unsignedInteger('actividad_id')->nullable();
            $table->foreign('actividad_id')->references('id')->on('actividades')->restrictOnDelete();
            $table->foreignId('reserva_id')->nullable()->constrained('actividad_reservas')->restrictOnDelete();
            $table->string('concepto')->nullable();
            $table->decimal('monto', 12, 2);
            $table->date('fecha_pago');
            $table->string('metodo');
            $table->string('referencia')->nullable();
            $table->text('nota')->nullable();
            $table->integer('registrado_por');
            $table->foreign('registrado_por')->references('id')->on('yoguinis');
            $table->string('estado')->default('vigente');
            $table->timestamp('anulado_en')->nullable();
            $table->integer('anulado_por')->nullable();
            $table->foreign('anulado_por')->references('id')->on('yoguinis');
            $table->text('motivo_anulacion')->nullable();
            $table->timestamps();
            $table->index(['fecha_pago', 'id']);
            $table->index(['actividad_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_independientes');
    }
};
