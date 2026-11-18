<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 1 (EXPANDIR) de la reestructuración en tres capas:
 *
 *   FÍSICA        teatros → layouts_recinto (versionado) → asientos (celdas, sin zona)
 *   COMERCIAL     eventos → zonas_evento (zona + precio por evento) → asientos_evento.zona_evento_id
 *   TRANSACCIONAL ventas.evento_id, detalles_venta (una fila por asiento con precio/zona congelados),
 *                 accesos ↔ detalle/asiento
 *
 * Todo es ADITIVO y nullable: el código actual sigue funcionando. Las tablas/columnas
 * heredadas (zonas_teatro, boletos_evento, asientos.zona_teatro_id, teatros.filas_totales…)
 * se eliminan en la etapa final (CONTRAER), no aquí.
 *
 * Regla de integridad: nada que toque dinero se borra en cascada. Las FK hacia el histórico
 * financiero usan restrictOnDelete; los snapshots (nombre/precio) hacen innecesario el cascade.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── FÍSICO ────────────────────────────────────────────────────────────────
        Schema::create('layouts_recinto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teatro_id')->constrained('teatros')->cascadeOnDelete()->cascadeOnUpdate();
            $table->unsignedInteger('version');
            $table->unsignedSmallInteger('filas');
            $table->unsignedSmallInteger('columnas');
            $table->string('tipo_escenario', 20)->default('frontal'); // frontal | centro
            $table->enum('estado', ['borrador', 'publicado', 'archivado'])->default('borrador');
            $table->timestamp('publicado_at')->nullable();
            $table->timestamps();

            $table->unique(['teatro_id', 'version'], 'layouts_teatro_version_unique');
            $table->index(['teatro_id', 'estado'], 'layouts_teatro_estado_index');
        });

        Schema::table('teatros', function (Blueprint $table) {
            $table->foreignId('layout_activo_id')->nullable()->after('posicion_escenario')
                ->constrained('layouts_recinto')->nullOnDelete();
            $table->softDeletes();
        });

        Schema::table('asientos', function (Blueprint $table) {
            $table->foreignId('layout_id')->nullable()->after('teatro_id')
                ->constrained('layouts_recinto')->cascadeOnDelete();
            $table->unsignedSmallInteger('fila_idx')->nullable()->after('slot_index');
            $table->unsignedSmallInteger('col_idx')->nullable()->after('fila_idx');
            $table->unique(['layout_id', 'fila_idx', 'col_idx'], 'asientos_layout_celda_unique');
        });

        // ── COMERCIAL ─────────────────────────────────────────────────────────────
        Schema::table('eventos', function (Blueprint $table) {
            $table->foreignId('layout_id')->nullable()->after('teatro_id')
                ->constrained('layouts_recinto')->restrictOnDelete();
            $table->softDeletes();
        });

        Schema::create('zonas_evento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evento_id')->constrained('eventos')->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('nombre', 100);
            $table->enum('nivel_proximidad', ['0x', '1x', '2x', '3x', '4x'])->default('3x');
            $table->string('color', 7)->nullable();
            $table->decimal('precio_base', 10, 2)->default(0);
            $table->unsignedSmallInteger('orden')->default(0);
            // Tarifa heredada de la que proviene (solo trazabilidad del backfill; sin FK).
            $table->unsignedBigInteger('origen_zona_teatro_id')->nullable();
            $table->timestamps();

            $table->unique(['evento_id', 'nombre'], 'zonas_evento_nombre_unique');
        });

        Schema::table('asientos_evento', function (Blueprint $table) {
            $table->foreignId('zona_evento_id')->nullable()->after('asiento_id')
                ->constrained('zonas_evento')->nullOnDelete();
            $table->index(['evento_id', 'zona_evento_id', 'estado'], 'asientos_evento_zona_estado_index');
        });

        // ── TRANSACCIONAL ─────────────────────────────────────────────────────────
        Schema::table('ventas', function (Blueprint $table) {
            $table->foreignId('evento_id')->nullable()->after('usuario_id')
                ->constrained('eventos')->restrictOnDelete();
            $table->index(['evento_id', 'estatus_pago'], 'ventas_evento_estatus_index');
        });

        Schema::table('detalles_venta', function (Blueprint $table) {
            $table->foreignId('evento_id')->nullable()->after('venta_id')
                ->constrained('eventos')->restrictOnDelete();
            $table->foreignId('asiento_evento_id')->nullable()->after('boleto_evento_id')
                ->constrained('asientos_evento')->nullOnDelete();
            $table->foreignId('zona_evento_id')->nullable()->after('asiento_evento_id')
                ->constrained('zonas_evento')->nullOnDelete();
            // Snapshots: el reporte de un evento pasado no cambia si luego se edita zona/precio.
            $table->string('zona_nombre', 100)->nullable()->after('zona_evento_id');
            $table->decimal('precio_unitario', 10, 2)->nullable()->after('zona_nombre');
            $table->decimal('comision_unitaria', 10, 2)->nullable()->after('precio_unitario');
            $table->index(['evento_id', 'zona_evento_id'], 'detalles_evento_zona_index');
        });

        Schema::table('accesos', function (Blueprint $table) {
            $table->foreignId('detalle_venta_id')->nullable()->after('venta_id')
                ->constrained('detalles_venta')->nullOnDelete();
            $table->foreignId('asiento_evento_id')->nullable()->after('detalle_venta_id')
                ->constrained('asientos_evento')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('accesos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('asiento_evento_id');
            $table->dropConstrainedForeignId('detalle_venta_id');
        });

        Schema::table('detalles_venta', function (Blueprint $table) {
            $table->dropIndex('detalles_evento_zona_index');
            $table->dropColumn(['zona_nombre', 'precio_unitario', 'comision_unitaria']);
            $table->dropConstrainedForeignId('zona_evento_id');
            $table->dropConstrainedForeignId('asiento_evento_id');
            $table->dropConstrainedForeignId('evento_id');
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropIndex('ventas_evento_estatus_index');
            $table->dropConstrainedForeignId('evento_id');
        });

        Schema::table('asientos_evento', function (Blueprint $table) {
            $table->dropIndex('asientos_evento_zona_estado_index');
            $table->dropConstrainedForeignId('zona_evento_id');
        });

        Schema::dropIfExists('zonas_evento');

        Schema::table('eventos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('layout_id');
            $table->dropSoftDeletes();
        });

        Schema::table('asientos', function (Blueprint $table) {
            $table->dropUnique('asientos_layout_celda_unique');
            $table->dropConstrainedForeignId('layout_id');
            $table->dropColumn(['fila_idx', 'col_idx']);
        });

        Schema::table('teatros', function (Blueprint $table) {
            $table->dropConstrainedForeignId('layout_activo_id');
            $table->dropSoftDeletes();
        });

        Schema::dropIfExists('layouts_recinto');
    }
};
