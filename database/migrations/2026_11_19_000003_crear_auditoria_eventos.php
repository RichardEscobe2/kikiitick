<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bitácora estructurada (solo inserción) que reemplaza la lectura de archivos de log con una regex. */
    public function up(): void
    {
        Schema::create('auditoria_eventos', function (Blueprint $table) {
            $table->id();
            $table->timestamp('ocurrido_en');
            $table->string('nivel', 10);
            $table->string('categoria', 40);
            $table->string('accion', 120);
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete()->cascadeOnUpdate();
            $table->string('rol', 20)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('entidad_tipo', 60)->nullable();
            $table->unsignedBigInteger('entidad_id')->nullable();
            $table->json('contexto')->nullable();

            $table->index('ocurrido_en', 'auditoria_ocurrido_en_index');
            $table->index(['categoria', 'ocurrido_en'], 'auditoria_categoria_fecha_index');
            $table->index(['usuario_id', 'ocurrido_en'], 'auditoria_usuario_fecha_index');
            $table->index(['entidad_tipo', 'entidad_id'], 'auditoria_entidad_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria_eventos');
    }
};
