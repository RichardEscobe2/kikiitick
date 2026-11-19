<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Confirmación del pago por el admin: `aprobar` la exige. Las solicitudes ya aprobadas se marcan como
     * confirmadas en su fecha de resolución para no dejar historia inconsistente.
     */
    public function up(): void
    {
        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->timestamp('pago_confirmado_at')->nullable()->after('pago_reportado_at');
            $table->foreignId('pago_confirmado_por')->nullable()->after('pago_confirmado_at')
                ->constrained('usuarios')->nullOnDelete()->cascadeOnUpdate();
        });

        DB::table('solicitudes_organizador')->where('estatus', 'aprobada')->whereNull('pago_confirmado_at')
            ->update(['pago_confirmado_at' => DB::raw('COALESCE(resuelta_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pago_confirmado_por');
            $table->dropColumn('pago_confirmado_at');
        });
    }
};
