<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La verificación del teléfono termina con un código de 6 dígitos que el bot envía a Telegram. Las solicitudes son
 * efímeras (10 minutos): la tabla se vuelve a crear. `telegram_telefono_hash` recuerda qué número demostró, con su
 * contacto, la conversación vinculada: solo a ese número se le envía el código sin volver a pedir el contacto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', fn (Blueprint $t) => $t->string('telegram_telefono_hash', 64)->nullable());
        DB::table('usuarios')->whereNotNull('telegram_chat_id')->whereNotNull('telefono_verificado_at')
            ->update(['telegram_telefono_hash' => DB::raw('telefono_hash')]);

        Schema::dropIfExists('telefono_verificaciones');
        Schema::create('telefono_verificaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->text('telefono_pendiente');                    // cifrado
            $table->char('token_hash', 64)->unique();              // SHA-256 del token del enlace
            $table->string('chat_id', 32)->nullable()->index();
            $table->string('telegram_username', 64)->nullable();
            $table->timestamp('contacto_confirmado_at')->nullable(); // el contacto propio coincidió
            $table->unsignedTinyInteger('contacto_intentos')->default(0);
            $table->string('codigo_hash')->nullable();             // Hash::make del código de 6 dígitos
            $table->unsignedTinyInteger('intentos')->default(0);   // códigos equivocados
            $table->timestamp('codigo_enviado_at')->nullable();
            $table->timestamp('codigo_expira_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telefono_verificaciones');
        Schema::create('telefono_verificaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->text('telefono_pendiente');
            $table->char('token_hash', 64)->unique();
            $table->char('codigo_otp_hash', 64)->index();
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->string('chat_id', 32)->nullable()->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
        Schema::table('usuarios', fn (Blueprint $t) => $t->dropColumn('telegram_telefono_hash'));
    }
};
