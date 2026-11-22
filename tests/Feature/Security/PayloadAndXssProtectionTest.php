<?php

namespace Tests\Feature\Security;

use App\Models\Evento;
use App\Models\SolicitudComentario;
use App\Models\SolicitudOrganizador;
use App\Models\Taquilla;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\Concerns\CreaSolicitudesSaaS;
use Tests\TestCase;

/** OWASP A03 / API4 · saturación de campos y payloads, paginación acotada, XSS almacenado y caracteres de control. */
class PayloadAndXssProtectionTest extends TestCase
{
    use CreaEventosModeloNuevo, CreaSolicitudesSaaS, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function organizadorConEvento(): array
    {
        return $this->crearEventoVendible(2, 3, 300, 10, User::factory()->organizador()->conSuscripcion(10)->create());
    }

    // ───────── Tamaño de la petición (413) ─────────

    public function test_un_json_de_mas_de_1_mb_se_rechaza_con_413_antes_de_procesarse(): void
    {
        $r = $this->postJson('/api/login', ['correo' => 'a@gmail.com', 'contrasena' => str_repeat('x', 1_200_000)]);
        $r->assertStatus(413)->assertJsonPath('limite_bytes', 1024 * 1024);
        $this->postJson('/api/login', ['correo' => 'a@gmail.com', 'contrasena' => 'x'])->assertStatus(401);   // lo normal pasa
    }

    public function test_un_multipart_de_mas_de_12_mb_se_rechaza_con_413_y_uno_normal_pasa(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertNotSame(413, $this->post('/api/solicitudes-organizador/999/documentos', ['tipo' => 'x'], ['Accept' => 'application/json'])->status());
        $r = $this->withServerVariables(['CONTENT_LENGTH' => 13 * 1024 * 1024, 'CONTENT_TYPE' => 'multipart/form-data; boundary=x'])->post('/api/solicitudes-organizador/1/documentos', [], ['Accept' => 'application/json']);
        $r->assertStatus(413)->assertJsonPath('limite_bytes', 12 * 1024 * 1024);
    }

    // ───────── Saturación de campos ─────────

    public function test_campos_de_50_mil_caracteres_se_rechazan_con_422_en_todos_los_formularios(): void
    {
        $gigante = str_repeat('A', 50_000);
        $r = $this->organizadorConEvento();
        $org = $r['organizador'];

        // Registro y login.
        $this->postJson('/api/registro', ['nombre' => $gigante, 'correo' => 'a@gmail.com', 'contrasena' => 'Segura#2026x', 'contrasena_confirmation' => 'Segura#2026x', 'acepta_terminos' => true])->assertStatus(422);
        $this->postJson('/api/registro', ['nombre' => 'Ana', 'correo' => 'a@gmail.com', 'contrasena' => str_repeat('Aa1#', 30_000), 'contrasena_confirmation' => str_repeat('Aa1#', 30_000), 'acepta_terminos' => true])->assertStatus(422)->assertJsonValidationErrors('contrasena');
        $this->postJson('/api/login', ['correo' => 'a@gmail.com', 'contrasena' => str_repeat('x', 5_000)])->assertStatus(422);
        // Eventos.
        $cuerpo = ['teatro_id' => $r['teatro']->id, 'titulo' => 'T', 'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(9)->toDateTimeString()];
        foreach (['titulo', 'subtitulo', 'descripcion'] as $campo) {
            $this->actingAs($org)->postJson('/api/organizador/eventos', array_merge($cuerpo, [$campo => $gigante]))->assertStatus(422)->assertJsonValidationErrors($campo);
        }
        // Solicitud B2B (datos fiscales y recintos).
        $cliente = User::factory()->create();
        $fiscales = ['razon_social' => 'X', 'rfc' => 'XAXX010101000', 'regimen_fiscal' => '601', 'domicilio_fiscal' => 'C', 'codigo_postal_fiscal' => '06000', 'representante_legal' => 'Ana', 'telefono_contacto' => '5512345678', 'correo_facturacion' => 'f@gmail.com', 'recintos' => [['nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_declarada' => 100, 'tipo_escenario' => 'frontal', 'filas' => 3, 'columnas' => 4]]];
        foreach (['razon_social', 'domicilio_fiscal', 'regimen_fiscal', 'rfc', 'descripcion'] as $campo) {
            $this->actingAs($cliente)->postJson('/api/solicitud-organizador', array_merge($fiscales, [$campo => $gigante]))->assertStatus(422)->assertJsonValidationErrors($campo);
        }
        // Mensajes y motivos.
        $s = $this->solicitudEnEsperaPago($cliente, [null], 5, 'pendiente_cotizacion');
        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$s->id}/comentarios", ['cuerpo' => $gigante])->assertStatus(422);
        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$s->id}/declinar-cotizacion", ['motivo' => $gigante])->assertStatus(422);
        $this->actingAs(User::factory()->admin()->create())->putJson("/api/admin/solicitudes-organizador/{$s->id}/rechazar", ['motivo' => $gigante])->assertStatus(422);
        // Zonas y taquillas.
        $this->actingAs($org)->postJson("/api/organizador/eventos/{$r['evento']->id}/zonas", ['nombre' => $gigante, 'precio_base' => 10])->assertStatus(422);
        $this->actingAs($org)->postJson('/api/organizador/taquillas', ['teatro_id' => $r['teatro']->id, 'nombre' => $gigante])->assertStatus(422);
    }

    public function test_los_arreglos_gigantes_se_rechazan_sin_agotar_memoria(): void
    {
        $r = $this->organizadorConEvento();
        $caja = Taquilla::create(['teatro_id' => $r['teatro']->id, 'nombre' => 'Caja', 'activa' => true]);
        $cajero = User::factory()->vendedor()->create(['organizador_padre_id' => $r['organizador']->id, 'taquilla_id' => $caja->id]);
        $ids = range(1, 500);

        $this->actingAs($cajero)->postJson('/api/boletos/comprar-pos', ['evento_id' => $r['evento']->id, 'asiento_ids' => $ids, 'metodo_pago' => 'efectivo', 'cliente_email' => 'c@e.com'])->assertStatus(422)->assertJsonValidationErrors('asiento_ids');
        $this->actingAs(User::factory()->create())->postJson('/api/boletos/reservar', ['evento_id' => $r['evento']->id, 'asiento_ids' => $ids])->assertStatus(422);
        $recinto = ['nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_declarada' => 100, 'tipo_escenario' => 'frontal', 'filas' => 3, 'columnas' => 4];
        $this->actingAs(User::factory()->create())->postJson('/api/solicitud-organizador', ['razon_social' => 'X', 'rfc' => 'XAXX010101000', 'regimen_fiscal' => '601', 'domicilio_fiscal' => 'C', 'codigo_postal_fiscal' => '06000', 'representante_legal' => 'Ana', 'telefono_contacto' => '5512345678', 'correo_facturacion' => 'f@gmail.com', 'recintos' => array_fill(0, 51, $recinto)])->assertStatus(422)->assertJsonValidationErrors('recintos');
    }

    public function test_per_page_gigante_se_rechaza_en_todos_los_listados(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson('/api/admin/usuarios?per_page=100000')->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->actingAs($admin)->getJson('/api/admin/auditoria?per_page=100000')->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->actingAs($admin)->getJson('/api/admin/usuarios?per_page=0')->assertStatus(422);
        $this->actingAs($admin)->getJson('/api/admin/usuarios?per_page=100')->assertOk();
        $this->actingAs($admin)->getJson('/api/admin/usuarios?per_page=-5')->assertStatus(422);
    }

    // ───────── XSS almacenado y caracteres de control ─────────

    public function test_un_script_inyectado_en_eventos_y_solicitudes_se_guarda_sin_marcado(): void
    {
        $r = $this->organizadorConEvento();
        $xss = '<script>alert(1)</script><img src=x onerror=alert(2)>';

        $id = $this->actingAs($r['organizador'])->postJson('/api/organizador/eventos', ['teatro_id' => $r['teatro']->id, 'titulo' => "Rock {$xss}", 'subtitulo' => $xss.'Sub', 'descripcion' => "Noche {$xss} única", 'categoria' => 'Concierto', 'fecha_hora' => now()->addDays(9)->toDateTimeString()])->assertCreated()->json('evento.id');
        $e = Evento::findOrFail($id);
        foreach ([$e->titulo, $e->subtitulo, $e->descripcion] as $texto) {
            $this->assertStringNotContainsString('<', $texto);
            $this->assertStringNotContainsString('onerror', strtolower(strip_tags($texto)) === $texto ? '' : $texto);
        }
        $this->assertSame('Rock alert(1)', $e->titulo);

        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [null], 5, 'pendiente_cotizacion');
        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$s->id}/comentarios", ['cuerpo' => "¿Sí? {$xss}"])->assertCreated();
        $this->assertSame('¿Sí? alert(1)', SolicitudComentario::firstOrFail()->cuerpo);

        $this->actingAs(User::factory()->create())->postJson('/api/solicitud-organizador', ['razon_social' => '<script>x</script>Eventos SA', 'rfc' => 'XAXX010101000', 'regimen_fiscal' => '601', 'domicilio_fiscal' => 'Calle <b>1</b>', 'codigo_postal_fiscal' => '06000', 'representante_legal' => 'Ana', 'telefono_contacto' => '5512345678', 'correo_facturacion' => 'f@gmail.com', 'descripcion' => $xss, 'recintos' => [['nombre' => 'Foro', 'ubicacion' => 'CDMX', 'capacidad_declarada' => 100, 'tipo_escenario' => 'frontal', 'filas' => 3, 'columnas' => 4]]]);
        $nueva = SolicitudOrganizador::where('razon_social', 'like', '%Eventos SA')->latest('id')->first();
        $this->assertSame('xEventos SA', $nueva?->razon_social);
        $this->assertSame('Calle 1', $nueva?->domicilio_fiscal);
    }

    public function test_los_caracteres_de_control_se_eliminan_y_el_espanol_se_conserva(): void
    {
        $cliente = User::factory()->create();
        $s = $this->solicitudEnEsperaPago($cliente, [null], 5, 'pendiente_cotizacion');
        $this->actingAs($cliente)->postJson("/api/solicitudes-organizador/{$s->id}/comentarios", ['cuerpo' => "¿Cómo está, niño? ¡Sí!\0 Ñandú\x1B[31m ünica\ny línea"])->assertCreated();
        $this->assertSame("¿Cómo está, niño? ¡Sí! Ñandú[31m ünica\ny línea", SolicitudComentario::firstOrFail()->cuerpo);
    }

    public function test_las_contrasenas_no_se_sanean(): void
    {
        $this->postJson('/api/registro', ['nombre' => 'Ana Pérez', 'correo' => 'ana@gmail.com', 'contrasena' => 'Mi<b>Clave#2026', 'contrasena_confirmation' => 'Mi<b>Clave#2026', 'acepta_terminos' => true])->assertCreated();
        $this->assertTrue(Hash::check('Mi<b>Clave#2026', User::where('correo', 'ana@gmail.com')->value('contrasena')));
    }

    // ───────── Auditoría automática de reglas de validación ─────────

    public function test_ningun_campo_string_o_array_de_un_form_request_carece_de_tope(): void
    {
        $sinTope = [];
        foreach (glob(app_path('Http/Requests/*.php')) as $archivo) {
            $clase = 'App\\Http\\Requests\\'.basename($archivo, '.php');
            $peticion = new $clase;
            $peticion->setContainer(app());
            foreach ($peticion->rules() as $campo => $regla) {
                $reglas = is_array($regla) ? $regla : explode('|', (string) $regla);
                $texto = implode('|', array_map(fn ($x) => is_string($x) ? $x : get_class($x), $reglas));
                $esTexto = (bool) preg_match('/(^|\|)(string|array)(\||$)/', $texto);
                $acotado = (bool) preg_match('/(max:|size:|digits:|between:)/', $texto) || str_contains($texto, 'Rules\\In') || str_contains($texto, 'Enum') || str_contains($texto, 'Rules\\Password');
                if ($esTexto && ! $acotado) {
                    $sinTope[] = "{$clase}::{$campo}";
                }
            }
        }
        $this->assertSame([], $sinTope, 'Cada campo string/array de un FormRequest debe llevar max/size/in: '.implode(', ', $sinTope));
    }

    public function test_ninguna_validacion_en_linea_de_un_controlador_deja_un_string_o_array_sin_tope(): void
    {
        $sospechosas = [];
        foreach (glob(app_path('Http/Controllers/*.php')) as $archivo) {
            foreach (file($archivo) as $n => $linea) {
                if (! preg_match("/=> (\\[|')/", $linea) || preg_match('#^\s*(//|\*)#', $linea)) {
                    continue;
                }
                $esRegla = preg_match("/['|](string|array)['|,\]]/", $linea) && preg_match('/(required|nullable|sometimes)/', $linea);
                if ($esRegla && ! preg_match('/(max:|size:|digits|in:|Rule::in|ReglasContrasena|regex)/', $linea)) {
                    $sospechosas[] = basename($archivo).':'.($n + 1).' '.trim($linea);
                }
            }
        }
        $this->assertSame([], $sospechosas, "Validaciones sin tope:\n".implode("\n", $sospechosas));
    }
}
