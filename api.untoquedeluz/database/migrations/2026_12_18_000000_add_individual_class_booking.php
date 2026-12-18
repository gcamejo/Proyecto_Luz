<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndividualClassBooking extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('ciclos', 'precio_clase_individual')) {
            Schema::table('ciclos', function (Blueprint $table) {
                $table->decimal('precio_clase_individual', 10, 2)->nullable();
            });
        }

        if (!Schema::hasColumn('inscripciones', 'tipo')) {
            Schema::table('inscripciones', function (Blueprint $table) {
                $table->string('tipo')->default('ciclo');
            });
        }
        if (!Schema::hasColumn('inscripciones', 'clase_id')) {
            Schema::table('inscripciones', function (Blueprint $table) {
                $table->foreignId('clase_id')->nullable();
            });
        }

        $hasClassForeignKey = collect(Schema::getForeignKeys('inscripciones'))->contains(function ($key) {
            return $key['columns'] === ['clase_id']
                && $key['foreign_table'] === 'clases'
                && $key['foreign_columns'] === ['id'];
        });
        if (!$hasClassForeignKey) {
            Schema::table('inscripciones', function (Blueprint $table) {
                $table->foreign('clase_id')->references('id')->on('clases');
            });
        }

        if (!Schema::hasIndex('inscripciones', 'inscripciones_user_id_ciclo_id_tipo_index')) {
            Schema::table('inscripciones', function (Blueprint $table) {
                $table->index(['user_id', 'ciclo_id', 'tipo']);
            });
        }
        if (Schema::hasIndex('inscripciones', 'inscripciones_user_id_ciclo_id_unique')) {
            Schema::table('inscripciones', function (Blueprint $table) {
                $table->dropUnique('inscripciones_user_id_ciclo_id_unique');
            });
        }
        if (!Schema::hasIndex('inscripciones', 'inscripciones_individual_class_unique')) {
            Schema::table('inscripciones', function (Blueprint $table) {
                $table->unique(
                    ['user_id', 'ciclo_id', 'tipo', 'clase_id'],
                    'inscripciones_individual_class_unique'
                );
            });
        }
    }

    public function down()
    {
        Schema::table('inscripciones', function (Blueprint $table) {
            $table->unique(['user_id', 'ciclo_id']);
        });
        Schema::table('inscripciones', function (Blueprint $table) {
            $table->dropUnique('inscripciones_individual_class_unique');
            $table->dropIndex(['user_id', 'ciclo_id', 'tipo']);
            $table->dropForeign(['clase_id']);
            $table->dropColumn(['tipo', 'clase_id']);
        });

        Schema::table('ciclos', function (Blueprint $table) {
            $table->dropColumn('precio_clase_individual');
        });
    }
}
