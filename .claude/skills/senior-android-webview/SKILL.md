---
name: senior-android-webview
description: Estándares de la app Android de KikiiTick (Kotlin, Material 3 y WebView avanzado) que envuelve la web. Úsala al crear o modificar el proyecto Android, el puente window.KikiiTickNative, deep links, pagos en Custom Tabs, cámara, descargas o la compilación en Fedora.
---

# Senior Android Developer · KikiiTick WebView

La web (Vue) es la interfaz; la app aporta lo nativo. El contrato con la web está en la skill `mobile-frontend-architect` §5.

## 0. Entorno local (Fedora)
- Android Studio en `/opt/android-studio`; JDK **JBR 21**: `export JAVA_HOME=/opt/android-studio/jbr`.
- SDK en `~/Android/Sdk` (instalada la plataforma `android-35`; build-tools 35 y 37). `compileSdk`/`targetSdk` 35 salvo que se instale otra.
- Compilar: `JAVA_HOME=/opt/android-studio/jbr ./gradlew :app:assembleDebug`; pruebas `./gradlew test`; análisis `./gradlew lint`.
- No versionar `local.properties`, keystores ni contraseñas de firma.

## 1. WebView inmersivo
- `settings.userAgentString = settings.userAgentString + " KikiiTickAndroidApp"`.
- `javaScriptEnabled = true`, `domStorageEnabled = true`, `mediaPlaybackRequiresUserGesture = false`.
- Sesión Sanctum: `CookieManager.getInstance().setAcceptCookie(true)` y `setAcceptThirdPartyCookies(webView, true)`; `flush()` en `onPause`.
- Endurecimiento: `allowFileAccess = false`, `allowContentAccess = false`, `mixedContentMode = MIXED_CONTENT_NEVER_ALLOW`, sin `onReceivedSslError { proceed() }`, `WebView.setWebContentsDebuggingEnabled` solo en debug, `usesCleartextTraffic="false"`.
- `enableEdgeToEdge()` y `WindowInsets`: aplicar los márgenes de barras de sistema, recorte y teclado al contenedor para que no tapen la interfaz (no duplicarlos con `env(safe-area-inset-*)`: si el contenedor ya los consume, la web recibe 0).
- La URL base sale de `BuildConfig` (hoy `https://3.23.60.142.sslip.io`); nunca repetida por el código.

## 2. Navegación y ciclo de vida
- `onBackPressedDispatcher`: si `webView.canGoBack()` → `goBack()`; si no, cerrar.
- `saveState`/`restoreState`; el WebView se destruye en `onDestroy`.
- Sin conexión o error del marco principal (`onReceivedError` con `isForMainFrame`): pantalla nativa Material 3 con «Reintentar».
- `SwipeRefreshLayout` habilitado **solo** con `webView.scrollY == 0`; desactivarlo en pantallas con desplazamiento interno (mapa de asientos).

## 3. Enlaces, pagos y puente
- `shouldOverrideUrlLoading`: solo el host de KikiiTick se queda en el WebView. `mercadopago.com`, `mercadopago.com.mx` y `mercadolibre.com` (comparar el **host** exacto o sufijo con punto, nunca `contains`) se abren en **Chrome Custom Tabs** o en la app de Mercado Pago. `tel:`, `mailto:` y mapas → intent externo. Todo lo demás, navegador.
- Retorno: **App Link** verificado `https://<dominio>/confirmacion/{id}` (requiere `/.well-known/assetlinks.json` en el servidor) y esquema `kikiitick://pago-retorno?orden={id}`. El enlace solo navega: el estado del pago **siempre** lo confirma el servidor. Validar que `orden` sea numérico.
- Mercado Pago exige `back_urls` https: usar el esquema propio como `back_url` requiere una página puente en la web.
- Puente `addJavascriptInterface(puente, "KikiiTickNative")`: métodos `vibrar(String)`, `compartir(String, String)`, `abrirEscaner()`, `abrirEnlaceExterno(String)`. Registrarlo únicamente porque el WebView no carga orígenes ajenos; cada método valida sus argumentos y se ejecuta en el hilo principal. Respuestas con `evaluateJavascript` escapando con `JSONObject.quote`.
- El dominio actual depende de la IP: si cambia, cambian URL base, App Links y filtros.

## 4. Permisos nativos
- `CAMERA` en tiempo de ejecución. En `WebChromeClient.onPermissionRequest` conceder **solo** `RESOURCE_VIDEO_CAPTURE` y **solo** al origen de KikiiTick; si el usuario lo niega, `deny()` (la web ofrece captura manual).
- Descargas (boletos, cortes, CSV): `setDownloadListener` + `DownloadManager` con la cabecera `Cookie` de la sesión, nombre saneado y destino `Downloads`. `blob:` no funciona con `DownloadManager`: pasar por el puente o descargar desde una URL https.
- No pedir permisos de almacenamiento, ubicación ni contactos.

## 5. Antes de entregar
Compila `assembleDebug`, pasa `lint`, y prueba en emulador o equipo: inicio de sesión persistente, botón atrás, sin conexión, pago de prueba con retorno, cámara concedida y negada, y rotación.
