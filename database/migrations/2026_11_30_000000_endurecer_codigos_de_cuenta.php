<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Los códigos de cuenta pasan a guardarse con hash, con propósito y con contador de intentos. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->string('codigo_proposito', 15)->nullable();
            $table->unsignedTinyInteger('codigo_intentos')->default(0);
        });

        // SQLite no limita la longitud de un varchar; en MariaDB el hash no cabe en 6 caracteres.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('usuarios', function (Blueprint $table): void {
                $table->string('codigo_verificacion', 255)->nullable()->change();
            });
        }

        // Los códigos en texto plano que hubiera dejan de servir: hay que pedir uno nuevo.
        DB::table('usuarios')->update(['codigo_verificacion' => null, 'codigo_expira_en' => null]);
    }

    public function down(): void
    {
        DB::table('usuarios')->update(['codigo_verificacion' => null, 'codigo_expira_en' => null]);

        Schema::table('usuarios', function (Blueprint $table): void {
            $table->dropColumn(['codigo_proposito', 'codigo_intentos']);
        });
    }
};
