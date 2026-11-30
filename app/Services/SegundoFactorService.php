<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Rol;
use App\Exceptions\CodigoSeguridadException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Segundo paso del inicio de sesión para las cuentas con más poder (administrador y organizador). La contraseña correcta
 * solo entrega un «desafío» de un solo uso; la sesión nace al confirmar el código. El desafío muere si la contraseña cambia.
 */
class SegundoFactorService
{
    public const PROPOSITO = 'sesion';

    public function __construct(private readonly OtpService $otp) {}

    public function exige(User $u): bool
    {
        if (! in_array($u->rol, [Rol::Admin->value, Rol::Organizador->value], true)) {
            return false;
        }

        return match (config('kikitick.segundo_factor')) {
            'obligatorio' => true,
            'desactivado' => false,
            default => app()->isProduction(),
        };
    }

    /**
     * Envía el código (si hace menos de un minuto que salió uno, sigue valiendo ese) y devuelve el desafío.
     *
     * @return array{desafio:string, canales:list<string>}
     *
     * @throws CodigoSeguridadException si no hay forma de entregar el código
     */
    public function iniciar(User $u): array
    {
        $canales = [];
        try {
            $canales = $this->otp->enviar($u, self::PROPOSITO);
        } catch (CodigoSeguridadException $e) {
            if ($e->codigo !== 'otp_en_espera') {
                throw $e;
            }
        }

        $desafio = Str::random(64);
        Cache::put($this->clave($desafio), ['usuario' => $u->id, 'huella' => $this->huella($u)], now()->addMinutes(OtpService::MINUTOS));

        return ['desafio' => $desafio, 'canales' => $canales];
    }

    public function usuarioDe(string $desafio): ?User
    {
        $dato = Cache::get($this->clave($desafio));
        $u = $dato ? User::find($dato['usuario']) : null;

        return $u && hash_equals($dato['huella'], $this->huella($u)) ? $u : null;
    }

    /** Confirma el código y consume el desafío. */
    public function confirmar(User $u, string $desafio, string $codigo): void
    {
        $this->otp->exigir($u, self::PROPOSITO, $codigo);
        Cache::forget($this->clave($desafio));
        $this->otp->liberarEspera($u, self::PROPOSITO);
    }

    private function clave(string $desafio): string
    {
        return '2fa:'.hash('sha256', $desafio);
    }

    private function huella(User $u): string
    {
        return hash('sha256', (string) $u->contrasena);
    }
}
