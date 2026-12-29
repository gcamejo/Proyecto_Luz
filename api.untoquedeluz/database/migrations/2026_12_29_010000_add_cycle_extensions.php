<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ciclos', function (Blueprint $table) {
            $table->date('fecha_fin_original')->nullable();
        });

        Schema::table('cargos', function (Blueprint $table) {
            $table->unique(['inscripcion_id', 'periodo'], 'cargos_inscripcion_periodo_unique');
        });
        Schema::table('cargos', function (Blueprint $table) {
            $table->dropUnique('cargos_inscripcion_id_unique');
        });

        Schema::create('inscripcion_meses_extension', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscripcion_id')->constrained('inscripciones');
            $table->date('periodo');
            $table->timestamps();
            $table->unique(['inscripcion_id', 'periodo'], 'inscripcion_extension_periodo_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('ciclos')->whereNotNull('fecha_fin_original')->exists()
            || DB::table('inscripcion_meses_extension')->exists()) {
            throw new RuntimeException('No se puede revertir mientras existan ciclos o inscripciones extendidos.');
        }
        if (DB::table('cargos')->whereNotNull('inscripcion_id')->groupBy('inscripcion_id')
            ->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('No se puede revertir: existen inscripciones con varios cargos mensuales.');
        }

        Schema::table('cargos', function (Blueprint $table) {
            $table->unique('inscripcion_id');
        });
        Schema::table('cargos', function (Blueprint $table) {
            $table->dropUnique('cargos_inscripcion_periodo_unique');
        });
        Schema::dropIfExists('inscripcion_meses_extension');
        Schema::table('ciclos', function (Blueprint $table) {
            $table->dropColumn('fecha_fin_original');
        });
    }
};
