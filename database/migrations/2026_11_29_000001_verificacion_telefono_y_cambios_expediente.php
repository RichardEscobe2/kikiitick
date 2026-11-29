<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->timestamp('telefono_verificado_at')->nullable();
            $table->text('telegram_chat_id')->nullable();
        });

        // Cambios que un organizador pide sobre su expediente aprobado: no se aplican hasta que un admin los aprueba.
        Schema::create('cambios_expediente', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes_organizador')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('tipo', 12); // documento | fiscales
            $table->string('documento_tipo', 40)->nullable();
            $table->text('datos')->nullable(); // cifrado: datos fiscales propuestos o metadatos del archivo
            $table->string('estatus', 12)->default('en_revision'); // en_revision | aprobado | rechazado
            $table->text('motivo_rechazo')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamp('revisado_at')->nullable();
            $table->timestamps();

            $table->index(['estatus', 'created_at'], 'cambios_expediente_estatus_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cambios_expediente');
        Schema::table('usuarios', fn (Blueprint $t) => $t->dropColumn(['telefono_verificado_at', 'telegram_chat_id']));
    }
};
