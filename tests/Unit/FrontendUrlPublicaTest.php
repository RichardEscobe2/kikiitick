<?php

namespace Tests\Unit;

use App\Support\FrontendUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Mercado Pago solo acepta auto_return / notification_url con https:// y un dominio real. */
class FrontendUrlPublicaTest extends TestCase
{
    public static function urls(): array
    {
        return [
            'dominio https' => ['https://kikiitick.com', true],
            'subdominio https con ruta' => ['https://app.kikiitick.com/api/pagos/webhook', true],
            'EC2 por IP http' => ['http://3.23.60.142', false],
            'IP con https' => ['https://3.23.60.142', false],
            'IPv6' => ['https://[::1]', false],
            'dominio con http' => ['http://kikiitick.com', false],
            'localhost http' => ['http://localhost:8000', false],
            'localhost https' => ['https://localhost', false],
            'loopback' => ['https://127.0.0.1:8080', false],
            'host sin punto' => ['https://backend', false],
            'dominio interno' => ['https://api.local', false],
            'vacía' => ['', false],
        ];
    }

    #[DataProvider('urls')]
    public function test_regla_de_url_publica_https(string $url, bool $esperado): void
    {
        $this->assertSame($esperado, FrontendUrl::esPublicaHttps($url));
    }
}
