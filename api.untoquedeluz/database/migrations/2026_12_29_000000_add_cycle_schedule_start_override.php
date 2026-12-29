<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ciclo_horarios', function (Blueprint $table) {
            $table->time('hora_inicio')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ciclo_horarios', function (Blueprint $table) {
            $table->dropColumn('hora_inicio');
        });
    }
};
