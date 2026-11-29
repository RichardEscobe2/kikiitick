<?php

use App\Support\Telefono;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teléfono en E.164 (cifrado, con huella para buscarlo), cuenta de Telegram vinculada y solicitudes de verificación.
 * `telegram_chat_id` pasa a texto indexado: solo identifica una conversación y no sirve sin el token del bot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->string('telefono_hash', 64)->nullable();
            $table->string('telegram_username', 64)->nullable();
        });

        foreach (DB::table('usuarios')->where(fn ($q) => $q->whereNotNull('telefono')->orWhereNotNull('telegram_chat_id'))->get(['id', 'telefono', 'telegram_chat_id']) as $u) {
            $cambios = [];
            if ($u->telefono !== null) {
                $claro = $this->descifrar($u->telefono);
                $numero = Telefono::normalizar($claro) ?? $claro;
                $cambios = ['telefono' => Crypt::encryptString($numero), 'telefono_hash' => Telefono::huella($numero)];
            }
            if ($u->telegram_chat_id !== null) {
                $cambios['telegram_chat_id'] = $this->descifrar($u->telegram_chat_id);
            }
            DB::table('usuarios')->where('id', $u->id)->update($cambios);
        }

        // SQLite no limita longitudes y su `change()` reconstruiría la tabla (perdería el CHECK del enum de roles).
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('usuarios', fn (Blueprint $t) => $t->string('telegram_chat_id', 32)->nullable()->change());
        }
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->index('telefono_hash', 'usuarios_telefono_hash_idx');
            $table->index('telegram_chat_id', 'usuarios_telegram_chat_idx');
        });

        Schema::create('telefono_verificaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->text('telefono_pendiente');          // cifrado
            $table->char('token_hash', 64)->unique();    // SHA-256 del token del enlace
            $table->char('codigo_otp_hash', 64)->index(); // HMAC del código de 6 dígitos
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->string('chat_id', 32)->nullable()->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telefono_verificaciones');

        Schema::table('usuarios', function (Blueprint $table): void {
            $table->dropIndex('usuarios_telefono_hash_idx');
            $table->dropIndex('usuarios_telegram_chat_idx');
        });
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('usuarios', fn (Blueprint $t) => $t->text('telegram_chat_id')->nullable()->change());
        }
        foreach (DB::table('usuarios')->whereNotNull('telegram_chat_id')->get(['id', 'telegram_chat_id']) as $u) {
            DB::table('usuarios')->where('id', $u->id)->update(['telegram_chat_id' => Crypt::encryptString($u->telegram_chat_id)]);
        }
        Schema::table('usuarios', fn (Blueprint $t) => $t->dropColumn(['telefono_hash', 'telegram_username']));
    }

    private function descifrar(string $valor): string
    {
        try {
            return Crypt::decryptString($valor);
        } catch (Throwable) {
            return $valor;
        }
    }
};
