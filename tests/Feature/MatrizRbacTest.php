<?php

namespace Tests\Feature;

use App\Models\Taquilla;
use App\Models\Teatro;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Matriz de permisos (T5.5): cada GRUPO de rutas de la API × los cinco roles + invitado.
 *
 * Se usa un id inexistente: lo que se verifica es la FRONTERA de autorización (401 sin sesión, 403 por rol), no la lógica
 * de negocio. Un rol permitido debe pasar la frontera (cualquier respuesta distinta de 401/403: 404, 422, 200…).
 * La matriz es la fuente de verdad del RBAC; si cambia una ruta o un rol, cambia aquí a propósito.
 */
class MatrizRbacTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['cliente', 'organizador', 'vendedor', 'acceso', 'admin'];

    private function actor(string $rol): User
    {
        return match ($rol) {
            'organizador' => User::factory()->organizador()->conSuscripcion()->create(),
            // El cajero y el personal de puerta existen siempre bajo un organizador; el cajero, además, con taquilla activa (R-02).
            'vendedor' => $this->cajeroConTaquilla(),
            'acceso' => User::factory()->acceso()->create(['organizador_padre_id' => User::factory()->organizador()->create()->id]),
            'admin' => User::factory()->admin()->create(),
            default => User::factory()->create(),
        };
    }

    private function cajeroConTaquilla(): User
    {
        $dueno = User::factory()->organizador()->create();
        $teatro = Teatro::create(['usuario_id' => $dueno->id, 'nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_total' => 10]);
        $taquilla = Taquilla::create(['teatro_id' => $teatro->id, 'nombre' => 'Caja 1', 'activa' => true]);

        return User::factory()->vendedor()->create(['organizador_padre_id' => $dueno->id, 'taquilla_id' => $taquilla->id]);
    }

    /**
     * @return array<string, array{0:string,1:string,2:array<int,string>,3:array<string,mixed>}> grupo => [método, uri, roles permitidos, cuerpo]
     */
    public static function grupos(): array
    {
        $todos = self::ROLES;
        $staff = ['organizador', 'admin'];
        $pos = ['vendedor', 'organizador', 'admin'];

        return [
            // Administración: solo admin.
            'admin: usuarios' => ['GET', '/api/admin/usuarios', ['admin'], []],
            'admin: resumen de usuarios' => ['GET', '/api/admin/usuarios/resumen', ['admin'], []],
            'admin: cambiar rol' => ['PUT', '/api/admin/usuarios/999999/rol', ['admin'], ['rol' => 'cliente']],
            'admin: eliminar usuario' => ['DELETE', '/api/admin/usuarios/999999', ['admin'], []],
            'admin: solicitudes' => ['GET', '/api/admin/solicitudes-organizador', ['admin'], []],
            'admin: expediente' => ['GET', '/api/admin/solicitudes-organizador/999999', ['admin'], []],
            'admin: cotizar' => ['PUT', '/api/admin/solicitudes-organizador/999999/cotizar', ['admin'], []],
            'admin: confirmar pago' => ['PUT', '/api/admin/solicitudes-organizador/999999/confirmar-pago', ['admin'], []],
            'admin: aprobar' => ['PUT', '/api/admin/solicitudes-organizador/999999/aprobar', ['admin'], []],
            'admin: rechazar' => ['PUT', '/api/admin/solicitudes-organizador/999999/rechazar', ['admin'], []],
            'admin: verificar documento' => ['PUT', '/api/admin/solicitud-documentos/999999/verificar', ['admin'], []],
            'admin: cambios de expediente' => ['GET', '/api/admin/cambios-expediente', ['admin'], []],
            'admin: resolver cambio de expediente' => ['PUT', '/api/admin/cambios-expediente/999999', ['admin'], []],
            'admin: auditoría' => ['GET', '/api/admin/auditoria', ['admin'], []],
            'admin: auditoría CSV' => ['GET', '/api/admin/auditoria/export', ['admin'], []],

            // Organizador (y admin): recintos, planos, eventos, taquillas, personal, dashboard, suscripción.
            'org: suscripción' => ['GET', '/api/suscripcion', $staff, []],
            'org: recintos' => ['GET', '/api/organizador/teatros', $staff, []],
            'org: planos de un recinto' => ['GET', '/api/organizador/teatros/999999/layouts', $staff, []],
            'org: clonar plano' => ['POST', '/api/organizador/layouts/999999/clonar', $staff, []],
            'org: eventos' => ['GET', '/api/organizador/eventos', $staff, []],
            'org: checklist de evento' => ['GET', '/api/organizador/eventos/999999/checklist', $staff, []],
            'org: publicar evento' => ['POST', '/api/organizador/eventos/999999/publicar', $staff, []],
            'org: zonas de evento' => ['POST', '/api/organizador/eventos/999999/zonas', $staff, []],
            'org: zona de evento' => ['PUT', '/api/organizador/zonas-evento/999999', $staff, []],
            'org: dashboard' => ['GET', '/api/organizador/dashboard', $staff, []],
            'org: ventas de evento' => ['GET', '/api/organizador/eventos/999999/dashboard', $staff, []],
            'org: taquillas' => ['GET', '/api/organizador/taquillas', $staff, []],
            'org: cajeros' => ['GET', '/api/organizador/cajeros', $staff, []],
            'org: cortes de caja' => ['GET', '/api/organizador/cortes-taquilla', ['organizador'], []],   // RN-29: el efectivo es del recinto; el admin queda fuera
            'org: personal de acceso' => ['GET', '/api/organizador/personal-acceso', $staff, []],

            // Punto de venta: cajero, organizador y admin (R-02: el personal de puerta NO vende).
            'pos: contexto' => ['GET', '/api/pos/contexto', $pos, []],
            'pos: mis ventas de hoy' => ['GET', '/api/pos/mis-ventas-hoy', ['vendedor'], []],
            'pos: venta de mostrador' => ['POST', '/api/boletos/comprar-pos', $pos, []],

            // Puerta (R-02): acceso, organizador y admin; el cajero NO valida. El rechazo llega en el cuerpo con 403.
            'puerta: validar boleto' => ['POST', '/api/accesos/validar', ['acceso', 'organizador', 'admin'], ['codigo' => 'NO-EXISTE']],

            // Cualquier usuario con sesión.
            'sesión: usuario actual' => ['GET', '/api/user', $todos, []],
            'sesión: perfil' => ['PATCH', '/api/user/perfil', $todos, []],
            'sesión: datos fiscales' => ['GET', '/api/perfil/datos-fiscales', $todos, []],
            'sesión: mis boletos' => ['GET', '/api/mis-boletos', $todos, []],
            'sesión: reservar' => ['POST', '/api/boletos/reservar', $todos, []],
            'sesión: comprar' => ['POST', '/api/boletos/comprar', $todos, []],
            'sesión: detalle de orden' => ['GET', '/api/ventas/999999', $todos, []],
            'sesión: mis solicitudes' => ['GET', '/api/solicitudes-organizador', $todos, []],
            'sesión: detalle de solicitud' => ['GET', '/api/solicitudes-organizador/999999', $todos, []],
            'sesión: aceptar cotización' => ['POST', '/api/solicitudes-organizador/999999/aceptar-cotizacion', $todos, []],
            'sesión: reportar pago' => ['POST', '/api/solicitudes-organizador/999999/reportar-pago', $todos, []],
        ];
    }

    /** Rutas públicas: responden sin sesión y con cualquier rol. */
    public static function publicas(): array
    {
        return [
            'catálogos' => ['GET', '/api/catalogos'],
            'cartelera' => ['GET', '/api/eventos'],
            'mapa del evento' => ['GET', '/api/eventos/999999/mapa'],
        ];
    }

    #[DataProvider('grupos')]
    public function test_cada_grupo_de_rutas_respeta_su_matriz_de_roles(string $metodo, string $uri, array $permitidos, array $cuerpo): void
    {
        // Invitado: toda ruta de esta matriz exige sesión.
        $this->json($metodo, $uri, $cuerpo)->assertUnauthorized();

        foreach (self::ROLES as $rol) {
            $res = $this->actingAs($this->actor($rol))->json($metodo, $uri, $cuerpo);
            $esperaPasar = in_array($rol, $permitidos, true);

            if ($esperaPasar) {
                $this->assertNotContains($res->getStatusCode(), [401, 403], "{$rol} debería pasar la frontera de {$metodo} {$uri} (recibió {$res->getStatusCode()})");
            } else {
                $this->assertSame(403, $res->getStatusCode(), "{$rol} debería recibir 403 en {$metodo} {$uri} (recibió {$res->getStatusCode()})");
            }
        }
    }

    #[DataProvider('publicas')]
    public function test_las_rutas_publicas_responden_a_invitados_y_a_todos_los_roles(string $metodo, string $uri): void
    {
        $this->json($metodo, $uri)->assertStatus($uri === '/api/eventos/999999/mapa' ? 404 : 200);
        foreach (self::ROLES as $rol) {
            $this->assertNotContains($this->actingAs($this->actor($rol))->json($metodo, $uri)->getStatusCode(), [401, 403]);
        }
    }

    public function test_un_organizador_pendiente_o_rechazado_no_gestiona_recintos(): void
    {
        foreach (['pendiente', 'rechazado'] as $estatus) {
            $org = User::factory()->organizador()->estatusOrganizador($estatus)->create();
            $this->actingAs($org)->getJson('/api/organizador/eventos')->assertStatus(403);
        }
    }

    public function test_el_cajero_no_valida_y_el_personal_de_puerta_no_vende(): void
    {
        $this->actingAs($this->actor('vendedor'))->postJson('/api/accesos/validar', ['codigo' => 'X'])->assertForbidden();
        $this->actingAs($this->actor('acceso'))->getJson('/api/pos/contexto')->assertForbidden();
        $this->actingAs($this->actor('acceso'))->postJson('/api/boletos/comprar-pos', [])->assertForbidden();
    }

    public function test_cubre_todos_los_grupos_de_rutas_con_rol_de_la_api(): void
    {
        $cubiertas = collect(self::grupos())->map(fn ($g) => $g[0].' '.preg_replace('#/999999#', '/{id}', $g[1]))->all();
        $faltan = [];
        foreach (app('router')->getRoutes() as $ruta) {
            $uri = '/'.$ruta->uri();
            $conRol = collect($ruta->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'rol:'));
            if (! str_starts_with($uri, '/api/') || ! $conRol) {
                continue;
            }
            $m = $ruta->methods()[0];
            $clave = $m.' '.preg_replace('#\{[^}]+\}#', '{id}', $uri);
            if (! in_array($clave, $cubiertas, true)) {
                $faltan[] = $clave;
            }
        }
        // Las rutas hermanas de un mismo grupo (p. ej. PUT/DELETE del mismo recurso) comparten el middleware del grupo: se
        // exige al menos una representante por prefijo para que un grupo nuevo no quede sin matriz.
        $prefijos = collect(self::grupos())->map(fn ($g) => implode('/', array_slice(explode('/', $g[1]), 0, 4)))->unique()->all();
        foreach ($faltan as $f) {
            $this->assertContains(implode('/', array_slice(explode('/', explode(' ', $f)[1]), 0, 4)), $prefijos, "Grupo sin cobertura en la matriz: {$f}");
        }
    }
}
