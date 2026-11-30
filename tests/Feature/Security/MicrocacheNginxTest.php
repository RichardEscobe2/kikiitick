<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

/** Ola 3 · la microcaché de Nginx solo cubre lecturas públicas y nunca comparte cookies ni respuestas con error. */
class MicrocacheNginxTest extends TestCase
{
    private function config(string $archivo): string
    {
        return (string) file_get_contents(base_path("docker/nginx/kikiitick/{$archivo}"));
    }

    public function test_solo_las_tres_lecturas_publicas_usan_la_microcache(): void
    {
        preg_match_all('/location ([^{]+)\{([^}]*microcache\.conf[^}]*)\}/', $this->config('sitio.conf'), $bloques, PREG_SET_ORDER);

        $this->assertSame(['~ ^/api/eventos/[0-9]+/mapa$', '~ ^/api/eventos(/[0-9]+)?$'], array_map(fn ($b) => trim($b[1]), $bloques));
        foreach ($bloques as $b) {
            $this->assertStringContainsString('limit_req zone=api_por_ip', $b[2]);   // la caché no quita el límite por IP
            $this->assertMatchesRegularExpression('/fastcgi_cache_valid 200 [1-3]s;/', $b[2]);   // solo 200, segundos
        }
    }

    public function test_la_respuesta_compartida_no_lleva_cookies_ni_contadores_personales(): void
    {
        $c = $this->config('microcache.conf');

        foreach (['Set-Cookie', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'] as $cabecera) {
            $this->assertStringContainsString("fastcgi_hide_header {$cabecera};", $c);
        }
        $this->assertStringContainsString('$host', $c);   // un nombre ajeno no comparte la entrada
        $this->assertStringNotContainsString('POST', preg_replace('/^#.*$/m', '', $c));
    }

    /** Defensa en profundidad (2026-11-30): una petición con cookie o autorización nunca lee ni llena la caché compartida. */
    public function test_una_peticion_con_cookie_o_autorizacion_nunca_usa_la_cache_compartida(): void
    {
        $c = $this->config('microcache.conf');

        $this->assertStringContainsString('fastcgi_cache_bypass $http_cookie $http_authorization;', $c);
        $this->assertStringContainsString('fastcgi_no_cache $http_cookie $http_authorization;', $c);
    }

    /** Si una ruta pública empezara a depender de quién pregunta, cachearla filtraría datos: se vigila aquí. */
    public function test_las_rutas_cacheadas_no_exigen_sesion(): void
    {
        foreach (app('router')->getRoutes() as $ruta) {
            if (preg_match('#^api/eventos(/\{id\}(/mapa)?)?$#', $ruta->uri())) {
                $this->assertNotContains('auth:sanctum', $ruta->gatherMiddleware(), $ruta->uri());
            }
        }
        foreach (['EventoPublicoController', 'EventoController'] as $c) {
            $codigo = (string) file_get_contents(app_path("Http/Controllers/{$c}.php"));
            $mapa = $c === 'EventoController' ? substr($codigo, (int) strpos($codigo, 'function getMapaEvento')) : $codigo;
            $this->assertDoesNotMatchRegularExpression('/->user\(\)|Auth::|auth\(\)/', $mapa, $c);
        }
    }
}
