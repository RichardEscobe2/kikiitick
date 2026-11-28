<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RN-28: la aceptación de la cotización guarda la firma como documento `firma_digital`, valor que el ENUM original no
 * admitía (MariaDB: «Data truncated for column 'tipo'» → 500 al aceptar). Solo amplía la lista; no toca datos.
 */
return new class extends Migration
{
    private const ANTERIORES = ['constancia_fiscal', 'identificacion_oficial', 'acta_constitutiva', 'contrato', 'comprobante_pago'];

    public function up(): void
    {
        $this->cambiarTipo([...self::ANTERIORES, 'firma_digital']);
    }

    public function down(): void
    {
        // La firma es evidencia legal de la aceptación: no se borra para poder deshacer la migración.
        if (DB::table('solicitud_documentos')->where('tipo', 'firma_digital')->exists()) {
            throw new RuntimeException('Hay firmas digitales guardadas: no se puede quitar «firma_digital» sin perder evidencia.');
        }

        $this->cambiarTipo(self::ANTERIORES);
    }

    /** @param  list<string>  $valores */
    private function cambiarTipo(array $valores): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $lista = "'".implode("','", $valores)."'";
            DB::statement("ALTER TABLE solicitud_documentos MODIFY tipo ENUM($lista) NOT NULL");

            return;
        }

        Schema::table('solicitud_documentos', function (Blueprint $table) use ($valores) {
            $table->enum('tipo', $valores)->change();
        });
    }
};
