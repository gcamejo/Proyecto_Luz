<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ciclo_cuotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ciclo_id')->constrained('ciclos')->cascadeOnDelete();
            $table->date('desde');
            $table->decimal('precio', 10, 2);
            $table->timestamps();
            $table->unique(['ciclo_id', 'desde']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ciclo_cuotas');
    }
};
