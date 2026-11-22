<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RN-29 · Corte de caja de taquilla: snapshot INMUTABLE de la jornada (día natural) de un cajero en una taquilla, que cierra el
 * organizador dueño del recinto. Los totales «del sistema» se recalculan en el servidor al cerrar; el efectivo contado lo
 * captura el organizador y la diferencia se guarda ya calculada. Nada financiero se elimina (restrictOnDelete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cortes_taquilla', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organizador_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('taquilla_id')->constrained('taquillas')->restrictOnDelete();
            $table->foreignId('vendedor_id')->constrained('usuarios')->restrictOnDelete();
            $table->date('fecha');
            $table->unsignedInteger('ventas')->default(0);
            $table->unsignedInteger('boletos')->default(0);
            $table->decimal('total_sistema', 12, 2)->default(0);
            $table->decimal('efectivo_sistema', 12, 2)->default(0);
            $table->decimal('tarjeta_sistema', 12, 2)->default(0);
            $table->decimal('efectivo_contado', 12, 2);
            $table->decimal('diferencia', 12, 2);
            $table->string('observaciones', 500)->nullable();
            $table->foreignId('cerrado_por')->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('cerrado_at');
            $table->timestamps();

            // Un solo corte por caja (taquilla + cajero) y día natural.
            $table->unique(['taquilla_id', 'vendedor_id', 'fecha'], 'cortes_taquilla_caja_dia_unique');
            $table->index(['organizador_id', 'fecha'], 'cortes_taquilla_org_fecha_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cortes_taquilla');
    }
};
