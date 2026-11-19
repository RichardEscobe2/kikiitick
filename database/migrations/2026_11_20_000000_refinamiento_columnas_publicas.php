<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refinamiento UI (Bloque 1, BD-01..BD-06 y BD-10): datos que los mockups muestran y el negocio sí tiene.
 * Todo nullable: no rompe datos previos y es compatible con SQLite y MariaDB.
 *  - teatros.ciudad / teatros.telefono, solicitud_recintos.ciudad
 *  - eventos.subtitulo / duracion_minutos / clasificacion
 *  - taquillas.ubicacion
 * (La portada del evento ya existe: eventos.imagen_url.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teatros', function (Blueprint $table) {
            $table->string('ciudad', 80)->nullable()->after('ubicacion')->index();
            $table->string('telefono', 20)->nullable()->after('ciudad');
        });

        Schema::table('solicitud_recintos', function (Blueprint $table) {
            $table->string('ciudad', 80)->nullable()->after('ubicacion');
        });

        Schema::table('eventos', function (Blueprint $table) {
            $table->string('subtitulo', 160)->nullable()->after('titulo');
            $table->unsignedSmallInteger('duracion_minutos')->nullable()->after('apertura_puertas_minutos');
            $table->string('clasificacion', 30)->nullable()->after('duracion_minutos');
        });

        Schema::table('taquillas', function (Blueprint $table) {
            $table->string('ubicacion', 120)->nullable()->after('nombre');
        });
    }

    public function down(): void
    {
        Schema::table('taquillas', fn (Blueprint $t) => $t->dropColumn('ubicacion'));
        Schema::table('eventos', fn (Blueprint $t) => $t->dropColumn(['subtitulo', 'duracion_minutos', 'clasificacion']));
        Schema::table('solicitud_recintos', fn (Blueprint $t) => $t->dropColumn('ciudad'));
        Schema::table('teatros', function (Blueprint $table) {
            $table->dropIndex(['ciudad']);
            $table->dropColumn(['ciudad', 'telefono']);
        });
    }
};
