<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cotización por recinto (la aprobación selectiva recalcula el total), vigencia de la propuesta, quién cerró
     * la solicitud y el aviso de pago del solicitante. Las filas anteriores quedan en NULL: no se inventan datos.
     */
    public function up(): void
    {
        Schema::table('solicitud_recintos', function (Blueprint $table) {
            $table->decimal('renta_anual_cotizada', 12, 2)->nullable()->after('layout_json');
        });

        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->timestamp('cotizacion_vigente_hasta')->nullable()->after('cotizada_at');
            $table->enum('cerrada_por', ['admin', 'solicitante'])->nullable()->after('resuelta_at');
            $table->timestamp('pago_reportado_at')->nullable()->after('aceptada_cliente_at');
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->dropColumn(['cotizacion_vigente_hasta', 'cerrada_por', 'pago_reportado_at']);
        });
        Schema::table('solicitud_recintos', function (Blueprint $table) {
            $table->dropColumn('renta_anual_cotizada');
        });
    }
};
