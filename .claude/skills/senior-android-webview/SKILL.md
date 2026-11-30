---
name: senior-android-webview
description: Estándares de la app Android de KikiiTick (Kotlin, Material 3 y WebView avanzado) que envuelve la web. Úsala al crear o modificar el proyecto Android, el puente window.KikiiTickNative, deep links, pagos en Custom Tabs, cámara, descargas o la compilación en Fedora.
---

# Senior Android Developer · KikiiTick WebView

La web (Vue) es la interfaz; la app aporta lo nativo. El contrato con la web está en la skill `mobile-frontend-architect` §6.

## 0. Entorno local (Fedora)
- Android Studio en `/opt/android-studio`; JDK **JBR 21**: `export JAVA_HOME=/opt/android-studio/jbr`.
- SDK en `~/Android/Sdk` (instalada la plataforma `android-35`; build-tools 35 y 37). `compileSdk`/`targetSdk` 35 salvo que se instale otra.
- Compilar: `JAVA_HOME=/opt/android-studio/jbr ./gradlew :app:assembleDebug`; pruebas `./gradlew test`; análisis `./gradlew lint`.
- No versionar `local.properties`, keystores ni contraseñas de firma.

## 1. WebView inmersivo
- `settings.userAgentString = settings.userAgentString + " KikiiTickAndroidApp"`.
- `javaScriptEnabled = true`, `domStorageEnabled = true`, `mediaPlaybackRequiresUserGesture = false`.
- Sesión Sanctum: `CookieManager.getInstance().setAcceptCookie(true)` y `setAcceptThirdPartyCookies(webView, true)`; `flush()` en `onPause`. **Nunca `false`**: aunque el WebView nunca navega a otro origen (los pagos y enlaces externos se abren en una pestaña personalizada, nunca en un iframe), algunas versiones del WebView del sistema tratan la cookie de sesión que fija un `fetch`/XHR de la SPA como «de terceros» y la descartan con `false` — el login success pero cada petición siguiente responde 401 como invitado (regresión real del 2026-11-30, cubierta por `CookiesSesionTest.kt`).
- Endurecimiento: `allowFileAccess = false`, `allowContentAccess = false`, `mixedContentMode = MIXED_CONTENT_NEVER_ALLOW`, sin `onReceivedSslError { proceed() }`, `WebView.setWebContentsDebuggingEnabled` solo en debug, `usesCleartextTraffic="false"`.
- `enableEdgeToEdge()` y `WindowInsets`: aplicar los márgenes de barras de sistema, recorte y teclado al contenedor para que no tapen la interfaz (no duplicarlos con `env(safe-area-inset-*)`: si el contenedor ya los consume, la web recibe 0).
- La URL base sale de `BuildConfig` (hoy `https://3.23.60.142.sslip.io`); nunca repetida por el código.

## 2. Navegación y ciclo de vida
- `onBackPressedDispatcher`: si `webView.canGoBack()` → `goBack()`; si no, cerrar.
- `saveState`/`restoreState`; el WebView se destruye en `onDestroy`.
- Sin conexión o error del marco principal (`onReceivedError` con `isForMainFrame`): pantalla nativa Material 3 con «Reintentar».
- `SwipeRefreshLayout` habilitado **solo** con `webView.scrollY == 0`; desactivarlo en pantallas con desplazamiento interno (mapa de asientos, taquilla, editor de planos, escáner) y mientras haya un diálogo u hoja abiertos (`[role=dialog]`).

## 3. Enlaces, pagos y puente
- `shouldOverrideUrlLoading`: solo el host de KikiiTick se queda en el WebView. `mercadopago.com`, `mercadopago.com.mx` y `mercadolibre.com` (comparar el **host** exacto o sufijo con punto, nunca `contains`) se abren en **Chrome Custom Tabs** o en la app de Mercado Pago. `tel:`, `mailto:` y mapas → intent externo. Todo lo demás, navegador.
- Retorno: **App Link** verificado `https://<dominio>/confirmacion/{id}` (requiere `/.well-known/assetlinks.json` en el servidor) y esquema `kikiitick://pago-retorno?orden={id}`. El enlace solo navega: el estado del pago **siempre** lo confirma el servidor. Validar que `orden` sea numérico.
- Mercado Pago exige `back_urls` https: usar el esquema propio como `back_url` requiere una página puente en la web.
- Puente `addJavascriptInterface(puente, "KikiiTickNative")`. **La web llama a los nombres en español** `vibrar(String)`, `compartir(String, String)` y `abrirEnlaceExterno(String)`; se exponen además `vibrate()`, `shareText(String, String, String)`, `openExternalUrl(String)` y `setQrBrightness(Boolean)`. `abrirEscaner()` solo se declara si existe un escáner nativo: sin él la web usa la cámara. Registrarlo únicamente porque el WebView no carga orígenes ajenos; cada método valida sus argumentos y se ejecuta en el hilo principal. Respuestas con `evaluateJavascript` escapando con `JSONObject.quote`.
- El dominio actual depende de la IP: si cambia, cambian URL base, App Links y filtros.

## 4. Permisos nativos
- `CAMERA` en tiempo de ejecución. En `WebChromeClient.onPermissionRequest` conceder **solo** `RESOURCE_VIDEO_CAPTURE` y **solo** al origen de KikiiTick; si el usuario lo niega, `deny()` (la web ofrece captura manual).
- Descargas (boletos, cortes, CSV): `setDownloadListener` + `DownloadManager` con la cabecera `Cookie` de la sesión, nombre saneado y destino `Downloads`. `blob:` no funciona con `DownloadManager`: pasar por el puente o descargar desde una URL https.
- `DownloadManager` no envía `Referer`: Sanctum solo reconoce la cookie de sesión si la petición lo lleva (o `Origin`). Añadirlo en las descargas del propio dominio.
- Un `<input type="file">` no hace nada sin `WebChromeClient.onShowFileChooser`: implementarlo (documentos y portadas), traduciendo `accept` a tipos MIME y devolviendo `null` al cancelar.
- Almacenamiento: solo `WRITE_EXTERNAL_STORAGE` con `maxSdkVersion="28"` para guardar en Descargas en Android 8 y 9. Nada de contactos.

### 4.1 Geolocalización nativa para el selector de ubicación (obligatorio)
- La hoja de ubicación de la web (`movil/SelectorUbicacion.vue`, «LocationBottomSheet») usa `navigator.geolocation`.
- Declarar `<uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />` (**solo** ubicación aproximada; nunca `FINE` ni en segundo plano) y `uses-feature` de ubicación con `required="false"`.
- `webSettings.setGeolocationEnabled(true)` y `WebChromeClient.onGeolocationPermissionsShowPrompt(origin, callback)`: pedir el permiso en ejecución con `ActivityResultContracts.RequestPermission` y responder `callback.invoke(origin, concedido, false)` **únicamente** al origen confiable (`BuildConfig.URL_BASE`, hoy `https://3.23.60.142.sslip.io`); cualquier otro origen recibe `false` sin preguntar.

### 4.2 Brillo máximo temporal para boletos QR (obligatorio)
- Puente `setQrBrightness(enabled: Boolean)`: en `runOnUiThread`, `window.attributes = window.attributes.apply { screenBrightness = if (enabled) 1.0f else WindowManager.LayoutParams.BRIGHTNESS_OVERRIDE_NONE }`.
- Es **temporal**: se restablece al cambiar de página y al salir de la pantalla del QR. No usa `WRITE_SETTINGS` ni cambia el brillo del sistema.
- La web aún no lo llama: la app observa la página y lo activa cuando hay un QR visible (`img[alt^="Código QR"]`).

## 4.3 Bienvenida de primera apertura (obligatorio)
- Se muestra una sola vez (`SharedPreferences` `kikiitick_onboarding_v1_done`) como capa **sobre el WebView ya cargando**, y se retira con un fundido.
- Orden: aviso de privacidad (aceptar todas / solo esenciales / configurar) → 3 diapositivas en `ViewPager2` con «Saltar» y puntos → ubicación. En privacidad y permisos no se avanza deslizando.
- Cada permiso se explica **antes** del diálogo del sistema y ofrece una salida («Ahora no», «Elegir ciudad manualmente»). La app no envía notificaciones: no declares ni pidas `POST_NOTIFICATIONS`.
- Identidad propia de KikiiTick (índigo y violeta); ilustraciones vectoriales dibujadas en la app, animadas solo si el sistema tiene animaciones activas.
- No prometas lo que no existe. En el paso de privacidad, la nota abre `/privacidad` en el navegador.
- El consentimiento nativo es la fuente en la app: puente `consentimientoCookies()` / `guardarConsentimiento()`.

## 5. Antes de entregar
La publicación usa `./gradlew assembleRelease` con la firma de `~/Documentos/kikiitick_credenciales/android_firma.properties` (fuera de Git); su huella es la de `assetlinks.json`.
Compila `assembleDebug`, pasa `lint`, y prueba en emulador o equipo: inicio de sesión persistente, botón atrás, sin conexión, pago de prueba con retorno, cámara concedida y negada, y rotación.
