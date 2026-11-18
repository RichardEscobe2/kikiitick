<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etapa 2: con layouts versionados un recinto tiene varias versiones de plano a la vez, así
 * que la unicidad (fila, numero) deja de ser por recinto y pasa a ser por layout. Si no, la
 * versión 2 chocaría con las mismas filas/números de la versión 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asientos', function (Blueprint $table) {
            $table->dropUnique('asientos_teatro_fila_numero_unique');
            $table->unique(['layout_id', 'fila', 'numero'], 'asientos_layout_fila_numero_unique');
        });
    }

    public function down(): void
    {
        Schema::table('asientos', function (Blueprint $table) {
            $table->dropUnique('asientos_layout_fila_numero_unique');
            $table->unique(['teatro_id', 'fila', 'numero'], 'asientos_teatro_fila_numero_unique');
        });
    }
};
