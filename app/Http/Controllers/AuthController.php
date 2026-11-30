<?php

namespace App\Http\Controllers;

use App\Exceptions\SolicitudOrganizadorException;
use App\Http\Requests\RegistroRequest;
use App\Http\Requests\SolicitudOrganizadorRequest;
use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use App\Rules\CorreoConDominio;
use App\Rules\ReglasContrasena;
use App\Services\AuditoriaService;
use App\Services\BloqueoCuentaService;
use App\Services\CodigoCuentaService;
use App\Services\OtpService;
use App\Services\SegundoFactorService;
use App\Services\SolicitudOrganizadorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private readonly CodigoCuentaService $codigos) {}

    /**
     * Genera un código y encola su envío. En la base queda solo su hash. Si no se puede encolar se registra sin
     * interrumpir el flujo y permite volver a pedirlo.
     */
    private function enviarCodigoPorCorreo(User $usuario, string $proposito): void
    {
        $codigo = $this->codigos->emitir($usuario, $proposito);

        try {
            Mail::to($usuario->correo)->queue(new CodigoVerificacionMail($codigo));
        } catch (\Exception $e) {
            $this->codigos->liberarEnvio((string) $usuario->correo, $proposito);
            Log::error('Error al enviar el correo de código de verificación: '.$e->getMessage(), [
                'usuario_id' => $usuario->id,
            ]);
        }
    }

    public function register(RegistroRequest $request)
    {
        $validated = $request->validated();

        // 🛡️ RN-02: el registro público nunca debe permitir auto-asignación de rol.
        // Todo registro entra como 'cliente'; la promoción a 'organizador'/'admin'
        // ocurre exclusivamente vía registerOrganizador() o AdminController::cambiarRol().
        $rol = 'cliente';
        $estatusOrganizador = 'ninguno';

        $usuario = User::create([
            'nombre' => $validated['nombre'],
            'correo' => strtolower(trim($validated['correo'])),
            'contrasena' => Hash::make($validated['contrasena']),
            'rol' => $rol,
            'estatus_organizador' => $estatusOrganizador,
        ]);

        $this->codigos->reservarEnvio($usuario->correo, CodigoCuentaService::ACTIVACION);
        $this->enviarCodigoPorCorreo($usuario, CodigoCuentaService::ACTIVACION);

        return response()->json([
            'message' => 'Usuario registrado exitosamente. Código enviado.',
            'user' => $usuario,
        ], 201);
    }

    /**
     * Registro de un invitado que quiere operar como organizador (modelo SaaS de renta por recinto).
     * Crea la cuenta como 'cliente' y su solicitud `alta_organizador` (datos fiscales + recintos con plano)
     * en estatus `pendiente_cotizacion`. NO crea recintos: se materializan solo cuando el admin aprueba la
     * solicitud tras cotización, contrato y pago (SolicitudOrganizadorService::aprobar).
     */
    public function registerOrganizador(Request $request)
    {
        // Mismas reglas de cuenta que el registro de cliente (RN-24); el correo se normaliza antes de validar.
        if (is_string($request->input('correo'))) {
            $request->merge(['correo' => strtolower(trim($request->input('correo')))]);
        }
        $validated = $request->validate(
            array_merge(RegistroRequest::reglasCuenta(confirmar: false), SolicitudOrganizadorRequest::reglas(true)),
            array_merge((new SolicitudOrganizadorRequest)->messages(), RegistroRequest::mensajesCuenta())
        );

        // Atomicidad: si la solicitud es inválida (p. ej. un plano que excede el aforo) no queda una cuenta huérfana.
        try {
            $usuario = DB::transaction(function () use ($validated, $request) {
                $usuario = User::create([
                    'nombre' => $validated['nombre'],
                    'correo' => strtolower(trim($validated['correo'])),
                    'contrasena' => Hash::make($validated['contrasena']),
                    'rol' => 'cliente',
                    'estatus_organizador' => 'ninguno',
                ]);

                app(SolicitudOrganizadorService::class)->crear(
                    $usuario,
                    $validated,
                    array_filter($request->only(['constancia_fiscal', 'identificacion_oficial']))
                );

                return $usuario->fresh();
            }, attempts: 3);
        } catch (SolicitudOrganizadorException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errores], $e->status);
        }

        $this->codigos->reservarEnvio($usuario->correo, CodigoCuentaService::ACTIVACION);
        $this->enviarCodigoPorCorreo($usuario, CodigoCuentaService::ACTIVACION);

        return response()->json([
            'message' => 'Solicitud enviada. Verifica tu correo; recibirás una cotización para tu contratación.',
            'user' => $usuario,
        ], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'correo' => 'required|email',
            'contrasena' => 'required|string|max:128',
        ]);

        $bloqueo = app(BloqueoCuentaService::class);
        if ($segundos = $bloqueo->espera($request->correo)) {
            return response()->json([
                'message' => "Demasiados intentos para esta cuenta. Espera {$segundos} segundos o restablece tu contraseña.",
            ], 429, ['Retry-After' => (string) $segundos]);
        }

        $usuario = User::where('correo', $request->correo)->first();

        // Sin cuenta se compara contra un hash de relleno: el tiempo de respuesta no delata qué correos existen.
        $correcta = Hash::check($request->contrasena, $usuario?->contrasena ?? $this->hashDeRelleno());

        if (! $usuario || ! $correcta) {
            $bloqueo->fallo($request->correo, $usuario);

            // 🛡️ Auditoría: nunca se registra la contraseña recibida, solo el correo
            // intentado — suficiente para detectar fuerza bruta sin guardar secretos.
            app(AuditoriaService::class)->registrar('AUDITORIA_AUTH_LOGIN', 'Intento de login fallido', [
                'correo_intentado' => $request->correo,
                'ip' => $request->ip(),
            ], 'WARN');

            return response()->json([
                'message' => 'Las credenciales proporcionadas son incorrectas.',
            ], 401);
        }

        // 🛡️ Bloquea el login si la cuenta no ha completado la verificación por OTP/correo.
        if (! $usuario->correo_verificado_at) {
            app(AuditoriaService::class)->registrar('AUDITORIA_AUTH_LOGIN', 'Intento de login con cuenta no verificada', [
                'usuario_id' => $usuario->id,
                'correo' => $usuario->correo,
                'ip' => $request->ip(),
            ], 'WARN');

            return response()->json([
                'message' => 'Tu cuenta aún no está verificada. Revisa el código que enviamos a tu correo.',
            ], 403);
        }

        $bloqueo->limpiar($request->correo);

        $segundo = app(SegundoFactorService::class);
        if ($segundo->exige($usuario)) {
            return response()->json([
                'message' => 'Te enviamos un código de 6 dígitos para terminar de entrar.',
                'requiere_segundo_factor' => true,
            ] + $segundo->iniciar($usuario), 202);
        }

        return $this->abrirSesion($request, $usuario);
    }

    /** POST /api/login/segundo-factor — confirma el código y abre la sesión. */
    public function segundoFactor(Request $request, SegundoFactorService $segundo)
    {
        $datos = $request->validate(['desafio' => 'required|string|max:100', 'codigo' => 'required|string|size:6']);

        if (! $usuario = $segundo->usuarioDe($datos['desafio'])) {
            return response()->json(['message' => 'Tu inicio de sesión venció. Escribe tu contraseña de nuevo.', 'codigo' => 'desafio_vencido'], 401);
        }

        $segundo->confirmar($usuario, $datos['desafio'], $datos['codigo']);

        return $this->abrirSesion($request, $usuario);
    }

    /** POST /api/login/reenviar-codigo — otro código para el mismo intento (uno por minuto). */
    public function reenviarSegundoFactor(Request $request, SegundoFactorService $segundo, OtpService $otp)
    {
        $datos = $request->validate(['desafio' => 'required|string|max:100']);

        if (! $usuario = $segundo->usuarioDe($datos['desafio'])) {
            return response()->json(['message' => 'Tu inicio de sesión venció. Escribe tu contraseña de nuevo.', 'codigo' => 'desafio_vencido'], 401);
        }

        $otp->enviar($usuario, SegundoFactorService::PROPOSITO);

        return response()->json(['message' => 'Te enviamos un código nuevo.']);
    }

    private function hashDeRelleno(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }

    private function abrirSesion(Request $request, User $usuario)
    {
        Auth::login($usuario);
        $request->session()->regenerate();

        app(AuditoriaService::class)->registrar('AUDITORIA_AUTH_LOGIN', 'Login exitoso', [
            'usuario_id' => $usuario->id,
            'correo' => $usuario->correo,
            'ip' => $request->ip(),
        ], 'INFO');

        return response()->json([
            'message' => 'Inicio de sesión exitoso.',
            'user' => $usuario,
        ], 200);
    }

    /** Reenvía el código de activación. Responde igual exista o no la cuenta; solo se envía si sigue pendiente. */
    public function enviarCodigo(Request $request)
    {
        $correo = $request->validate(['correo' => ['bail', 'required', 'string', 'max:255', new CorreoConDominio]])['correo'];

        if ($espera = $this->codigos->reservarEnvio($correo, CodigoCuentaService::ACTIVACION)) {
            return response()->json($espera, 429);
        }

        $usuario = User::where('correo', $correo)->whereNull('correo_verificado_at')->first();
        if ($usuario) {
            $this->enviarCodigoPorCorreo($usuario, CodigoCuentaService::ACTIVACION);
        }

        return response()->json([
            'message' => 'Si la cuenta está pendiente de activar, te enviamos un código a tu correo.',
        ], 200);
    }

    /**
     * Activa una cuenta PENDIENTE. Nunca inicia sesión: después hay que entrar con correo y contraseña. Una cuenta ya
     * verificada (o inexistente) recibe la misma respuesta que un código equivocado.
     */
    public function verificarCodigo(Request $request)
    {
        $datos = $request->validate([
            'correo' => 'required|string|email|max:255',
            'codigo' => 'required|string|size:6',
        ]);

        $usuario = User::where('correo', $datos['correo'])->whereNull('correo_verificado_at')->first();

        if ($rechazo = $this->codigos->consumir($usuario, CodigoCuentaService::ACTIVACION, $datos['codigo'])) {
            return response()->json(['message' => $rechazo], 422);
        }

        $usuario->forceFill(['correo_verificado_at' => now()])->save();

        app(AuditoriaService::class)->registrar('AUDITORIA_AUTH_LOGIN', 'Cuenta activada con código', [
            'usuario_id' => $usuario->id,
            'ip' => $request->ip(),
        ], 'INFO');

        return response()->json([
            'message' => 'Cuenta verificada. Ya puedes iniciar sesión.',
        ], 200);
    }

    public function logout(Request $request)
    {
        // 🛡️ Capturado ANTES de Auth::logout(): una vez cerrada la sesión,
        // $request->user() ya no resuelve al usuario saliente.
        $usuario = $request->user();

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        app(AuditoriaService::class)->registrar('AUDITORIA_AUTH_LOGOUT', 'Logout', [
            'usuario_id' => $usuario?->id,
            'correo' => $usuario?->correo,
            'ip' => $request->ip(),
        ], 'INFO');

        return response()->json([
            'message' => 'Sesión cerrada correctamente.',
        ], 200);
    }

    public function user(Request $request)
    {
        return response()->json($request->user());
    }

    /** Responde igual exista o no la cuenta (mismo texto, mismo límite); el código solo sale si existe. */
    public function forgotPassword(Request $request)
    {
        $correo = $request->validate(['correo' => ['bail', 'required', 'string', 'max:255', new CorreoConDominio]])['correo'];

        if ($espera = $this->codigos->reservarEnvio($correo, CodigoCuentaService::RECUPERACION)) {
            return response()->json($espera, 429);
        }

        if ($usuario = User::where('correo', $correo)->first()) {
            $this->enviarCodigoPorCorreo($usuario, CodigoCuentaService::RECUPERACION);
        }

        return response()->json([
            'message' => 'Si el correo pertenece a una cuenta, te enviamos un código para restablecer la contraseña.',
        ], 200);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'correo' => 'required|string|email|max:255',
            'codigo' => 'required|string|size:6',
            'contrasena' => ['required', 'string', ...ReglasContrasena::reglas(), 'confirmed'],
        ], ReglasContrasena::mensajes() + [
            'contrasena.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $usuario = User::where('correo', $request->correo)->first();

        if ($rechazo = $this->codigos->consumir($usuario, CodigoCuentaService::RECUPERACION, (string) $request->codigo)) {
            return response()->json(['message' => $rechazo], 422);
        }

        // El cambio de hash cierra las demás sesiones (InvalidarSesionSiCambiaContrasena); aquí no se inicia ninguna.
        $usuario->contrasena = Hash::make($request->contrasena);
        $usuario->save();
        app(BloqueoCuentaService::class)->limpiar($usuario->correo);

        app(AuditoriaService::class)->registrar('AUDITORIA_AUTH_PASSWORD', 'Contraseña restablecida con código', [
            'usuario_id' => $usuario->id,
            'ip' => $request->ip(),
        ], 'INFO');

        return response()->json([
            'message' => 'Contraseña actualizada correctamente. Ya puedes iniciar sesión.',
        ], 200);
    }
}
