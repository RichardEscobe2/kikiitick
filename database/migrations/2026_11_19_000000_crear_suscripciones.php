<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Suscripción anual (SaaS): fuente de la comisión por boleto y de la vigencia. Se rellena a partir de las
     * solicitudes ya aprobadas para que los organizadores existentes no queden sin suscripción.
     */
    public function up(): void
    {
        Schema::create('suscripciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('solicitud_id')->nullable()->constrained('solicitudes_organizador')->nullOnDelete()->cascadeOnUpdate();
            $table->decimal('monto_anual', 12, 2);
            $table->decimal('comision_por_boleto', 10, 2)->default(0);
            $table->date('vigente_desde');
            $table->date('vigente_hasta');
            $table->enum('estatus', ['activa', 'por_vencer', 'vencida'])->default('activa');
            $table->timestamps();

            $table->index(['usuario_id', 'estatus'], 'suscripciones_usuario_estatus_index');
            $table->index('vigente_hasta', 'suscripciones_vigente_hasta_index');
        });

        $this->conservandoVinculos(function () {
            Schema::table('teatros', function (Blueprint $table) {
                $table->foreignId('suscripcion_id')->nullable()->after('layout_activo_id')
                    ->constrained('suscripciones')->nullOnDelete()->cascadeOnUpdate();
            });
        });

        $this->rellenarDesdeSolicitudesAprobadas();
    }

    public function down(): void
    {
        $this->conservandoVinculos(function () {
            Schema::table('teatros', function (Blueprint $table) {
                $table->dropConstrainedForeignId('suscripcion_id');
            });
        });
        Schema::dropIfExists('suscripciones');
    }

    /**
     * SQLite (solo la suite de pruebas) reconstruye `teatros` al alterarla y, con las llaves foráneas activas,
     * el ON DELETE SET NULL borraría `solicitud_recintos.teatro_generado_id`. Se respalda y restaura el vínculo;
     * en MySQL el ALTER es en sitio y esto es un no-op.
     */
    private function conservandoVinculos(callable $alterar): void
    {
        $vinculos = DB::table('solicitud_recintos')->whereNotNull('teatro_generado_id')->pluck('teatro_generado_id', 'id');
        $alterar();
        foreach ($vinculos as $id => $teatroId) {
            DB::table('solicitud_recintos')->where('id', $id)->whereNull('teatro_generado_id')->update(['teatro_generado_id' => $teatroId]);
        }
    }

    private function rellenarDesdeSolicitudesAprobadas(): void
    {
        $hoy = Carbon::today();

        DB::table('solicitudes_organizador')
            ->where('estatus', 'aprobada')->whereNotNull('monto_anual_cotizado')->orderBy('id')
            ->get()->each(function ($s) use ($hoy) {
                $desde = Carbon::parse($s->resuelta_at ?? $s->updated_at ?? $hoy)->startOfDay();
                $hasta = $desde->copy()->addYear();
                $estatus = $hasta->lt($hoy) ? 'vencida' : ($hoy->diffInDays($hasta, false) <= 30 ? 'por_vencer' : 'activa');

                $id = DB::table('suscripciones')->insertGetId([
                    'usuario_id' => $s->usuario_id, 'solicitud_id' => $s->id,
                    'monto_anual' => $s->monto_anual_cotizado, 'comision_por_boleto' => $s->comision_por_boleto_cotizada ?? 0,
                    'vigente_desde' => $desde->toDateString(), 'vigente_hasta' => $hasta->toDateString(),
                    'estatus' => $estatus, 'created_at' => now(), 'updated_at' => now(),
                ]);

                $teatros = DB::table('solicitud_recintos')->where('solicitud_id', $s->id)
                    ->where('estatus_revision', 'aprobado')->whereNotNull('teatro_generado_id')->pluck('teatro_generado_id');
                DB::table('teatros')->whereIn('id', $teatros)->update(['suscripcion_id' => $id]);
            });
    }
};
