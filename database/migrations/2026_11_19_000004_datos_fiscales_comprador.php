<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Datos para solicitar factura (se guardan; el timbrado no forma parte de esta etapa). */
    public function up(): void
    {
        Schema::create('datos_fiscales_usuario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->unique()->constrained('usuarios')->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('rfc', 13);
            $table->string('razon_social');
            $table->string('regimen_fiscal', 120);
            $table->string('codigo_postal', 5);
            $table->string('uso_cfdi', 10);
            $table->string('correo_facturacion')->nullable();
            $table->timestamps();
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->boolean('requiere_factura')->default(false)->after('metodo_pago');
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn('requiere_factura');
        });
        Schema::dropIfExists('datos_fiscales_usuario');
    }
};
