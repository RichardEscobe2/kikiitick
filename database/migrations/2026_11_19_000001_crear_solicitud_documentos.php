<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MIME = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    /**
     * Expediente documental de una solicitud. Sustituye a las dos columnas de ruta de `solicitudes_organizador`
     * (cuya API las ocultaba): sus datos se migran aquí antes de eliminarlas.
     */
    public function up(): void
    {
        Schema::create('solicitud_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes_organizador')->cascadeOnDelete()->cascadeOnUpdate();
            $table->enum('tipo', ['constancia_fiscal', 'identificacion_oficial', 'acta_constitutiva', 'contrato', 'comprobante_pago']);
            $table->string('disco', 20)->default('local');
            $table->string('ruta', 500);
            $table->string('nombre_original');
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('tamano_bytes')->nullable();
            $table->foreignId('subido_por')->nullable()->constrained('usuarios')->nullOnDelete()->cascadeOnUpdate();
            $table->timestamp('verificado_at')->nullable();
            $table->timestamps();

            $table->index(['solicitud_id', 'tipo'], 'solicitud_documentos_solicitud_tipo_index');
        });

        foreach (['constancia_fiscal' => 'constancia_fiscal_path', 'identificacion_oficial' => 'identificacion_oficial_path'] as $tipo => $columna) {
            DB::table('solicitudes_organizador')->whereNotNull($columna)->orderBy('id')->get()->each(function ($s) use ($tipo, $columna) {
                $ext = strtolower(pathinfo($s->{$columna}, PATHINFO_EXTENSION));
                DB::table('solicitud_documentos')->insert([
                    'solicitud_id' => $s->id, 'tipo' => $tipo, 'ruta' => $s->{$columna},
                    'nombre_original' => basename($s->{$columna}), 'mime' => self::MIME[$ext] ?? null,
                    'subido_por' => $s->usuario_id, 'created_at' => $s->created_at ?? now(), 'updated_at' => now(),
                ]);
            });
        }

        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->dropColumn(['constancia_fiscal_path', 'identificacion_oficial_path']);
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->string('constancia_fiscal_path')->nullable();
            $table->string('identificacion_oficial_path')->nullable();
        });

        foreach (['constancia_fiscal' => 'constancia_fiscal_path', 'identificacion_oficial' => 'identificacion_oficial_path'] as $tipo => $columna) {
            DB::table('solicitud_documentos')->where('tipo', $tipo)->orderBy('id')->get()->each(function ($d) use ($columna) {
                DB::table('solicitudes_organizador')->where('id', $d->solicitud_id)->update([$columna => $d->ruta]);
            });
        }

        Schema::dropIfExists('solicitud_documentos');
    }
};
