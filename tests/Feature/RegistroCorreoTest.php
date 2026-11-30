<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** RN-24 · Fase 1 (F1-05): correo con dominio válido y contraseña con la política completa en el servidor. */
class RegistroCorreoTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'Fixture#Registro2026';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function registrar(array $sobrescribir = [])
    {
        return $this->postJson('/api/registro', array_merge([
            'nombre' => 'Arturo Pérez',
            'correo' => 'arturo@gmail.com',
            'contrasena' => self::CLAVE,
            'contrasena_confirmation' => self::CLAVE,
            'acepta_terminos' => true,
        ], $sobrescribir));
    }

    /** @return array<string, array{0:string}> mismos casos que `PATRON_CORREO` en Vitest (detecta deriva entre capas) */
    public static function correosInvalidos(): array
    {
        return [
            'sin TLD' => ['arturo@gmail'],
            'localhost' => ['a@localhost'],
            'TLD de una letra' => ['a@x.c'],
            'con espacio' => ['a b@x.com'],
            'sin arroba' => ['arturo.gmail.com'],
            'sin dominio' => ['arturo@'],
            'punto final' => ['a@gmail.'],
        ];
    }

    #[DataProvider('correosInvalidos')]
    public function test_rechaza_correos_sin_dominio_valido(string $correo): void
    {
        $this->registrar(['correo' => $correo])->assertStatus(422)->assertJsonValidationErrors('correo');

        $this->assertSame(0, User::count());
    }

    public function test_acepta_un_correo_completo_y_lo_guarda_en_minusculas(): void
    {
        $this->registrar(['correo' => ' A@Mi-Dominio.MX '])->assertCreated();

        $this->assertDatabaseHas('usuarios', ['correo' => 'a@mi-dominio.mx', 'rol' => 'cliente']);
    }

    public function test_un_duplicado_con_otra_capitalizacion_se_rechaza(): void
    {
        $this->registrar(['correo' => 'a@gmail.com'])->assertCreated();

        $this->registrar(['correo' => 'A@GMAIL.com'])->assertStatus(422)->assertJsonValidationErrors('correo');
        $this->assertSame(1, User::count());
    }

    public static function contrasenasInvalidas(): array
    {
        return [
            'corta' => ['Ab#1'],
            'sin mayúscula' => ['kikiitick#2026'],
            'sin minúscula' => ['KIKIITICK#2026'],
            'sin número' => ['KikiiTick#abcd'],
            'sin símbolo' => ['KikiiTick2026'],
        ];
    }

    #[DataProvider('contrasenasInvalidas')]
    public function test_la_contrasena_exige_la_politica_completa_en_el_servidor(string $clave): void
    {
        $this->registrar(['contrasena' => $clave, 'contrasena_confirmation' => $clave])
            ->assertStatus(422)->assertJsonValidationErrors('contrasena');
    }

    public function test_la_confirmacion_debe_coincidir(): void
    {
        $this->registrar(['contrasena_confirmation' => 'Otra#Clave1'])->assertStatus(422)->assertJsonValidationErrors('contrasena');
    }

    public function test_el_login_no_se_endurece_para_cuentas_existentes(): void
    {
        User::create(['nombre' => 'Viejo', 'correo' => 'viejo@local', 'contrasena' => 'secreta123', 'rol' => 'cliente', 'correo_verificado_at' => now()]);

        $this->postJson('/api/login', ['correo' => 'viejo@local', 'contrasena' => 'secreta123'])->assertOk();
    }

    public function test_el_registro_exige_aceptar_los_terminos_y_condiciones(): void
    {
        $this->registrar(['acepta_terminos' => false])->assertStatus(422)->assertJsonValidationErrors('acepta_terminos');
        $this->registrar(['acepta_terminos' => null])->assertStatus(422)->assertJsonValidationErrors('acepta_terminos');
        $sin = $this->postJson('/api/registro', ['nombre' => 'Arturo Pérez', 'correo' => 'a@gmail.com', 'contrasena' => self::CLAVE, 'contrasena_confirmation' => self::CLAVE]);
        $sin->assertStatus(422)->assertJsonPath('errors.acepta_terminos.0', 'Debes aceptar los Términos y condiciones para crear tu cuenta.');
        $this->registrar()->assertCreated();
    }
}
