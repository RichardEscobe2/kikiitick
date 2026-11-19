<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** BD-R07: `eventos.comision_fija_empresa` → `eventos.comision_por_boleto` (snapshot de la comisión de la suscripción). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eventos', fn (Blueprint $t) => $t->renameColumn('comision_fija_empresa', 'comision_por_boleto'));
    }

    public function down(): void
    {
        Schema::table('eventos', fn (Blueprint $t) => $t->renameColumn('comision_por_boleto', 'comision_fija_empresa'));
    }
};
