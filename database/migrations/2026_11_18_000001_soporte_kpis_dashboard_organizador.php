<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Soporte en base de datos para los KPIs del dashboard del organizador:
 *  - accesos.validado_por_usuario_id: quién escaneó cada boleto (rendimiento de validación por vendedor/taquilla).
 *  - asientos_evento.reservas_expiradas: cuántas veces una reserva de la butaca venció sin concretarse
 *    (el hold se libera y esa información se perdía).
 *  - ventas.taquilla_id / vendedor_id: ya existían pero nunca se escribían; ahora se llenan y se rellenan las ventas POS previas.
 *  - índices por fecha para filtrar por rango.
 * Todo es aditivo y nullable/con default: no destruye datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accesos', function (Blueprint $table) {
            $table->foreignId('validado_por_usuario_id')->nullable()->after('escaneado_at')
                ->constrained('usuarios')->nullOnDelete();
            $table->index(['validado_por_usuario_id', 'escaneado_at'], 'accesos_validador_escaneo_index');
        });

        Schema::table('asientos_evento', function (Blueprint $table) {
            $table->unsignedInteger('reservas_expiradas')->default(0)->after('lock_version');
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->index(['evento_id', 'fecha_venta'], 'ventas_evento_fecha_index');
        });

        // Atribución de las ventas de taquilla previas (se identificaban solo por vendido_por_usuario_id).
        DB::table('ventas')->whereNotNull('vendido_por_usuario_id')->whereNull('vendedor_id')
            ->update(['vendedor_id' => DB::raw('vendido_por_usuario_id')]);
        DB::table('ventas')->whereNotNull('vendido_por_usuario_id')->whereNull('taquilla_id')
            ->update(['taquilla_id' => DB::raw('(select taquilla_id from usuarios where usuarios.id = ventas.vendido_por_usuario_id)')]);
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropIndex('ventas_evento_fecha_index');
        });
        Schema::table('asientos_evento', function (Blueprint $table) {
            $table->dropColumn('reservas_expiradas');
        });
        Schema::table('accesos', function (Blueprint $table) {
            // MySQL/MariaDB: el índice compuesto sostiene la FK (error 1553 si se borra antes). Orden: FK → índice → columna.
            $table->dropForeign(['validado_por_usuario_id']);
            $table->dropIndex('accesos_validador_escaneo_index');
            $table->dropColumn('validado_por_usuario_id');
        });
    }
};
