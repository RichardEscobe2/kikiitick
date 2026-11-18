<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Editor de layout por bloques: cada celda del lienzo se guarda como una fila de
 * `asientos`. Además de 'asiento' y 'pasillo' hacen falta 'escenario' y 'vacio'
 * (ninguno de los cuatro tipos distintos de 'asiento' es vendible).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->cambiarTipo(['asiento', 'pasillo', 'escenario', 'vacio']);
    }

    public function down(): void
    {
        DB::table('asientos')->whereIn('tipo', ['escenario', 'vacio'])->update(['tipo' => 'pasillo']);
        $this->cambiarTipo(['asiento', 'pasillo']);
    }

    private function cambiarTipo(array $valores): void
    {
        if (DB::getDriverName() === 'mysql') {
            $lista = "'" . implode("','", $valores) . "'";
            DB::statement("ALTER TABLE asientos MODIFY tipo ENUM($lista) NOT NULL DEFAULT 'asiento'");
            return;
        }

        Schema::table('asientos', function (Blueprint $table) use ($valores) {
            $table->enum('tipo', $valores)->default('asiento')->change();
        });
    }
};
