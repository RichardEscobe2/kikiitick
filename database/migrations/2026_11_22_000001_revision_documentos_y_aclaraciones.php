<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A-01 / A-04 · Revisión individual de documentos (verificado / rechazado con motivo) e hilo de aclaraciones.
 * Aditiva: `verificado_at` se conserva y el estatus se rellena a partir de él.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitud_documentos', function (Blueprint $table): void {
            $table->string('estatus', 12)->default('pendiente')->after('tipo');
            $table->text('motivo_rechazo')->nullable()->after('estatus');
            $table->foreignId('revisado_por')->nullable()->after('motivo_rechazo')->constrained('usuarios')->nullOnDelete();
            $table->timestamp('revisado_at')->nullable()->after('revisado_por');
            $table->index(['solicitud_id', 'estatus'], 'sol_doc_estatus_idx');
        });

        DB::table('solicitud_documentos')->whereNotNull('verificado_at')->update(['estatus' => 'verificado', 'revisado_at' => DB::raw('verificado_at')]);

        Schema::create('solicitud_comentarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes_organizador')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('rol_autor', 12); // solicitante | admin
            $table->text('cuerpo');
            $table->timestamp('leido_at')->nullable();
            $table->timestamps();

            $table->index(['solicitud_id', 'created_at'], 'sol_comentarios_hilo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitud_comentarios');

        Schema::table('solicitud_documentos', function (Blueprint $table): void {
            $table->dropIndex('sol_doc_estatus_idx');
            $table->dropConstrainedForeignId('revisado_por');
            $table->dropColumn(['estatus', 'motivo_rechazo', 'revisado_at']);
        });
    }
};
