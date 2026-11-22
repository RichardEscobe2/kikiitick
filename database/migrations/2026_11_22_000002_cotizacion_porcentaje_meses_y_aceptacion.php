<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A-03 / A-04 · RN-21, RN-22, RN-28. Comisión en PORCENTAJE (0–12 %), vigencia del contrato en MESES (1–30), datos
 * bancarios estructurados y evidencia de la aceptación legal. Aditiva: los montos fijos anteriores se conservan como
 * dato histórico y las ventas ya hechas no cambian (guardan su importe por línea).
 *
 * Backfill: un monto fijo no se puede convertir a % sin un precio, así que las suscripciones y eventos existentes
 * pasan al 6 % por defecto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes_organizador', function (Blueprint $table): void {
            $table->decimal('comision_porcentaje', 5, 2)->nullable()->after('comision_por_boleto_cotizada');
            $table->unsignedTinyInteger('meses_contrato')->nullable()->after('comision_porcentaje');
            $table->json('datos_bancarios')->nullable()->after('datos_bancarios_pago');
            $table->string('terminos_version', 20)->nullable()->after('aceptada_cliente_at');
            $table->timestamp('terminos_aceptados_at')->nullable()->after('terminos_version');
            $table->string('aceptacion_ip', 45)->nullable()->after('terminos_aceptados_at');
            $table->string('aceptacion_huella', 64)->nullable()->after('aceptacion_ip');
        });

        Schema::table('suscripciones', function (Blueprint $table): void {
            $table->decimal('comision_porcentaje', 5, 2)->default(6)->after('comision_por_boleto');
            $table->unsignedTinyInteger('meses_contrato')->nullable()->after('comision_porcentaje');
        });

        Schema::table('eventos', function (Blueprint $table): void {
            $table->decimal('comision_porcentaje', 5, 2)->nullable()->after('comision_por_boleto');
        });

        DB::table('eventos')->whereNull('comision_porcentaje')->update(['comision_porcentaje' => 6]);
    }

    public function down(): void
    {
        Schema::table('eventos', function (Blueprint $table): void {
            $table->dropColumn('comision_porcentaje');
        });

        Schema::table('suscripciones', function (Blueprint $table): void {
            $table->dropColumn(['comision_porcentaje', 'meses_contrato']);
        });

        Schema::table('solicitudes_organizador', function (Blueprint $table): void {
            $table->dropColumn(['comision_porcentaje', 'meses_contrato', 'datos_bancarios', 'terminos_version', 'terminos_aceptados_at', 'aceptacion_ip', 'aceptacion_huella']);
        });
    }
};
