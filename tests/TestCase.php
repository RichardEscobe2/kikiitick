<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends BaseTestCase
{
    /** Deja vigente un código de seguridad conocido, como si se hubiera enviado. */
    protected function codigoVigente(User $u, string $codigo = '135790', string $proposito = 'contrasena'): string
    {
        Cache::put("otp:{$proposito}:{$u->id}", ['hash' => Hash::make($codigo), 'intentos' => 0, 'expira' => now()->addMinutes(10)->timestamp], now()->addMinutes(10));

        return $codigo;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // La suite no necesita los assets compilados (los comprueban Vitest, el build y los E2E).
        $this->withoutVite();

        // Aislamiento: los tests NUNCA escriben en la bitácora de auditoría real
        // (storage/logs/auditoria-*.log), que el visor de admin lee (tope de 500 entradas) y que
        // además es el registro verdadero del sistema. Van a storage/logs/testing/.
        config(['logging.channels.auditoria.path' => storage_path('logs/testing/auditoria.log')]);
    }

    /** Archivo diario de auditoría que usan los tests (ver setUp). */
    protected function archivoAuditoriaDeHoy(): string
    {
        return storage_path('logs/testing/auditoria-'.now()->format('Y-m-d').'.log');
    }
}
