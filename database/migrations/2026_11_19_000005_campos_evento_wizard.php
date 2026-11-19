<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Datos del wizard de evento: apertura de puertas y límite de boletos por orden (tope 7, RN-08). */
    public function up(): void
    {
        Schema::table('eventos', function (Blueprint $table) {
            $table->unsignedSmallInteger('apertura_puertas_minutos')->nullable()->after('fecha_hora');
            $table->unsignedTinyInteger('max_boletos_por_orden')->default(7)->after('apertura_puertas_minutos');
        });
    }

    public function down(): void
    {
        Schema::table('eventos', function (Blueprint $table) {
            $table->dropColumn(['apertura_puertas_minutos', 'max_boletos_por_orden']);
        });
    }
};
