<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('ciclos', function (Blueprint $table) {
            $table->string('tipo', 32)->default('yoga');
            $table->text('descripcion')->nullable();
        });
    }

    public function down()
    {
        Schema::table('ciclos', function (Blueprint $table) {
            $table->dropColumn(['tipo', 'descripcion']);
        });
    }
};
