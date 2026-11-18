<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa final (CONTRAER) de la reestructuración física / comercial / transaccional.
 *
 * Elimina el modelo anterior, ya sustituido por completo:
 *   - zonas_teatro y boletos_evento (zonas y tarifas ahora son de cada evento: zonas_evento)
 *   - asientos.zona_teatro_id, asientos.teatro_id (la celda pertenece a un layout; layout y posición son obligatorios)
 *   - detalles_venta.boleto_evento_id y accesos.boleto_evento_id (se ligan a asientos_evento)
 *   - teatros.filas_totales / asientos_por_fila / pasillos_slots / posicion_escenario (la geometría
 *     vive en layouts_recinto; el recinto conserva solo su aforo legal)
 *   - zonas_evento.origen_zona_teatro_id (traza del backfill)
 *   - stock_disponible (iba dentro de boletos_evento; ahora se deriva de asientos_evento)
 * y endurece la integridad: todo evento tiene plano, toda venta tiene evento, y toda línea de venta
 * lleva su snapshot de zona/precio/comisión.
 *
 * IRREVERSIBLE. Una guarda aborta antes de tocar nada si detecta datos del modelo anterior que no
 * llegaron a migrarse (para nunca perder histórico financiero por accidente).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->exigirDatosMigrados();

        // 1) FKs hacia las tablas heredadas.
        Schema::table('asientos', fn (Blueprint $t) => $t->dropConstrainedForeignId('zona_teatro_id'));
        Schema::table('detalles_venta', fn (Blueprint $t) => $t->dropConstrainedForeignId('boleto_evento_id'));
        Schema::table('accesos', fn (Blueprint $t) => $t->dropConstrainedForeignId('boleto_evento_id'));

        // 2) Tablas heredadas (boletos_evento depende de zonas_teatro).
        Schema::dropIfExists('boletos_evento');
        Schema::dropIfExists('zonas_teatro');

        // 3) Columnas derivadas o duplicadas.
        Schema::table('teatros', fn (Blueprint $t) => $t->dropColumn(['filas_totales', 'asientos_por_fila', 'pasillos_slots', 'posicion_escenario']));
        Schema::table('zonas_evento', fn (Blueprint $t) => $t->dropColumn('origen_zona_teatro_id'));
        Schema::table('asientos', fn (Blueprint $t) => $t->dropConstrainedForeignId('teatro_id'));

        // 4) Integridad: lo que antes era "nullable por compatibilidad" ahora es obligatorio.
        Schema::table('asientos', function (Blueprint $t) {
            $t->unsignedBigInteger('layout_id')->nullable(false)->change();
            $t->unsignedSmallInteger('fila_idx')->nullable(false)->change();
            $t->unsignedSmallInteger('col_idx')->nullable(false)->change();
        });
        Schema::table('eventos', fn (Blueprint $t) => $t->unsignedBigInteger('layout_id')->nullable(false)->change());
        Schema::table('ventas', fn (Blueprint $t) => $t->unsignedBigInteger('evento_id')->nullable(false)->change());
        Schema::table('detalles_venta', function (Blueprint $t) {
            $t->unsignedBigInteger('evento_id')->nullable(false)->change();
            $t->string('zona_nombre', 100)->nullable(false)->change();
            $t->decimal('precio_unitario', 10, 2)->nullable(false)->change();
            $t->decimal('comision_unitaria', 10, 2)->nullable(false)->default(0)->change();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La contracción del modelo heredado es irreversible: restaura un respaldo de la base de datos.');
    }

    private function exigirDatosMigrados(): void
    {
        $problemas = [];

        if (Schema::hasTable('boletos_evento')
            && DB::table('boletos_evento')->whereNotIn('evento_id', DB::table('zonas_evento')->select('evento_id'))->exists()) {
            $problemas[] = 'hay tarifas (boletos_evento) de eventos que no tienen zonas_evento';
        }
        if (DB::table('asientos')->where(fn ($q) => $q->whereNull('layout_id')->orWhereNull('fila_idx')->orWhereNull('col_idx'))->exists()) {
            $problemas[] = 'hay celdas (asientos) sin layout o sin posición en la cuadrícula';
        }
        if (DB::table('eventos')->whereNull('layout_id')->exists()) {
            $problemas[] = 'hay eventos sin plano (layout_id)';
        }
        if (DB::table('ventas')->whereNull('evento_id')->exists()) {
            $problemas[] = 'hay ventas sin evento_id';
        }
        if (DB::table('detalles_venta')->where(fn ($q) => $q->whereNull('evento_id')->orWhereNull('zona_nombre')
            ->orWhereNull('precio_unitario')->orWhereNull('comision_unitaria'))->exists()) {
            $problemas[] = 'hay líneas de venta sin snapshot de evento/zona/precio/comisión';
        }

        if ($problemas) {
            throw new RuntimeException(
                'No se puede contraer el modelo heredado: ' . implode('; ', $problemas)
                . '. Estos datos no se migraron al modelo por evento; restaura un respaldo y completa la migración de datos antes de continuar.'
            );
        }
    }
};
