<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cargo por servicio opcional definido POR ZONA del evento (por defecto 0). La comisión efectiva de
 * cada boleto = comisión fija del evento (eventos.comision_fija_empresa) + comisión de su zona, y
 * se congela en detalles_venta.comision_unitaria al vender.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('zonas_evento', function (Blueprint $table) {
            $table->decimal('comision_unitaria', 10, 2)->default(0)->after('precio_base');
        });
    }

    public function down(): void
    {
        Schema::table('zonas_evento', function (Blueprint $table) {
            $table->dropColumn('comision_unitaria');
        });
    }
};
