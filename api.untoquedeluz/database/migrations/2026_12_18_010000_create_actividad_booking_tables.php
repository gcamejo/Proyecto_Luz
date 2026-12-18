<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('actividad_encuentros', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('actividad_id');
            $table->foreign('actividad_id')->references('id')->on('actividades')->restrictOnDelete();
            $table->date('fecha');
            $table->time('hora_inicio');
            $table->unsignedInteger('cupo');
            $table->decimal('precio', 10, 2);
            $table->decimal('sena', 10, 2);
            $table->string('estado', 20)->default('activo');
            $table->timestamps();
            $table->index(['estado', 'fecha', 'hora_inicio']);
        });

        Schema::create('actividad_reservas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('encuentro_id')->constrained('actividad_encuentros')->restrictOnDelete();
            $table->integer('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('yoguinis')->restrictOnDelete();
            $table->string('email', 100);
            $table->string('telefono', 30);
            $table->string('estado', 20)->default('pendiente_sena');
            $table->decimal('precio', 10, 2);
            $table->decimal('sena', 10, 2);
            $table->string('privacidad_version', 100);
            $table->timestamp('privacidad_aceptada_en');
            $table->timestamps();
            $table->index(['encuentro_id', 'estado']);
            $table->index(['encuentro_id', 'email', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actividad_reservas');
        Schema::dropIfExists('actividad_encuentros');
    }
};
