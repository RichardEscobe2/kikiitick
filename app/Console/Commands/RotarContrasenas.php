<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditoriaService;
use App\Support\ClaveDeSiembra;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Cambia en bloque las contraseñas de las cuentas indicadas y cierra TODAS las sesiones y tokens. Las contraseñas entran
 * como JSON `{"correo": "contraseña"}` por la entrada estándar (o `--archivo`): nunca como argumento, y no se imprimen.
 *
 *   php artisan kikiitick:rotar-contrasenas --confirmar < claves.json
 */
class RotarContrasenas extends Command
{
    protected $signature = 'kikiitick:rotar-contrasenas {--archivo= : JSON en un archivo en vez de la entrada estándar} {--confirmar : Aplica los cambios (sin esta opción solo valida)}';

    protected $description = 'Rota las contraseñas de las cuentas indicadas (todas o ninguna) y cierra todas las sesiones.';

    public function handle(AuditoriaService $auditoria): int
    {
        try {
            $claves = $this->leer();
            $usuarios = $this->validar($claves);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $this->option('confirmar')) {
            $this->info(count($claves).' contraseña(s) válidas. Nada se cambió: repite con --confirmar.');

            return self::SUCCESS;
        }

        $cerradas = DB::transaction(function () use ($claves, $usuarios) {
            foreach ($usuarios as $correo => $usuario) {
                // También se anulan los códigos de activación o recuperación pendientes.
                $usuario->forceFill(['contrasena' => Hash::make($claves[$correo]), 'codigo_verificacion' => null, 'codigo_expira_en' => null]);
                if (Schema::hasColumn('usuarios', 'remember_token')) {
                    $usuario->remember_token = null;
                }
                $usuario->save();
            }
            $sesiones = Schema::hasTable('sessions') ? DB::table('sessions')->delete() : 0;
            $tokens = Schema::hasTable('personal_access_tokens') ? DB::table('personal_access_tokens')->delete() : 0;

            return [$sesiones, $tokens];
        });

        $auditoria->registrar('AUDITORIA_SEGURIDAD', 'Rotación de contraseñas por consola', [
            'usuarios' => array_values(array_map(fn (User $u) => $u->id, $usuarios)), 'sesiones_cerradas' => $cerradas[0], 'tokens_revocados' => $cerradas[1],
        ], 'WARN');

        $this->info(count($usuarios)." contraseña(s) cambiadas · sesiones cerradas: {$cerradas[0]} · tokens revocados: {$cerradas[1]}.");

        return self::SUCCESS;
    }

    /** @return array<string,string> */
    private function leer(): array
    {
        $origen = $this->option('archivo') ?: 'php://stdin';
        $datos = json_decode((string) @file_get_contents($origen), true);
        if (! is_array($datos) || $datos === [] || array_is_list($datos)) {
            throw new RuntimeException('Se esperaba un objeto JSON {"correo": "contraseña"} con al menos una cuenta.');
        }

        return $datos;
    }

    /**
     * Todo o nada: cualquier cuenta inexistente, contraseña débil o repetida detiene la rotación completa.
     *
     * @param  array<string,mixed>  $claves
     * @return array<string,User>
     */
    private function validar(array $claves): array
    {
        $usuarios = [];
        foreach ($claves as $correo => $clave) {
            $usuario = User::withTrashed()->where('correo', $correo)->first();
            if (! $usuario) {
                throw new RuntimeException('Una de las cuentas no existe (posición '.(count($usuarios) + 1).').');
            }
            ClaveDeSiembra::exigirFuerte(is_string($clave) ? $clave : '', "La contraseña del usuario #{$usuario->id}");
            if (Hash::check($clave, (string) $usuario->contrasena)) {
                throw new RuntimeException("La contraseña del usuario #{$usuario->id} es la que ya tiene.");
            }
            $usuarios[$correo] = $usuario;
        }
        if (count(array_unique($claves)) !== count($claves)) {
            throw new RuntimeException('Hay contraseñas repetidas: cada cuenta necesita la suya.');
        }

        return $usuarios;
    }
}
