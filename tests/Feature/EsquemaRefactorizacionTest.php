<?php

namespace Tests\Feature;

use App\Models\AuditoriaEvento;
use App\Models\DatosFiscales;
use App\Models\Evento;
use App\Models\Suscripcion;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreaEventosModeloNuevo;
use Tests\TestCase;

/**
 * Fase 1 de la refactorización Stitch: esquema de suscripciones, documentos, cotización por recinto,
 * auditoría, datos fiscales del comprador, campos del evento y rol `acceso` (con sus migraciones de datos).
 */
class EsquemaRefactorizacionTest extends TestCase
{
    use CreaEventosModeloNuevo, RefreshDatabase;

    private const M_SUSCRIPCIONES = 'database/migrations/2026_11_19_000000_crear_suscripciones.php';

    private const M_DOCUMENTOS = 'database/migrations/2026_11_19_000001_crear_solicitud_documentos.php';

    private function retroceder(string $ruta): void
    {
        $this->artisan('migrate:rollback', ['--path' => $ruta])->assertExitCode(0);
    }

    private function avanzar(string $ruta): void
    {
        $this->artisan('migrate', ['--path' => $ruta])->assertExitCode(0);
    }

    private function solicitud(int $usuarioId, array $extra = []): int
    {
        return DB::table('solicitudes_organizador')->insertGetId(array_merge([
            'usuario_id' => $usuarioId, 'telefono_contacto' => '5512345678', 'tipo_solicitud' => 'alta_organizador',
            'estatus' => 'pendiente_cotizacion', 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    // ───────── M1 suscripciones ─────────

    public function test_suscripciones_existe_y_teatros_la_referencia(): void
    {
        $this->assertTrue(Schema::hasTable('suscripciones'));
        $this->assertTrue(Schema::hasColumns('suscripciones', [
            'usuario_id', 'solicitud_id', 'monto_anual', 'comision_por_boleto', 'vigente_desde', 'vigente_hasta', 'estatus',
        ]));
        $this->assertTrue(Schema::hasColumn('teatros', 'suscripcion_id'));
        $this->assertTrue(Schema::hasIndex('suscripciones', ['usuario_id', 'estatus']));
        $this->assertTrue(Schema::hasIndex('suscripciones', ['vigente_hasta']));
    }

    public function test_suscripcion_se_crea_con_modelo_y_fechas(): void
    {
        $org = User::factory()->organizador()->create();
        $s = Suscripcion::create([
            'usuario_id' => $org->id, 'monto_anual' => 48000, 'comision_por_boleto' => 12,
            'vigente_desde' => '2026-11-18', 'vigente_hasta' => '2027-11-18', 'estatus' => 'activa',
        ]);
        $this->assertSame('2027-11-18', $s->fresh()->vigente_hasta->toDateString());
        $this->assertSame('48000.00', $s->fresh()->monto_anual);
        $this->assertTrue($org->fresh()->suscripciones()->exists());
    }

    public function test_migracion_de_suscripciones_rellena_los_organizadores_ya_aprobados_y_vincula_sus_recintos(): void
    {
        $this->retroceder(self::M_SUSCRIPCIONES);
        $this->assertFalse(Schema::hasTable('suscripciones'));

        $org = User::factory()->organizador()->create();
        $teatro = DB::table('teatros')->insertGetId([
            'usuario_id' => $org->id, 'nombre' => 'Arena Neza', 'ubicacion' => 'Neza', 'capacidad_total' => 450,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $sol = $this->solicitud($org->id, [
            'estatus' => 'aprobada', 'monto_anual_cotizado' => 48000, 'comision_por_boleto_cotizada' => 12,
            'resuelta_at' => now()->subMonths(2),
        ]);
        DB::table('solicitud_recintos')->insert([
            'solicitud_id' => $sol, 'nombre' => 'Arena Neza', 'ubicacion' => 'Neza', 'capacidad_declarada' => 450,
            'filas' => 3, 'columnas' => 4, 'tipo_escenario' => 'centro', 'layout_json' => '[]',
            'estatus_revision' => 'aprobado', 'teatro_generado_id' => $teatro, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $enCurso = $this->solicitud(User::factory()->create()->id, ['estatus' => 'cotizada', 'monto_anual_cotizado' => 1000]);

        $this->avanzar(self::M_SUSCRIPCIONES);

        $this->assertSame(1, DB::table('suscripciones')->count(), 'solo las solicitudes aprobadas generan suscripción');
        $susc = DB::table('suscripciones')->first();
        $this->assertSame($sol, (int) $susc->solicitud_id);
        $this->assertSame('48000.00', number_format((float) $susc->monto_anual, 2, '.', ''));
        $this->assertSame('12.00', number_format((float) $susc->comision_por_boleto, 2, '.', ''));
        $this->assertSame('activa', $susc->estatus);
        $this->assertSame($susc->id, DB::table('teatros')->where('id', $teatro)->value('suscripcion_id'));
        $this->assertNotNull($enCurso);
    }

    // ───────── M2 documentos ─────────

    public function test_documentos_existe_y_las_rutas_antiguas_desaparecen_de_solicitudes(): void
    {
        $this->assertTrue(Schema::hasTable('solicitud_documentos'));
        $this->assertTrue(Schema::hasColumns('solicitud_documentos', [
            'solicitud_id', 'tipo', 'disco', 'ruta', 'nombre_original', 'mime', 'tamano_bytes', 'subido_por', 'verificado_at',
        ]));
        $this->assertFalse(Schema::hasColumn('solicitudes_organizador', 'constancia_fiscal_path'));
        $this->assertFalse(Schema::hasColumn('solicitudes_organizador', 'identificacion_oficial_path'));
        $this->assertTrue(Schema::hasIndex('solicitud_documentos', ['solicitud_id', 'tipo']));
    }

    public function test_migracion_de_documentos_conserva_los_archivos_existentes_y_es_reversible(): void
    {
        $this->retroceder(self::M_DOCUMENTOS);
        $this->assertTrue(Schema::hasColumn('solicitudes_organizador', 'constancia_fiscal_path'));

        $u = User::factory()->create();
        $sol = $this->solicitud($u->id, [
            'constancia_fiscal_path' => 'solicitudes/7/csf.pdf', 'identificacion_oficial_path' => 'solicitudes/7/ine.jpg',
        ]);
        $sinArchivos = $this->solicitud(User::factory()->create()->id);

        $this->avanzar(self::M_DOCUMENTOS);

        $docs = DB::table('solicitud_documentos')->where('solicitud_id', $sol)->orderBy('tipo')->get();
        $this->assertCount(2, $docs);
        $this->assertSame(['constancia_fiscal', 'identificacion_oficial'], $docs->pluck('tipo')->all());
        $this->assertSame('solicitudes/7/csf.pdf', $docs[0]->ruta);
        $this->assertSame('csf.pdf', $docs[0]->nombre_original);
        $this->assertSame('application/pdf', $docs[0]->mime);
        $this->assertSame('image/jpeg', $docs[1]->mime);
        $this->assertSame($u->id, (int) $docs[0]->subido_por);
        $this->assertSame(0, DB::table('solicitud_documentos')->where('solicitud_id', $sinArchivos)->count());

        $this->retroceder(self::M_DOCUMENTOS);
        $this->assertSame('solicitudes/7/csf.pdf', DB::table('solicitudes_organizador')->where('id', $sol)->value('constancia_fiscal_path'));
        $this->avanzar(self::M_DOCUMENTOS);
    }

    // ───────── M3 cotización por recinto ─────────

    public function test_cotizacion_por_recinto_y_ciclo_de_cierre(): void
    {
        $this->assertTrue(Schema::hasColumn('solicitud_recintos', 'renta_anual_cotizada'));
        $this->assertTrue(Schema::hasColumns('solicitudes_organizador', ['cotizacion_vigente_hasta', 'cerrada_por', 'pago_reportado_at', 'pago_confirmado_at', 'pago_confirmado_por']));

        // (El valor permitido de `cerrada_por` lo fija el enum de MySQL; SQLite pierde el CHECK al reconstruir la tabla,
        // así que aquí solo se prueba el valor válido y la validación vive en SolicitudOrganizadorService.)
        $u = User::factory()->create();
        $sol = $this->solicitud($u->id, ['estatus' => 'rechazada', 'cerrada_por' => 'solicitante']);
        $this->assertSame('solicitante', DB::table('solicitudes_organizador')->where('id', $sol)->value('cerrada_por'));
    }

    // ───────── M4 auditoría ─────────

    public function test_auditoria_eventos_tiene_indices_y_es_de_solo_insercion(): void
    {
        $this->assertTrue(Schema::hasTable('auditoria_eventos'));
        foreach ([['ocurrido_en'], ['categoria', 'ocurrido_en'], ['usuario_id', 'ocurrido_en'], ['entidad_tipo', 'entidad_id']] as $cols) {
            $this->assertTrue(Schema::hasIndex('auditoria_eventos', $cols), 'índice '.implode(',', $cols));
        }

        $e = AuditoriaEvento::create([
            'ocurrido_en' => now(), 'nivel' => 'INFO', 'categoria' => 'acceso', 'accion' => 'validacion_exitosa',
            'ip' => '189.210.45.12', 'entidad_tipo' => 'acceso', 'entidad_id' => 5, 'contexto' => ['torniquete' => 4],
        ]);
        $this->assertSame(['torniquete' => 4], $e->fresh()->contexto);

        $this->expectException(\LogicException::class);
        $e->update(['nivel' => 'WARN']);
    }

    public function test_auditoria_eventos_no_se_puede_borrar(): void
    {
        $e = AuditoriaEvento::create(['ocurrido_en' => now(), 'nivel' => 'INFO', 'categoria' => 'login', 'accion' => 'login']);
        try {
            $e->delete();
            $this->fail('Debió lanzar LogicException');
        } catch (\LogicException) {
            $this->assertSame(1, AuditoriaEvento::count());
        }
    }

    // ───────── M5 datos fiscales ─────────

    public function test_datos_fiscales_unicos_por_usuario_y_bandera_de_factura(): void
    {
        $u = User::factory()->create();
        DatosFiscales::create([
            'usuario_id' => $u->id, 'rfc' => 'XAXX010101000', 'razon_social' => 'Rodrigo Sánchez Gómez',
            'regimen_fiscal' => '605', 'codigo_postal' => '06000', 'uso_cfdi' => 'G03',
        ]);
        $this->assertSame('XAXX010101000', $u->fresh()->datosFiscales->rfc);

        $this->expectException(QueryException::class);
        DatosFiscales::create(['usuario_id' => $u->id, 'rfc' => 'XAXX010101000', 'razon_social' => 'X', 'regimen_fiscal' => '605', 'codigo_postal' => '06000', 'uso_cfdi' => 'G03']);
    }

    public function test_ventas_requiere_factura_es_falso_por_defecto(): void
    {
        $this->assertTrue(Schema::hasColumn('ventas', 'requiere_factura'));
        $r = $this->crearEventoVendible();
        $venta = Venta::create([
            'usuario_id' => User::factory()->create()->id, 'evento_id' => $r['evento']->id,
            'monto_neto' => 300, 'total_comisiones' => 10, 'monto_total' => 310, 'estatus_pago' => 'pendiente', 'fecha_venta' => now(),
        ]);
        $this->assertFalse((bool) $venta->fresh()->requiere_factura);
    }

    // ───────── M6 campos del evento ─────────

    public function test_evento_trae_limite_de_boletos_por_defecto_y_apertura_de_puertas_opcional(): void
    {
        $r = $this->crearEventoVendible();
        $evento = Evento::find($r['evento']->id);
        $this->assertSame(7, (int) $evento->max_boletos_por_orden);
        $this->assertNull($evento->apertura_puertas_minutos);

        $evento->update(['apertura_puertas_minutos' => 90, 'max_boletos_por_orden' => 4]);
        $this->assertSame(90, (int) $evento->fresh()->apertura_puertas_minutos);
        $this->assertSame(4, (int) $evento->fresh()->max_boletos_por_orden);
    }

    // ───────── M8 rol acceso ─────────

    public function test_la_base_acepta_el_rol_acceso_y_rechaza_roles_desconocidos(): void
    {
        $u = User::factory()->create(['rol' => 'acceso']);
        $this->assertSame('acceso', $u->fresh()->rol);

        $this->expectException(QueryException::class);
        User::factory()->create(['rol' => 'superusuario']);
    }
}
