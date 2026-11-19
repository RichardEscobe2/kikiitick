<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Rol `acceso` (personal de puerta), separado de `vendedor` (taquilla). Mismo patrón dual MySQL/SQLite de M5. */
    public function up(): void
    {
        $this->definirRoles(['admin', 'organizador', 'cliente', 'vendedor', 'acceso']);
    }

    public function down(): void
    {
        // Quien tuviera `acceso` vuelve a `cliente` para que el enum reducido no falle.
        DB::table('usuarios')->where('rol', 'acceso')->update(['rol' => 'cliente']);
        $this->definirRoles(['admin', 'organizador', 'cliente', 'vendedor']);
    }

    /** @param array<int,string> $roles */
    private function definirRoles(array $roles): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('usuarios', function (Blueprint $table) use ($roles) {
                $table->enum('rol', $roles)->default('cliente')->change();
            });
        } else {
            $lista = "'" . implode("','", $roles) . "'";
            DB::statement("ALTER TABLE usuarios MODIFY rol ENUM({$lista}) NOT NULL DEFAULT 'cliente'");
        }
    }
};
