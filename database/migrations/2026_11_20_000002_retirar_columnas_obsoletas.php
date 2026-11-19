<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refinamiento UI: retira lo redundante o sin uso (BD-R01, R03, R04, R06, R08).
 *  - solicitudes_organizador.recinto_* : obsoletas desde la cotización por recinto (R-03); la fuente es solicitud_recintos.
 *  - solicitudes_organizador.contrato_url : el contrato es un PDF en solicitud_documentos (tipo 'contrato').
 *  - usuarios.rfc : el RFC del comprador vive en datos_fiscales_usuario; el de la solicitud B2B, en su snapshot.
 *  - ventas.vendedor_id : duplicaba vendido_por_usuario_id (CompraService escribía el mismo valor).
 *  - users : tabla por defecto de Laravel sin uso (el modelo User mapea `usuarios`).
 * `teatros.capacidad_total` (BD-R05) se CONSERVA: es el aforo legal, no un dato derivable (valida el plano).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Consolida antes de borrar: una venta de taquilla sin vendido_por_usuario_id lo recibe de vendedor_id.
        DB::table('ventas')->whereNull('vendido_por_usuario_id')->whereNotNull('vendedor_id')
            ->update(['vendido_por_usuario_id' => DB::raw('vendedor_id')]);

        Schema::table('ventas', fn (Blueprint $t) => $t->dropConstrainedForeignId('vendedor_id'));

        Schema::table('solicitudes_organizador', fn (Blueprint $t) => $t->dropColumn(['recinto_nombre', 'recinto_direccion', 'recinto_capacidad', 'contrato_url']));

        Schema::table('usuarios', fn (Blueprint $t) => $t->dropColumn('rfc'));

        Schema::dropIfExists('users');
    }

    public function down(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::table('usuarios', fn (Blueprint $t) => $t->string('rfc', 13)->nullable()->after('telefono'));

        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->string('recinto_nombre')->nullable();
            $table->string('recinto_direccion')->nullable();
            $table->unsignedInteger('recinto_capacidad')->nullable();
            $table->string('contrato_url', 500)->nullable();
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->foreignId('vendedor_id')->nullable()->after('taquilla_id')->constrained('usuarios')->nullOnDelete();
        });
        DB::table('ventas')->whereNotNull('vendido_por_usuario_id')->whereNotNull('taquilla_id')
            ->update(['vendedor_id' => DB::raw('vendido_por_usuario_id')]);
    }
};
