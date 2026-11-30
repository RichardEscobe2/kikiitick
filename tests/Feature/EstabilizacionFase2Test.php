<?php

namespace Tests\Feature;

use App\Enums\TipoDocumento;
use App\Models\AuditoriaEvento;
use App\Models\Evento;
use App\Models\SolicitudDocumento;
use App\Models\Suscripcion;
use App\Models\Teatro;
use App\Models\User;
use App\Services\AuditoriaService;
use App\Services\LayoutRecintoService;
use App\Services\SolicitudDocumentoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/** Casos borde encontrados en la auditoría de estabilización de las Fases 0 a 3. */
class EstabilizacionFase2Test extends TestCase
{
    use CreaSolicitudesSaaS, RefreshDatabase;

    // ───────── Arquitectura: ninguna ruta de /api queda sin protección explícita ─────────

    private function rutasApi(): array
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/'))->values()->all();
    }

    /** Públicas a propósito (registro, login, OTP, catálogo público, webhook firmado, descarga firmada). */
    private const PUBLICAS = [
        'api/enviar-codigo', 'api/forgot-password', 'api/registro', 'api/login', 'api/registro-organizador', 'api/verificar-codigo',
        'api/reset-password', 'api/eventos', 'api/eventos/{id}', 'api/eventos/{id}/mapa', 'api/pagos/webhook', 'api/catalogos',
        'api/documentos-solicitud/{documento}/descargar',
        // Enlace firmado de corta vida y webhook del bot autenticado por cabecera secreta.
        'api/cambios-expediente/{cambio}/descargar', 'api/telegram/webhook',
        // Segundo paso del inicio de sesión: exigen el desafío de un solo uso que entrega la contraseña correcta.
        'api/login/segundo-factor', 'api/login/reenviar-codigo',
    ];

    /** Solo `auth:sanctum`: cada una autoriza dentro del controlador por propiedad o rol (revisadas una por una). */
    private const SOLO_AUTENTICADAS = [
        'api/user', 'api/logout', 'api/solicitudes-organizador/{id}/comentarios', 'api/notificaciones', 'api/notificaciones/leer-todas', 'api/notificaciones/{id}/leida', 'api/boletos/reserva-activa', 'api/solicitudes-organizador/vigente', 'api/solicitudes-organizador/datos-fiscales-vigentes', 'api/user/perfil', 'api/user/contrasena', 'api/perfil/datos-fiscales', 'api/mis-boletos',
        'api/ventas/{id}', 'api/ventas/{id}/simular-pago', 'api/boletos/reservar', 'api/boletos/comprar',
        'api/accesos/validar', 'api/solicitud-organizador', 'api/solicitudes-organizador', 'api/solicitudes-organizador/{id}',
        'api/solicitudes-organizador/{id}/aceptar-cotizacion', 'api/solicitudes-organizador/{id}/declinar-cotizacion',
        'api/solicitudes-organizador/{id}/reportar-pago', 'api/solicitudes-organizador/{id}/documentos',
        'api/solicitudes-organizador/{id}/documentos/{documento}/enlace',
        // Solo operan sobre la cuenta autenticada (expediente propio); los PDF verifican dueño o admin.
        'api/perfil/seguridad', 'api/perfil/codigo', 'api/perfil/telefono/iniciar-verificacion', 'api/perfil/telefono/estado', 'api/perfil/telefono/confirmar-codigo', 'api/perfil/telefono/reenviar-codigo', 'api/perfil/telefono',
        'api/perfil/expediente', 'api/perfil/expediente/documento', 'api/perfil/expediente/fiscales',
        'api/ventas/{id}/boletos.pdf', 'api/ventas/{id}/prefactura.pdf',
    ];

    public function test_toda_ruta_de_la_api_es_publica_a_proposito_o_exige_sesion(): void
    {
        foreach ($this->rutasApi() as $r) {
            $mw = $r->gatherMiddleware();
            $publica = in_array($r->uri(), self::PUBLICAS, true);
            $conSesion = (bool) array_filter($mw, fn ($m) => is_string($m) && str_starts_with($m, 'auth:'));
            $this->assertTrue($publica || $conSesion, "{$r->uri()} no es pública a propósito y no exige sesión");
        }
    }

    public function test_las_rutas_de_admin_y_organizador_declaran_su_rol(): void
    {
        foreach ($this->rutasApi() as $r) {
            $mw = $r->gatherMiddleware();
            if (str_starts_with($r->uri(), 'api/admin/')) {
                $this->assertContains('rol:admin', $mw, $r->uri());
            }
            if (str_starts_with($r->uri(), 'api/organizador/')) {
                $this->assertContains('rol:organizador,admin', $mw, $r->uri());
            }
        }
    }

    public function test_las_rutas_con_solo_sesion_son_exactamente_las_revisadas(): void
    {
        $soloSesion = collect($this->rutasApi())->filter(function ($r) {
            $mw = $r->gatherMiddleware();

            return ! in_array($r->uri(), self::PUBLICAS, true)
                && ! array_filter($mw, fn ($m) => is_string($m) && str_starts_with($m, 'rol:'));
        })->map(fn ($r) => $r->uri())->unique()->sort()->values()->all();

        $esperadas = collect(self::SOLO_AUTENTICADAS)->sort()->values()->all();
        $this->assertSame($esperadas, $soloSesion, 'Una ruta nueva con solo `auth:sanctum` debe revisarse (Policy, propiedad o rol) y añadirse a la lista.');
    }

    public function test_los_verbos_sensibles_de_las_rutas_publicas_estan_limitados_por_tasa(): void
    {
        foreach ($this->rutasApi() as $r) {
            if (in_array($r->uri(), ['api/login', 'api/registro', 'api/verificar-codigo', 'api/enviar-codigo', 'api/forgot-password', 'api/reset-password', 'api/registro-organizador', 'api/login/segundo-factor', 'api/login/reenviar-codigo'], true)) {
                $this->assertTrue((bool) array_filter($r->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'throttle:')), "{$r->uri()} sin límite de intentos");
            }
        }
    }

    // ───────── AuditoriaService nunca rompe la operación que audita ─────────

    public function test_auditar_a_un_usuario_inexistente_no_lanza_y_conserva_el_dato(): void
    {
        $e = app(AuditoriaService::class)->registrar('AUDITORIA_SEGURIDAD', 'Intento', ['attempted_by' => 987654], 'WARN');

        $this->assertNotNull($e);
        $this->assertNull($e->usuario_id);
        $this->assertSame(987654, $e->contexto['attempted_by']);
    }

    public function test_un_nivel_desconocido_se_normaliza_a_info(): void
    {
        $e = app(AuditoriaService::class)->registrar('AUDITORIA_ACCESO', 'x', [], 'ERROR');
        $this->assertSame('INFO', $e->nivel);
    }

    public function test_si_la_escritura_en_bd_falla_se_registra_en_el_log_y_la_operacion_continua(): void
    {
        AuditoriaEvento::creating(fn () => throw new \RuntimeException('BD caída'));
        Log::shouldReceive('error')->once();
        Log::shouldReceive('channel')->with('auditoria')->andReturnSelf();
        Log::shouldReceive('info')->once(); // el espejo en archivo sigue funcionando

        $resultado = app(AuditoriaService::class)->registrar('AUDITORIA_VENTA_POS', 'Venta', ['venta_id' => 1]);

        $this->assertNull($resultado);
    }

    // ───────── Suscripción vencida pero con estatus todavía 'activa' (el comando corre una vez al día) ─────────

    private function recinto(User $org): Teatro
    {
        $t = Teatro::create(['usuario_id' => $org->id, 'nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_total' => 12]);
        app(LayoutRecintoService::class)->crearInicial($t, ['tipo' => 'frontal', 'filas' => 3, 'asientos_por_fila' => 4]);

        return $t->fresh();
    }

    public function test_una_suscripcion_cuya_fecha_ya_paso_no_permite_crear_eventos_aunque_su_estatus_no_se_haya_actualizado(): void
    {
        $org = User::factory()->organizador()->create();
        Suscripcion::create(['usuario_id' => $org->id, 'monto_anual' => 1, 'comision_por_boleto' => 5, 'vigente_desde' => today()->subYear()->subDay(), 'vigente_hasta' => today()->subDay(), 'estatus' => 'activa']);

        $this->actingAs($org)->postJson('/api/organizador/eventos', [
            'teatro_id' => $this->recinto($org)->id, 'titulo' => 'X', 'imagen_url' => 'https://e.com/i.jpg', 'categoria' => 'Otro',
            'fecha_hora' => now()->addDays(5)->toDateTimeString(),
        ])->assertStatus(422);
        $this->assertSame(0, Evento::count());
    }

    public function test_el_ultimo_dia_de_vigencia_todavia_permite_crear_eventos(): void
    {
        $org = User::factory()->organizador()->create();
        Suscripcion::create(['usuario_id' => $org->id, 'monto_anual' => 1, 'comision_por_boleto' => 5, 'vigente_desde' => today()->subYear(), 'vigente_hasta' => today(), 'estatus' => 'por_vencer']);

        $this->actingAs($org)->postJson('/api/organizador/eventos', [
            'teatro_id' => $this->recinto($org)->id, 'titulo' => 'X', 'imagen_url' => 'https://e.com/i.jpg', 'categoria' => 'Otro',
            'fecha_hora' => now()->addDays(5)->toDateTimeString(),
        ])->assertCreated();
    }

    public function test_get_suscripcion_muestra_la_vencida_con_su_estatus_real_en_vez_de_null(): void
    {
        $org = User::factory()->organizador()->create();
        Suscripcion::create(['usuario_id' => $org->id, 'monto_anual' => 48000, 'comision_por_boleto' => 12, 'vigente_desde' => today()->subYear()->subDay(), 'vigente_hasta' => today()->subDay(), 'estatus' => 'activa']);

        $this->actingAs($org)->getJson('/api/suscripcion')->assertOk()
            ->assertJsonPath('data.estatus', 'vencida')->assertJsonPath('data.dias_restantes', 0);
    }

    // ───────── Documentos: un fallo no deja archivos huérfanos ─────────

    public function test_si_falla_el_guardado_en_bd_se_borra_el_archivo_recien_subido(): void
    {
        Storage::fake('local');
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente);
        SolicitudDocumento::creating(fn () => throw new \RuntimeException('BD caída'));

        try {
            app(SolicitudDocumentoService::class)->guardar($s, TipoDocumento::ConstanciaFiscal, UploadedFile::fake()->createWithContent('a.pdf', str_pad("%PDF-1.4\n", 10 * 1024, ' ')), $cliente);
            $this->fail('Debió propagar la excepción');
        } catch (\RuntimeException) {
            $this->assertSame([], Storage::disk('local')->allFiles(), 'no debe quedar ningún archivo sin fila en BD');
        }
    }
}
