<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Aislamiento: los tests NUNCA escriben en la bitácora de auditoría real
        // (storage/logs/auditoria-*.log), que el visor de admin lee (tope de 500 entradas) y que
        // además es el registro verdadero del sistema. Van a storage/logs/testing/.
        config(['logging.channels.auditoria.path' => storage_path('logs/testing/auditoria.log')]);
    }

    /** Archivo diario de auditoría que usan los tests (ver setUp). */
    protected function archivoAuditoriaDeHoy(): string
    {
        return storage_path('logs/testing/auditoria-' . now()->format('Y-m-d') . '.log');
    }
}
