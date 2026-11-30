<?php

namespace Database\Seeders;

use App\Models\DatosFiscales;
use App\Models\Evento;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudOrganizador;
use App\Models\Suscripcion;
use App\Models\Taquilla;
use App\Models\Teatro;
use App\Models\User;
use App\Services\EventoComercialService;
use App\Services\LayoutRecintoService;
use App\Support\ClaveDeSiembra;
use Dompdf\Dompdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string}> [correo, nombre, rol] — orden: admin, organizador, vendedor, cliente, acceso */
    public const USUARIOS_BASE = [
        ['ricardoescobedopereda+admin@gmail.com', 'Administrador KikiiTick', 'admin'],
        ['ricardoescobedopereda+organizador@gmail.com', 'Organizador Principal', 'organizador'],
        ['ricardoescobedopereda+taquilla@gmail.com', 'Cajero Taquilla', 'vendedor'],
        ['ricardoescobedopereda+cliente@gmail.com', 'Cliente Demo', 'cliente'],
        ['ricardoescobedopereda+acceso@gmail.com', 'Personal de Acceso', 'acceso'],
    ];

    public function run(): void
    {
        [$admin, $organizador, $taquillaVendedor, $cliente, $personalAcceso] = $this->crearUsuariosDelSistema();

        $metropolitan = $this->crearRecinto(
            $organizador,
            [
                'nombre' => 'Teatro Metropólitan',
                'ubicacion' => 'Av. Independencia 90, Colonia Centro, Cuauhtémoc, CDMX',
                'ciudad' => 'Ciudad de México',
                'telefono' => '55 5512 3456',
                'filas_totales' => 15,
                'asientos_por_fila' => 20,
                'pasillos_slots' => [6, 12],
                'posicion_escenario' => 'arriba',
            ],
            [
                ['nombre_zona' => 'Platea VIP', 'nivel_proximidad' => '1x', 'fila_inicio' => 'A', 'fila_fin' => 'E'],
                ['nombre_zona' => 'Platea General', 'nivel_proximidad' => '2x', 'fila_inicio' => 'F', 'fila_fin' => 'K'],
                ['nombre_zona' => 'Balcón Alto', 'nivel_proximidad' => '3x', 'fila_inicio' => 'L', 'fila_fin' => 'O'],
            ]
        );

        $arenaNeza = $this->crearRecinto(
            $organizador,
            [
                'nombre' => 'Arena Neza',
                'ubicacion' => 'Av. Carmelo Pérez 368, Villada, Nezahualcóyotl, Méx.',
                'ciudad' => 'Nezahualcóyotl',
                'telefono' => '55 5790 1100',
                'filas_totales' => 18,
                'asientos_por_fila' => 20,
                'pasillos_slots' => [],
                'posicion_escenario' => 'centro',
            ],
            [
                ['nombre_zona' => 'Pista', 'nivel_proximidad' => '1x', 'fila_inicio' => 'A', 'fila_fin' => 'F'],
                ['nombre_zona' => 'General', 'nivel_proximidad' => '2x', 'fila_inicio' => 'G', 'fila_fin' => 'N'],
                ['nombre_zona' => 'Grada Alta', 'nivel_proximidad' => '3x', 'fila_inicio' => 'O', 'fila_fin' => 'R'],
            ]
        );

        $foroShakespeare = $this->crearRecinto(
            $organizador,
            [
                'nombre' => 'Foro Shakespeare',
                'ubicacion' => 'Zamora 7, Colonia Condesa, Cuauhtémoc, CDMX',
                'ciudad' => 'Ciudad de México',
                'telefono' => '595 954 1100',
                'filas_totales' => 12,
                'asientos_por_fila' => 16,
                'pasillos_slots' => [4, 10],
                'posicion_escenario' => 'arriba',
            ],
            [
                ['nombre_zona' => 'Preferente', 'nivel_proximidad' => '1x', 'fila_inicio' => 'A', 'fila_fin' => 'D'],
                ['nombre_zona' => 'General', 'nivel_proximidad' => '2x', 'fila_inicio' => 'E', 'fila_fin' => 'L'],
            ]
        );

        // Taquilla física del Teatro Metropólitan, asignada al usuario 'vendedor'.
        $taquilla = Taquilla::create([
            'teatro_id' => $metropolitan->id,
            'nombre' => 'Taquilla Principal',
            'activa' => true,
        ]);
        $taquillaVendedor->update([
            'organizador_padre_id' => $organizador->id,
            'taquilla_id' => $taquilla->id,
        ]);
        // Personal de puerta: valida boletos de los eventos de su organizador, sin vender en taquilla.
        $personalAcceso->update(['organizador_padre_id' => $organizador->id]);

        // Suscripción anual vigente (SaaS): origen de la comisión (los eventos sembrados cobran $25 por boleto).
        $suscripcion = Suscripcion::create([
            'usuario_id' => $organizador->id,
            'monto_anual' => 48000.00,
            'comision_por_boleto' => 25.00,
            'comision_porcentaje' => 6,   // RN-21: el modelo vigente es el porcentaje (el monto fijo queda como dato heredado)
            'meses_contrato' => 12,
            'vigente_desde' => today(),
            'vigente_hasta' => today()->addYear(),
            'estatus' => 'activa',
        ]);
        Teatro::where('usuario_id', $organizador->id)->update(['suscripcion_id' => $suscripcion->id]);

        $this->crearExpediente($organizador, $admin, $suscripcion);

        // El organizador sembrado tiene datos fiscales en su perfil: una ampliación los hereda sin recapturar (RN-26).
        DatosFiscales::create([
            'usuario_id' => $organizador->id,
            'rfc' => 'PMO010101AB1',
            'razon_social' => 'Producciones Metropólitan SA de CV',
            'regimen_fiscal' => '601',
            'codigo_postal' => '06000',
            'uso_cfdi' => 'G03',
            'correo_facturacion' => $organizador->correo,
        ]);

        DatosFiscales::create([
            'usuario_id' => $cliente->id,
            'rfc' => 'XAXX010101000',
            'razon_social' => 'Cliente Demo',
            'regimen_fiscal' => '605',
            'codigo_postal' => '06000',
            'uso_cfdi' => 'G03',
        ]);

        $this->crearEvento(
            $metropolitan,
            [
                'titulo' => 'Concierto Sinfónico de Otoño',
                'subtitulo' => 'Clásicos del cine por la Orquesta Filarmónica Metropolitana',
                'duracion_minutos' => 120,
                'clasificacion' => 'Público general',
                'descripcion' => 'La Orquesta Filarmónica Metropolitana interpreta las grandes obras clásicas en una noche inolvidable.',
                'imagen_url' => 'https://images.unsplash.com/photo-1465847899084-d164df4dedc6?auto=format&fit=crop&w=800&q=80',
                'categoria' => 'Concierto',
                'fecha_hora' => now()->addDays(20),
            ],
            [
                'Platea VIP' => 950.00,
                'Platea General' => 650.00,
                'Balcón Alto' => 400.00,
            ]
        );

        $this->crearEvento(
            $metropolitan,
            [
                'titulo' => 'Obra de Teatro: El Fantasma de la Ópera',
                'subtitulo' => 'Producción en vivo con orquesta',
                'duracion_minutos' => 140,
                'clasificacion' => '+8',
                'descripcion' => 'Una espectacular producción en vivo llena de música, luces y drama.',
                'imagen_url' => 'https://images.unsplash.com/photo-1507676184212-d03ab07a01bf?auto=format&fit=crop&w=800&q=80',
                'categoria' => 'Teatro',
                'fecha_hora' => now()->addDays(35),
            ],
            [
                'Platea VIP' => 1200.00,
                'Platea General' => 800.00,
                'Balcón Alto' => 500.00,
            ]
        );

        $this->crearEvento(
            $arenaNeza,
            [
                'titulo' => 'Torneo Estelar de Lucha Libre',
                'subtitulo' => 'Noche de campeonatos en el cuadrilátero',
                'duracion_minutos' => 150,
                'clasificacion' => 'Público general',
                'descripcion' => 'Las máximas estrellas del ring se enfrentan en una noche de lucha libre mexicana.',
                'imagen_url' => 'https://images.unsplash.com/photo-1544717305-2782549b5136?auto=format&fit=crop&w=800&q=80',
                'categoria' => 'Deportes',
                'fecha_hora' => now()->addDays(10),
            ],
            [
                'Pista' => 850.00,
                'General' => 550.00,
                'Grada Alta' => 300.00,
            ]
        );

        $this->crearEvento(
            $foroShakespeare,
            [
                'titulo' => 'Conferencia Magna: Inteligencia Artificial 2026',
                'subtitulo' => 'Tendencias de IA aplicada a la industria',
                'duracion_minutos' => 180,
                'clasificacion' => '+15',
                'descripcion' => 'Especialistas de la industria comparten las últimas tendencias en inteligencia artificial aplicada.',
                'imagen_url' => 'https://images.unsplash.com/photo-1485827404703-89b55fcc595e?auto=format&fit=crop&w=800&q=80',
                'categoria' => 'Conferencia',
                'fecha_hora' => now()->addDays(50),
            ],
            [
                'Preferente' => 1500.00,
                'General' => 900.00,
            ]
        );

        $this->crearEvento(
            $foroShakespeare,
            [
                'titulo' => 'Noche de Stand Up: Alex Fernández y amigos',
                'subtitulo' => 'Una noche de risas con cinco comediantes',
                'duracion_minutos' => 100,
                'clasificacion' => '+18',
                'descripcion' => 'Monólogos y improvisación en un set de comedia en vivo para cerrar la semana.',
                'imagen_url' => 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?auto=format&fit=crop&w=800&q=80',
                'categoria' => 'StandUp',
                'fecha_hora' => now()->addDays(25),
            ],
            [
                'Preferente' => 480.00,
                'General' => 300.00,
            ]
        );

        $this->crearEvento(
            $arenaNeza,
            [
                'titulo' => 'Festival Gastronómico y Cerveza Artesanal',
                'subtitulo' => 'Cocina local, cervecerías independientes y música en vivo',
                'duracion_minutos' => 300,
                'clasificacion' => 'Público general',
                'descripcion' => 'Una tarde de cocina de autor, cervecerías artesanales y conciertos al aire libre.',
                'imagen_url' => 'https://images.unsplash.com/photo-1533174072545-7a4b6ad7a6c3?auto=format&fit=crop&w=800&q=80',
                'categoria' => 'Festival',
                'fecha_hora' => now()->addDays(28),
            ],
            [
                'Pista' => 400.00,
                'General' => 250.00,
                'Grada Alta' => 180.00,
            ]
        );

        $this->crearEvento(
            $metropolitan,
            [
                'titulo' => 'Gala Navideña de Ballet Folklórico',
                'subtitulo' => 'Danzas de México con música en vivo',
                'duracion_minutos' => 110,
                'clasificacion' => 'Público general',
                'descripcion' => 'El ballet recorre las regiones de México con vestuario original y música en vivo.',
                'imagen_url' => 'https://images.unsplash.com/photo-1503095396549-807759245b35?auto=format&fit=crop&w=800&q=80',
                'categoria' => 'Teatro',
                'fecha_hora' => now()->addDays(42),
            ],
            [
                'Platea VIP' => 1100.00,
                'Platea General' => 700.00,
                'Balcón Alto' => 450.00,
            ]
        );
    }

    /**
     * @return array{0: User, 1: User, 2: User, 3: User, 4: User} [admin, organizador, vendedor, cliente, acceso]
     */
    private function crearUsuariosDelSistema(): array
    {
        // Se resuelven antes de borrar nada: sin contraseñas en el entorno, la siembra no toca la base.
        $claves = ClaveDeSiembra::paraCuentas(array_column(self::USUARIOS_BASE, 0));

        // Garantiza arranque limpio: solo existen los 5 usuarios base, uno por rol.
        User::query()->whereNotIn('correo', array_column(self::USUARIOS_BASE, 0))->delete();

        $crear = fn (int $i, array $extra = []): User => User::updateOrCreate(
            ['correo' => self::USUARIOS_BASE[$i][0]],
            [
                'nombre' => self::USUARIOS_BASE[$i][1],
                'contrasena' => Hash::make($claves[self::USUARIOS_BASE[$i][0]]),
                'rol' => self::USUARIOS_BASE[$i][2],
                'correo_verificado_at' => now(),
            ] + $extra
        );

        return [
            $crear(0),
            $crear(1, ['estatus_organizador' => 'aprobado', 'telefono' => '5555123456']),
            $crear(2),
            $crear(3),
            $crear(4),
        ];
    }

    /**
     * Expediente del organizador: su solicitud de alta ya aprobada (con los tres recintos y la suscripción) y documentos
     * de demostración, claramente marcados como tales, en el disco privado.
     */
    protected function crearExpediente(User $organizador, User $admin, Suscripcion $suscripcion, array $fiscales = []): void
    {
        $recintos = Teatro::where('usuario_id', $organizador->id)->orderBy('id')->get();

        $solicitud = SolicitudOrganizador::create([
            'usuario_id' => $organizador->id,
            'tipo_solicitud' => 'alta_organizador',
            'estatus' => SolicitudOrganizador::APROBADA,
            'razon_social' => 'Producciones Metropólitan SA de CV',
            'rfc' => 'PMO010101AB1',
            'regimen_fiscal' => '601',
            'domicilio_fiscal' => 'Av. Independencia 90, Centro, CDMX',
            'codigo_postal_fiscal' => '06000',
            'representante_legal' => 'Representante de Demostración',
            'telefono_contacto' => '5555123456',
            'correo_facturacion' => $organizador->correo,
            'monto_anual_cotizado' => $suscripcion->monto_anual,
            'comision_porcentaje' => $suscripcion->comision_porcentaje,
            'meses_contrato' => $suscripcion->meses_contrato,
            'cotizada_at' => now(),
            'cotizacion_vigente_hasta' => now()->addDays(15),
            'aceptada_cliente_at' => now(),
            'pago_reportado_at' => now(),
            'pago_confirmado_at' => now(),
            'pago_confirmado_por' => $admin->id,
            'resuelta_at' => now(),
            ...$fiscales,
        ]);
        $suscripcion->update(['solicitud_id' => $solicitud->id]);

        $renta = round((float) $suscripcion->monto_anual / max(1, $recintos->count()), 2);
        foreach ($recintos as $teatro) {
            $layout = $teatro->layoutActivo;
            $solicitud->recintos()->create([
                'nombre' => $teatro->nombre,
                'ubicacion' => $teatro->ubicacion,
                'ciudad' => $teatro->ciudad,
                'capacidad_declarada' => $teatro->capacidad_total,
                'filas' => $layout->filas,
                'columnas' => $layout->columnas,
                'tipo_escenario' => $layout->tipo_escenario,
                'layout_json' => $layout->asientos()->orderBy('fila_idx')->orderBy('col_idx')->get()
                    ->map(fn ($a) => ['fila' => $a->fila_idx, 'columna' => $a->col_idx, 'tipo' => $a->tipo])->all(),
                'renta_anual_cotizada' => $renta,
                'estatus_revision' => 'aprobado',
                'teatro_generado_id' => $teatro->id,
            ]);
        }

        foreach (['constancia_fiscal', 'identificacion_oficial', 'acta_constitutiva', 'contrato', 'comprobante_pago'] as $tipo) {
            $nombre = "demostracion_{$tipo}.pdf";
            $ruta = "solicitudes/{$solicitud->id}/{$nombre}";
            $pdf = new Dompdf;
            $pdf->loadHtml('<h1>Documento de demostración · sin validez</h1><p>KikiiTick · '.str_replace('_', ' ', $tipo).'</p>');
            $pdf->render();
            $contenido = (string) $pdf->output();
            Storage::disk('local')->put($ruta, $contenido);

            SolicitudDocumento::create([
                'solicitud_id' => $solicitud->id,
                'tipo' => $tipo,
                'disco' => 'local',
                'ruta' => $ruta,
                'nombre_original' => $nombre,
                'mime' => 'application/pdf',
                'tamano_bytes' => strlen($contenido),
                'subido_por' => in_array($tipo, ['contrato'], true) ? $admin->id : $organizador->id,
                'estatus' => 'verificado',
                'verificado_at' => now(),
                'revisado_por' => $admin->id,
                'revisado_at' => now(),
            ]);
        }
    }

    /** Zonas comerciales por recinto (nombre → rango de filas). Se aplican a cada evento del recinto. */
    protected array $zonasPorRecinto = [];

    /**
     * Crea un Teatro con su plano físico inicial (escenario, pasillos y asientos materializados) —
     * el mismo flujo que TeatroController::store(). El recinto NO tiene zonas: la zonificación
     * ($zonas, por rango de filas) se guarda aquí solo para aplicarla a cada evento en crearEvento().
     */
    protected function crearRecinto(User $organizador, array $datosTeatro, array $zonas): Teatro
    {
        $teatro = Teatro::create([
            'usuario_id' => $organizador->id,
            'nombre' => $datosTeatro['nombre'],
            'ubicacion' => $datosTeatro['ubicacion'],
            'ciudad' => $datosTeatro['ciudad'] ?? null,
            'telefono' => $datosTeatro['telefono'] ?? null,
            'capacidad_total' => $datosTeatro['filas_totales'] * $datosTeatro['asientos_por_fila'],
        ]);

        app(LayoutRecintoService::class)->crearInicial($teatro, [
            'tipo' => $datosTeatro['posicion_escenario'] === 'centro' ? 'centro' : 'frontal',
            'filas' => $datosTeatro['filas_totales'],
            'asientos_por_fila' => $datosTeatro['asientos_por_fila'],
            'pasillos' => $datosTeatro['pasillos_slots'],
        ]);
        $this->zonasPorRecinto[$teatro->id] = $zonas;

        return $teatro->fresh();
    }

    /**
     * Crea un Evento que hereda el plano activo del recinto, materializa su inventario, define sus
     * zonas con tarifa ($preciosPorZona, clave = nombre de zona), las asigna sobre las butacas y lo
     * publica (activo) por el mismo camino que usa un organizador real.
     */
    protected function crearEvento(Teatro $teatro, array $datosEvento, array $preciosPorZona): Evento
    {
        $evento = Evento::create([
            'teatro_id' => $teatro->id,
            'layout_id' => $teatro->layout_activo_id,
            'titulo' => $datosEvento['titulo'],
            'subtitulo' => $datosEvento['subtitulo'] ?? null,
            'duracion_minutos' => $datosEvento['duracion_minutos'] ?? null,
            'clasificacion' => $datosEvento['clasificacion'] ?? null,
            'descripcion' => $datosEvento['descripcion'],
            'imagen_url' => $datosEvento['imagen_url'],
            'categoria' => $datosEvento['categoria'],
            'fecha_hora' => $datosEvento['fecha_hora'],
            'comision_por_boleto' => 25.00,
            'comision_porcentaje' => 6,
            'estatus' => 'borrador',
        ]);

        $comercial = app(EventoComercialService::class);
        $comercial->inicializarInventario($evento);

        foreach ($this->zonasPorRecinto[$teatro->id] as $def) {
            if (! array_key_exists($def['nombre_zona'], $preciosPorZona)) {
                continue;
            }
            $zona = $comercial->crearZona($evento, [
                'nombre' => $def['nombre_zona'],
                'nivel_proximidad' => $def['nivel_proximidad'],
                'precio_base' => $preciosPorZona[$def['nombre_zona']],
            ]);
            $comercial->asignar($evento, [[
                'zona_evento_id' => $zona->id,
                'filas' => range($def['fila_inicio'], $def['fila_fin']),
            ]]);
        }

        return $comercial->publicar($evento);
    }
}
