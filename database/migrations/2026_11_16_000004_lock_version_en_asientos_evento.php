<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 3: bloqueo optimista del inventario. Cada transición de estado de una butaca
 * (reservar, ligar a una venta, vender, liberar) hace UPDATE … SET lock_version = lock_version + 1
 * condicionado al estado esperado. El incremento garantiza que la fila SIEMPRE cambie, de modo que
 * "filas afectadas" sea una señal fiable de haber ganado la butaca (en MySQL un UPDATE que no
 * modifica valores reporta 0 filas afectadas, lo que daría falsos conflictos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asientos_evento', function (Blueprint $table) {
            $table->unsignedInteger('lock_version')->default(0)->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('asientos_evento', function (Blueprint $table) {
            $table->dropColumn('lock_version');
        });
    }
};
