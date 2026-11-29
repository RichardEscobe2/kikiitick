<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Solicitud de factura de una venta: copia de los datos fiscales al comprar y sello (hora UTC + hash) al confirmarse el pago. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prefacturas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('venta_id')->unique()->constrained('ventas')->restrictOnDelete();
            // Datos personales cifrados en reposo (casts `encrypted`).
            $table->text('rfc');
            $table->text('razon_social');
            $table->string('regimen_fiscal', 120);
            $table->string('codigo_postal', 5);
            $table->string('uso_cfdi', 10);
            $table->text('correo_facturacion')->nullable();
            $table->string('folio', 20)->nullable();
            $table->decimal('monto', 10, 2)->nullable();
            // Texto ISO 8601 exacto que entra en el hash (no se reformatea al leerlo).
            $table->string('sellado_en', 32)->nullable();
            $table->string('hash', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prefacturas');
    }
};
