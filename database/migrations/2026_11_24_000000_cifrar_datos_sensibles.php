<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cifrado en reposo (OWASP A02) de datos personales y bancarios que nunca se buscan por índice:
 *  - usuarios.telefono · solicitudes_organizador.telefono_contacto · solicitudes_organizador.datos_bancarios (CLABE, banco,
 *    beneficiario) · solicitudes_organizador.datos_bancarios_pago (texto heredado).
 * El cifrado lo hacen los casts `encrypted` de los modelos (APP_KEY); aquí se amplían las columnas (el texto cifrado es más
 * largo que el dato) y se cifran los valores existentes. `down()` los descifra y restaura los tipos.
 */
return new class extends Migration
{
    public function up(): void
    {
        // SQLite no aplica longitudes ni validación JSON y su `change()` reconstruye la tabla (perdería el CHECK del enum de roles):
        // solo MySQL/MariaDB necesitan ampliar las columnas.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('usuarios', fn (Blueprint $t) => $t->text('telefono')->nullable()->change());
            Schema::table('solicitudes_organizador', function (Blueprint $t) {
                $t->text('telefono_contacto')->nullable()->change();
                $t->text('datos_bancarios')->nullable()->change();   // era JSON: un valor cifrado no es JSON válido
            });
        }

        $this->recorrer('usuarios', ['telefono'], fn ($v) => $this->cifrar($v));
        $this->recorrer('solicitudes_organizador', ['telefono_contacto', 'datos_bancarios', 'datos_bancarios_pago'], fn ($v) => $this->cifrar($v));
    }

    public function down(): void
    {
        $this->recorrer('usuarios', ['telefono'], fn ($v) => $this->descifrar($v));
        $this->recorrer('solicitudes_organizador', ['telefono_contacto', 'datos_bancarios', 'datos_bancarios_pago'], fn ($v) => $this->descifrar($v));

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('usuarios', fn (Blueprint $t) => $t->string('telefono', 10)->nullable()->change());
            Schema::table('solicitudes_organizador', function (Blueprint $t) {
                $t->string('telefono_contacto', 20)->default('')->change();
                $t->json('datos_bancarios')->nullable()->change();
            });
        }
    }

    /** @param  list<string>  $columnas */
    private function recorrer(string $tabla, array $columnas, callable $transformar): void
    {
        DB::table($tabla)->orderBy('id')->each(function ($fila) use ($tabla, $columnas, $transformar) {
            $cambios = [];
            foreach ($columnas as $c) {
                if ($fila->{$c} !== null && $fila->{$c} !== '') {
                    $cambios[$c] = $transformar($fila->{$c});
                }
            }
            if ($cambios) {
                DB::table($tabla)->where('id', $fila->id)->update($cambios);
            }
        });
    }

    private function cifrar(string $valor): string
    {
        return $this->estaCifrado($valor) ? $valor : Crypt::encryptString($valor);
    }

    private function descifrar(string $valor): string
    {
        return $this->estaCifrado($valor) ? Crypt::decryptString($valor) : $valor;
    }

    private function estaCifrado(string $valor): bool
    {
        try {
            Crypt::decryptString($valor);

            return true;
        } catch (Throwable) {
            return false;
        }
    }
};
