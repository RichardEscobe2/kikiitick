<?php

use App\Http\Controllers\AccesoController;
use App\Http\Controllers\AdminAuditoriaController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminSolicitudController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\CorteTaquillaController;
use App\Http\Controllers\DashboardOrganizadorController;
use App\Http\Controllers\DatosFiscalesController;
use App\Http\Controllers\DocumentoVentaController;
use App\Http\Controllers\EventoComercialController;
use App\Http\Controllers\EventoController;
use App\Http\Controllers\EventoPublicoController;
use App\Http\Controllers\ExpedienteController;
use App\Http\Controllers\LayoutRecintoController;
use App\Http\Controllers\NotificacionController; // <--- Controlador de Eventos
use App\Http\Controllers\PersonalAccesoController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\SeguridadCuentaController;
use App\Http\Controllers\SolicitudComentarioController;
use App\Http\Controllers\SolicitudDocumentoController;
use App\Http\Controllers\SolicitudOrganizadorController;
use App\Http\Controllers\SuscripcionController;
use App\Http\Controllers\TaquillaController;
use App\Http\Controllers\TeatroController;
use App\Http\Controllers\TelefonoController;
use App\Http\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// 1. RUTAS DE LA API
Route::prefix('api')->group(function () {

    // 📧 PROTECCIÓN DE SPAM DE CORREOS
    Route::middleware('throttle:correo-codigos')->group(function () {
        Route::post('/enviar-codigo', [AuthController::class, 'enviarCodigo']);
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    });

    // 📎 Descarga de documentos del expediente: sin sesión, protegida por la firma temporal del enlace.
    Route::get('/documentos-solicitud/{documento}/descargar', [SolicitudDocumentoController::class, 'descargar'])
        ->middleware(['signed', 'throttle:api-estandar'])->name('solicitud-documentos.descargar');

    // Descarga del archivo propuesto en un cambio de expediente (solo con enlace firmado).
    Route::get('/cambios-expediente/{cambio}/descargar', [ExpedienteController::class, 'descargar'])
        ->whereNumber('cambio')->middleware(['signed', 'throttle:api-estandar'])->name('cambios-expediente.descargar');

    // Webhook del bot de Telegram (público y sin CSRF; autenticado por la cabecera secreta).
    Route::post('/telegram/webhook', [TelefonoController::class, 'webhook'])->middleware('throttle:webhook-telegram');

    // 🗂️ Catálogos estáticos (categorías, fiscales, límites)
    Route::get('/catalogos', [CatalogoController::class, 'index'])->middleware('throttle:api-estandar');

    // 🔒 PROTECCIÓN ALTA — login/registro directo del cliente (límite ajustable por
    // entorno vía el rate limiter nombrado 'auth-throttle' en AppServiceProvider)
    Route::middleware('throttle:auth-throttle')->group(function () {
        Route::post('/registro', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    // 🔒 PROTECCIÓN ALTA — verificación OTP y recuperación de contraseña (límite fijo,
    // sin relajar en ningún entorno: son los endpoints más sensibles a fuerza bruta). Limitador con nombre
    // (5/min por IP+correo y 30/min por IP) para que su contador no se mezcle con el tráfico normal de la SPA.
    Route::middleware('throttle:otp-throttle')->group(function () {
        Route::post('/registro-organizador', [AuthController::class, 'registerOrganizador']);
        Route::post('/verificar-codigo', [AuthController::class, 'verificarCodigo']);
        Route::post('/login/segundo-factor', [AuthController::class, 'segundoFactor']);
        Route::post('/login/reenviar-codigo', [AuthController::class, 'reenviarSegundoFactor']);
        Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    });

    // 🛡️ PROTECCIÓN ESTÁNDAR
    Route::middleware('throttle:api-estandar')->group(function () {

        // Catálogo público de eventos activos (no archivados) y ficha de un evento: lista blanca de campos
        // (EventoPublicoResource). Ver EventoPublicoController para el porqué de las subconsultas correlacionadas.
        Route::get('/eventos', [EventoPublicoController::class, 'index']);
        Route::get('/eventos/{id}', [EventoPublicoController::class, 'show'])->whereNumber('id');

        // 🔹 NUEVA RUTA FASE 3: Mapa interactivo y disponibilidad del evento
        Route::get('/eventos/{id}/mapa', [EventoController::class, 'getMapaEvento']);
    });

    // 💳 WEBHOOK DE MERCADO PAGO (ruta pública: sin auth:sanctum ni CSRF — ver
    // bootstrap/app.php `preventRequestForgery(except: ...)`. La autenticidad se
    // verifica dentro del controlador vía firma HMAC, no vía middleware de sesión).
    Route::middleware('throttle:webhook-pagos')->group(function () {
        Route::post('/pagos/webhook', [CompraController::class, 'webhookMercadoPago']);
    });

    // 🛡️ RUTAS ADMINISTRATIVAS (RN-02: requieren sesión Sanctum + rol 'admin')
    Route::middleware(['auth:sanctum', 'rol:admin', 'throttle:api-estandar'])->prefix('admin')->group(function () {
        // Rutas de Administración
        Route::get('/usuarios', [AdminController::class, 'index']);
        Route::get('/usuarios/resumen', [AdminController::class, 'resumen']);
        Route::put('/usuarios/{id}/rol', [AdminController::class, 'cambiarRol']);
        Route::delete('/usuarios/{id}', [AdminController::class, 'destroy']);
        Route::put('/usuarios/{id}/contrasena', [AdminController::class, 'cambiarContrasena']);

        // 🧾 Contratación SaaS (renta anual por recinto): cotizar → contrato/pago → aprobación selectiva
        Route::get('/solicitudes-organizador', [AdminSolicitudController::class, 'index']);
        Route::get('/solicitudes-organizador/{id}', [AdminSolicitudController::class, 'show']);
        Route::put('/solicitudes-organizador/{id}/cotizar', [AdminSolicitudController::class, 'cotizar']);
        Route::put('/solicitudes-organizador/{id}/contrato', [AdminSolicitudController::class, 'contrato']);
        Route::put('/solicitudes-organizador/{id}/confirmar-pago', [AdminSolicitudController::class, 'confirmarPago']);
        Route::post('/solicitudes-organizador/{id}/documentos', [SolicitudDocumentoController::class, 'storeAdmin'])->name('admin.solicitudes.documentos.store');
        Route::get('/solicitudes-organizador/{id}/comentarios', [SolicitudComentarioController::class, 'index'])->name('admin.solicitudes.comentarios.index');
        Route::post('/solicitudes-organizador/{id}/comentarios', [SolicitudComentarioController::class, 'store'])->name('admin.solicitudes.comentarios.store')->middleware('throttle:aclaraciones');
        Route::put('/solicitud-documentos/{id}/verificar', [SolicitudDocumentoController::class, 'verificar']);
        Route::put('/solicitud-documentos/{id}/rechazar', [SolicitudDocumentoController::class, 'rechazar']);
        Route::put('/solicitudes-organizador/{id}/recintos/{recinto}/dictamen', [AdminSolicitudController::class, 'dictaminarRecinto'])->name('admin.solicitudes.recintos.dictamen');
        Route::put('/solicitudes-organizador/{id}/aprobar', [AdminSolicitudController::class, 'aprobar']);
        Route::put('/solicitudes-organizador/{id}/rechazar', [AdminSolicitudController::class, 'rechazar']);

        Route::get('/cambios-expediente', [ExpedienteController::class, 'pendientes']);
        Route::put('/cambios-expediente/{id}', [ExpedienteController::class, 'resolver'])->whereNumber('id');

        // Visor de auditoría (solo lectura del canal 'auditoria')
        Route::get('/auditoria', [AdminAuditoriaController::class, 'index']);
        Route::get('/auditoria/export', [AdminAuditoriaController::class, 'exportar']);
    });

    // 🔑 RUTAS AUTENTICADAS CON SANCTUM (cualquier usuario autenticado, sin restricción de rol)
    Route::middleware(['auth:sanctum', 'throttle:api-autenticada'])->group(function () {
        // 🏧 load('taquilla') es aditivo: solo agrega una clave anidada 'taquilla' al
        // JSON de siempre, para que Navbar.vue pueda mostrar "Caja: {nombre}" en el
        // badge de cajero sin una petición aparte. No afecta a ningún otro consumidor
        // de este endpoint (clientes/organizadores/admins simplemente reciben taquilla: null).
        Route::get('/user', function (Request $request) {
            return $request->user()->load('taquilla');
        });

        Route::post('/logout', [AuthController::class, 'logout']);

        // 🆕 Autoservicio de perfil: PATCH porque es una actualización PARCIAL
        // (nombre/teléfono/RFC) — nunca reemplaza el recurso completo (no toca
        // correo, contraseña ni rol). Cualquier rol autenticado puede editar
        // SU PROPIO perfil.
        Route::patch('/user/perfil', [UserController::class, 'actualizarPerfil']);
        Route::put('/user/contrasena', [UserController::class, 'cambiarContrasena'])->middleware('throttle:cambio-contrasena');
        Route::get('/perfil/datos-fiscales', [DatosFiscalesController::class, 'show']);
        Route::put('/perfil/datos-fiscales', [DatosFiscalesController::class, 'update']);

        // 🔐 Códigos de seguridad, teléfono verificado y expediente vigente del organizador
        Route::get('/perfil/seguridad', [SeguridadCuentaController::class, 'estado']);
        Route::post('/perfil/codigo', [SeguridadCuentaController::class, 'enviarCodigo'])->middleware('throttle:otp-throttle');
        Route::post('/perfil/telefono/iniciar-verificacion', [TelefonoController::class, 'iniciar'])->middleware('throttle:otp-throttle');
        Route::post('/perfil/telefono/confirmar-codigo', [TelefonoController::class, 'confirmar'])->middleware('throttle:otp-throttle');
        Route::post('/perfil/telefono/reenviar-codigo', [TelefonoController::class, 'reenviar'])->middleware('throttle:otp-throttle');
        Route::get('/perfil/telefono/estado', [TelefonoController::class, 'estado'])->middleware('throttle:api-estandar');
        Route::delete('/perfil/telefono', [TelefonoController::class, 'desvincular'])->middleware('throttle:otp-throttle');
        Route::get('/perfil/expediente', [ExpedienteController::class, 'show']);
        Route::post('/perfil/expediente/documento', [ExpedienteController::class, 'documento'])->middleware('throttle:cambio-contrasena');
        Route::post('/perfil/expediente/fiscales', [ExpedienteController::class, 'fiscales'])->middleware('throttle:cambio-contrasena');

        Route::get('/ventas/{id}/boletos.pdf', [DocumentoVentaController::class, 'boletos'])->whereNumber('id');
        Route::get('/ventas/{id}/prefactura.pdf', [DocumentoVentaController::class, 'prefactura'])->whereNumber('id');

        // 🆕 Auto-servicio: un 'cliente' ya autenticado pide convertirse en
        // organizador (a diferencia de /registro-organizador, que es para
        // invitados y crea cuenta + Teatro desde cero). Autorización por rol
        // dentro del controlador, mismo patrón que /boletos/comprar-pos arriba.
        Route::post('/solicitud-organizador', [SolicitudOrganizadorController::class, 'store']);
        Route::get('/solicitudes-organizador', [SolicitudOrganizadorController::class, 'index']);
        Route::get('/solicitudes-organizador/vigente', [SolicitudOrganizadorController::class, 'vigente']);
        Route::get('/solicitudes-organizador/datos-fiscales-vigentes', [SolicitudOrganizadorController::class, 'datosFiscalesVigentes']);
        Route::get('/solicitudes-organizador/{id}', [SolicitudOrganizadorController::class, 'show']);
        Route::post('/solicitudes-organizador/{id}/aceptar-cotizacion', [SolicitudOrganizadorController::class, 'aceptarCotizacion']);
        Route::post('/solicitudes-organizador/{id}/declinar-cotizacion', [SolicitudOrganizadorController::class, 'declinarCotizacion']);
        Route::post('/solicitudes-organizador/{id}/reportar-pago', [SolicitudOrganizadorController::class, 'reportarPago']);
        Route::get('/solicitudes-organizador/{id}/comentarios', [SolicitudComentarioController::class, 'index']);
        Route::post('/solicitudes-organizador/{id}/comentarios', [SolicitudComentarioController::class, 'store'])->middleware('throttle:aclaraciones');
        Route::get('/solicitudes-organizador/{id}/documentos', [SolicitudDocumentoController::class, 'index']);
        Route::post('/solicitudes-organizador/{id}/documentos', [SolicitudDocumentoController::class, 'store']);
        Route::get('/solicitudes-organizador/{id}/documentos/{documento}/enlace', [SolicitudDocumentoController::class, 'enlace']);

        // 🎫 Compra/reserva de boletos: acción de cualquier cliente autenticado
        // 🔔 Campana de notificaciones (RF-25): cada usuario solo ve las suyas
        Route::get('/notificaciones', [NotificacionController::class, 'index']);
        Route::post('/notificaciones/leer-todas', [NotificacionController::class, 'leerTodas']);
        Route::post('/notificaciones/{id}/leida', [NotificacionController::class, 'leida']);

        Route::get('/boletos/reserva-activa', [CompraController::class, 'reservaActiva']);
        Route::post('/boletos/reservar', [CompraController::class, 'reservarAsientos'])->middleware('throttle:checkout');
        Route::post('/boletos/comprar', [CompraController::class, 'procesarCompra'])->middleware('throttle:checkout');

        // 🏧 RF-10/RN-09: venta directa en taquilla. Autorización por rol (vendedor,
        // organizador, admin) se valida DENTRO del controlador, no vía route middleware,
        // porque ningún middleware de rol existente cubre esta combinación de 3 roles.
        Route::post('/boletos/comprar-pos', [CompraController::class, 'comprarPos'])->middleware(['rol:vendedor,organizador,admin', 'throttle:checkout']);
        Route::get('/pos/contexto', [PosController::class, 'contexto'])->middleware('rol:vendedor,organizador,admin');
        // RF-30: resumen de solo lectura del propio cajero (día natural). Sin parámetros de usuario ni de taquilla.
        Route::get('/pos/mis-ventas-hoy', [CorteTaquillaController::class, 'misVentasHoy'])->middleware('rol:vendedor');

        // 🧾 Detalle de orden para ConfirmacionCompra.vue / FichaOxxo.vue (autorización
        // por propiedad dentro del controlador)
        Route::get('/ventas/{id}', [CompraController::class, 'mostrarVenta']);

        // 🧪 Simulación de pago aprobado — SOLO fuera de producción (verificado dentro
        // del controlador), para probar el flujo de OXXO sin esperar el pago real.
        Route::post('/ventas/{id}/simular-pago', [CompraController::class, 'simularPago']);

        // 🎫 Historial de compras completadas del usuario, para "Mis Boletos"
        Route::get('/mis-boletos', [CompraController::class, 'misBoletos']);

        // 🚪 Control de acceso en puerta: rol (admin/organizador dueño/vendedor del dueño) se verifica en el controlador.
        Route::post('/accesos/validar', [AccesoController::class, 'validar'])->middleware('throttle:validar-acceso');
    });

    // 🏛️ RUTAS DE ORGANIZADOR (RN-02: requieren sesión Sanctum + rol 'organizador' aprobado, o admin)
    Route::middleware(['auth:sanctum', 'rol:organizador,admin', 'throttle:api-autenticada'])->group(function () {
        Route::get('/suscripcion', [SuscripcionController::class, 'show']);
        Route::get('/organizador/teatros', [TeatroController::class, 'index']);
        Route::post('/organizador/teatros', [TeatroController::class, 'store']);
        Route::put('/organizador/teatros/{id}', [TeatroController::class, 'update']);

        // 🧱 Plano físico versionado (sin zonas ni precios: eso es configuración de cada evento).
        Route::post('/organizador/layouts/previsualizar', [LayoutRecintoController::class, 'previsualizar']);
        Route::get('/organizador/teatros/{id}/layouts', [LayoutRecintoController::class, 'index']);
        Route::post('/organizador/teatros/{id}/layouts', [LayoutRecintoController::class, 'store']);
        Route::get('/organizador/layouts/{id}', [LayoutRecintoController::class, 'show']);
        Route::put('/organizador/layouts/{id}', [LayoutRecintoController::class, 'update']);
        Route::post('/organizador/layouts/{id}/publicar', [LayoutRecintoController::class, 'publicar']);
        Route::post('/organizador/layouts/{id}/clonar', [LayoutRecintoController::class, 'clonar']);
        Route::delete('/organizador/teatros/{id}', [TeatroController::class, 'destroy']);

        // 🎟️ EVENTOS
        Route::get('/organizador/eventos', [EventoController::class, 'index']);
        Route::post('/organizador/eventos', [EventoController::class, 'store']);
        Route::put('/organizador/eventos/{id}', [EventoController::class, 'update']);
        Route::delete('/organizador/eventos/{id}', [EventoController::class, 'destroy']);
        Route::patch('/organizador/eventos/{id}/estatus', [EventoController::class, 'cambiarEstatus']);
        Route::post('/organizador/eventos/{id}/cancelar', [EventoController::class, 'cancelar'])->middleware('throttle:api-estandar');

        // 💲 Configuración comercial del evento: zonas, tarifas, asignación sobre el plano y publicación.
        Route::get('/organizador/eventos/{id}/configuracion', [EventoComercialController::class, 'configuracion']);
        Route::get('/organizador/eventos/{id}/checklist', [EventoComercialController::class, 'checklist']);
        Route::post('/organizador/eventos/{id}/zonas', [EventoComercialController::class, 'crearZona']);
        Route::put('/organizador/eventos/{id}/zonas/asignacion', [EventoComercialController::class, 'asignar']);
        Route::put('/organizador/zonas-evento/{id}', [EventoComercialController::class, 'actualizarZona']);
        Route::delete('/organizador/zonas-evento/{id}', [EventoComercialController::class, 'eliminarZona']);
        Route::post('/organizador/eventos/{id}/publicar', [EventoComercialController::class, 'publicar']);
        Route::get('/organizador/dashboard', [DashboardOrganizadorController::class, 'resumen']);
        Route::get('/organizador/eventos/{id}/dashboard', [DashboardOrganizadorController::class, 'show']);
        Route::get('/organizador/eventos/{id}/dashboard/export', [DashboardOrganizadorController::class, 'exportar']);

        // 🏧 Gestión de taquillas y cajeros (Módulo 5, Fase 2) — mismo middleware
        // ['auth:sanctum', 'rol:organizador,admin'] de arriba (organizador aprobado o admin);
        // el ownership por recinto/organizador_padre_id se verifica dentro del
        // controlador (TaquillaController), igual que en TeatroController.
        // RF-31 / RN-29: cortes de caja. EXCLUSIVO del organizador (el efectivo es del recinto): `rol:organizador` deja fuera al admin.
        Route::get('/organizador/cortes-taquilla', [CorteTaquillaController::class, 'index'])->middleware('rol:organizador');
        Route::post('/organizador/cortes-taquilla', [CorteTaquillaController::class, 'store'])->middleware('rol:organizador');
        Route::get('/organizador/taquillas', [TaquillaController::class, 'index']);
        Route::post('/organizador/taquillas', [TaquillaController::class, 'store']);
        Route::put('/organizador/taquillas/{id}', [TaquillaController::class, 'update']);
        Route::get('/organizador/cajeros', [TaquillaController::class, 'indexCajeros']);
        Route::post('/organizador/cajeros', [TaquillaController::class, 'storeCajero']);
        Route::put('/organizador/cajeros/{id}', [TaquillaController::class, 'updateCajero']);
        Route::delete('/organizador/cajeros/{id}', [TaquillaController::class, 'destroyCajero']);
        Route::put('/organizador/cajeros/{id}/contrasena', [TaquillaController::class, 'resetPasswordCajero']);

        // 🚪 Personal de puerta (rol `acceso`) del organizador.
        Route::get('/organizador/personal-acceso', [PersonalAccesoController::class, 'index']);
        Route::post('/organizador/personal-acceso', [PersonalAccesoController::class, 'store']);
        Route::put('/organizador/personal-acceso/{id}', [PersonalAccesoController::class, 'update']);
        Route::put('/organizador/personal-acceso/{id}/contrasena', [PersonalAccesoController::class, 'resetPassword']);
    });
});

// 2. RUTA CATCH-ALL PARA VUE (SPA)
Route::get('/{any?}', function () {
    return view('welcome');
    // Una URL /api/* desconocida es un 404 JSON de la API, no el shell de la SPA (que devolvería 200 con HTML).
})->where('any', '^(?!api(/|$)).*$');
