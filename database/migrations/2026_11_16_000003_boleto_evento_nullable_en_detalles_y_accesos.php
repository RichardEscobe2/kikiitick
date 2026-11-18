<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 2: las líneas de venta y los accesos del modelo nuevo se enlazan a asientos_evento /
 * zonas_evento y ya no dependen de la tarifa heredada (boletos_evento). Hasta la etapa final
 * conviven ambos, así que la columna heredada pasa a admitir NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('detalles_venta', function (Blueprint $table) {
            $table->unsignedBigInteger('boleto_evento_id')->nullable()->change();
        });
        Schema::table('accesos', function (Blueprint $table) {
            $table->unsignedBigInteger('boleto_evento_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Revertir exigiría descartar líneas sin tarifa heredada; se deja la columna nullable.
    }
};
