---
name: mobile-frontend-architect
description: Estándares obligatorios de interfaz móvil y WebView de KikiiTick (Vue 3 + Tailwind 4). Úsala SIEMPRE que crees o cambies algo en resources/js o resources/css que se vea en pantallas menores de 768 px o dentro de la app Android (KikiiTickAndroidApp): navegación, listas, asientos, checkout, boletos, paneles o el puente nativo.
---

# Senior Mobile Frontend & UI/UX Architect · KikiiTick

Complementa `vue-best-practices`. El proyecto usa **JavaScript** con `<script setup>` (no migres a TypeScript), nombres en **español** y los tokens de `resources/css/app.css`.

## 1. Móvil y escritorio estrictamente separados
- **Móvil** = ancho `< 768px` **o** UserAgent con `KikiiTickAndroidApp` (aunque sea una tableta). Una sola fuente: `composables/useDispositivo.js` (`useEsMovil()`, `esApp()`); `app.js` añade `html.app-android`.
- En CSS usa la variante `escritorio:` (≥ 768 px y fuera de la app). Marco de la app (barras, pie, CTA): `escritorio:hidden` o `hidden escritorio:block`, no `md:`.
- **La vista de escritorio no cambia.** Estructura distinta (tabla ↔ tarjetas, panel ↔ hoja) = `v-if="esMovil"` / `v-else`, nunca dos copias del DOM ocultas con CSS: duplica `id`, `data-testid` y lectores de pantalla.
- En móvil no hay menú hamburguesa ni pie extenso.

## 2. Navegación por rol
- **Barra inferior** (`Components/BottomTabBar.vue`, datos en `config/navMovil.js`): `fixed bottom-0 inset-x-0`, `pb-[env(safe-area-inset-bottom)]`, `backdrop-blur-md`, **máximo 5** pestañas, icono + texto, `aria-current="page"` en la activa. Un juego por rol: invitado, cliente, organizador, vendedor (cajero), acceso (puerta) y admin. El menú ofrece; el permiso lo sigue decidiendo el servidor.
- **Cliente: exactamente 3 pestañas, `Explorar`, `Boletos` y `Perfil`.** «Solicitar ser organizador» y «Mis solicitudes» se ofrecen en una tarjeta de filas con «›» dentro de `Perfil`; sus pantallas mantienen activa la pestaña `Perfil` y muestran «←», que sin historial regresa a `Perfil`.
- Se oculta en pantallas inmersivas con barra de acción propia (`meta.sinBarra: true`: evento, pago y venta en taquilla). El layout reserva su altura con la clase `con-barra-inferior`.
- **Barra superior** `h-14 sticky top-0`: en subvistas muestra botón «Regresar» (←) de 44×44 y el título (`meta.tituloMovil`); en las raíces de cada pestaña, el título de la vista. La portada (`/`) muestra el selector de ubicación (ver 5.6).

## 3. Patrones obligatorios
- **Prohibidas las tablas en móvil.** `ui/DataTable.vue` ya pinta tarjetas; una tabla hecha a mano necesita su lista de tarjetas con `v-if="esMovil"`.
- Áreas táctiles de **44×44 px** como mínimo (`min-h-11 min-w-11`). Nada con scroll horizontal de página entre 320 y 767 px.
- Asientos y pago: **barra CTA fija** inferior (`movil/BarraAccion.vue`) con total y acción principal; el desglose va en una **hoja inferior** (`ui/ModalBase.vue`, que en móvil sube desde abajo).
- *Mis boletos* como **pase digital**: QR grande (≥ 240 px) oscuro sobre blanco también en tema oscuro, evento, fecha, zona, fila y asiento sin desplazamiento horizontal, y «Compartir».
- Física nativa: `overscroll-behavior-y: none`, `-webkit-tap-highlight-color: transparent`, **`font-size: 16px` mínimo en campos** (evita el zoom del WebView) y `env(safe-area-inset-*)` en todo lo fijo.

## 4. Acabado de app nativa (calidad obligatoria)
Respeta la identidad (tokens, tipografía), la estructura y las funciones reales del proyecto; no copies flujos de otras plataformas ni inventes datos o filtros que el servidor no respalde.

**Listas sin aspecto de tabla.** Nada de renglones «Etiqueta: valor» repetidos. Cada elemento es una `movil/FilaCompacta.vue`: avatar o icono circular, título en negrita, **subtítulo truncado a una línea**, insignias en línea y, a la derecha, un valor, un «›» o el menú «⋯». Las acciones se abren en `movil/HojaAcciones.vue` (hoja inferior), nunca como fila de botones. Con `ui/DataTable.vue` usa la ranura `fila-movil`. La acción destructiva va al final, en rojo y con confirmación.

**Jerarquía.** La barra superior muestra el **título de la vista activa** (`meta.tituloMovil`), con «←» en subvistas; en la portada (`/`), la ubicación. El `h1` repetido se marca `titulo-pagina` (en móvil queda solo para lectores de pantalla). La portada del cliente: búsqueda rápida, chips, tarjetas compactas y toque directo al mapa; sin bloques promocionales largos.

**Sensación y estados.**
- Carga: `ui/Esqueleto.vue` (`tipo`: lista, tarjetas, detalle, mapa) con el texto accesible; en escritorio conserva el texto.
- Vacío: `ui/EmptyState.vue` con icono, explicación y **una acción clara** («Limpiar filtros», «Explorar eventos»).
- Toque: la regla global aplica `active:scale` y 150 ms a botones y enlaces; no la dupliques. Entradas de vista y hojas: ver 5.15. Respeta `prefers-reduced-motion`.
- Salida a la pasarela: `movil/TransicionPago.vue` a pantalla completa con total, estado y salida de emergencia. Nunca una pantalla en blanco ni un estado de pago inventado: lo confirma el servidor.

## 5. Reglas obligatorias de producto móvil

### 5.1 Cero filas de filtros apiladas (buscador + hoja de filtros)
- **Prohibido** apilar dos o más filas de píldoras bajo el buscador. Toda pantalla con búsqueda y filtros usa **solo** `movil/BarraFiltros.vue`: buscador `flex-1` instantáneo con «✕», y a su lado el botón «Filtros» (`h-11 px-3.5 rounded-2xl`, icono de sliders y **contador** de filtros activos).
- «Filtros» abre una hoja inferior con grupos claros (Fecha, Ciudad, Categoría, Rol, Estado, Ordenar por), «Limpiar todo» y el botón principal «Ver N resultados» con el número real. Los filtros se aplican al tocarlos.
- Ofrece «Ordenar por» solo si puede cumplirse (listas completas en el cliente, o con parámetro del servidor). Nunca ordenes solo la página visible de una lista paginada.

### 5.2 Cero desbordamiento horizontal
- Ninguna tarjeta, lista de documentos o detalle provoca scroll horizontal a 360 ni 390 px.
- Nombres de archivo, correos, folios y UUID van en un contenedor `min-w-0 flex-1` con `truncate` o `line-clamp-1` (y `title` con el valor completo), junto a botones de ver y descargar de 44×44.

### 5.3 Pantallas de app, no páginas web
- Contenido útil en el primer pantallazo: sin bloques decorativos, pies corporativos ni formularios largos con etiquetas repetidas (agrupa en secciones plegables u hojas).
- Acciones secundarias y menús «⋯» en hoja inferior que se cierra arrastrando hacia abajo, con «✕» o tocando fuera; esqueletos proporcionales al componente real; `active:scale` y 44×44.
- Formularios: campos de 16 px o más, `type`/`inputmode`/`autocomplete` correctos, error junto al campo y acción principal visible sobre el teclado.

### 5.4 Honestidad de la interfaz
- No muestres como certificado, enviado o verificado lo que el sistema no puede demostrar. Si un canal (correo, Telegram) no está configurado, dilo.

### 5.5 Navegación sin duplicados (fuente única)
- **Prohibido** repetir una acción de navegación o autenticación en la barra superior (`movil/BarraSuperior.vue`) y en la inferior (`BottomTabBar.vue`).
- Sin sesión, «Ingresar» y «Registrarme» viven **solo** en la barra inferior: la superior no pinta otro botón de ingreso. En las pantallas sin barra (`meta.sinBarra`) el ingreso se pide en el momento de la acción (modal de acceso).
- Con sesión, en móvil no hay menú de cuenta arriba: «Perfil» es su único lugar. Los destinos del rol que no caben en la barra inferior y «Cerrar sesión» se ofrecen dentro de `Perfil`. Antes de quitar un acceso, comprueba que siga alcanzable.
- A la derecha de la barra superior van utilidades compactas de 44×44 (tema claro/oscuro y, con sesión, la campana con su contador) y, si la vista la declara, **una** acción principal (ver 5.10).

### 5.6 Contexto geográfico nativo (ubicación en la cabecera)
- En una app de descubrimiento la ciudad es un **filtro primario de contexto**: vive en la cabecera de la portada (`movil/SelectorUbicacion.vue`: pin, ciudad truncada, chevron) y abre su propia hoja inferior.
- La hoja ofrece «Usar mi ubicación actual» y la lista (filas de 48 px o más) encabezada por «Todas las ciudades», con las ciudades de los eventos activos, su conteo y una marca en la elegida.
- Una sola fuente de verdad (`composables/useUbicacion.js`, clave `kikiitick_selected_city`): cabecera, hoja de filtros y cartelera reflejan siempre la misma ciudad. Escritorio no lee esa preferencia.
- La posición se compara **en el dispositivo** (`utils/ciudades.js`); no se envía ni se guarda. Un permiso negado, un WebView sin soporte o no tener eventos cerca producen un aviso claro y la lista sigue disponible. Requiere `Permissions-Policy: geolocation=(self)`.

### 5.7 Selectores fijos: control segmentado, nunca carrusel
- **Prohibidos los carruseles horizontales** (píldoras deslizables) para selectores de **2 a 4 pestañas fijas**: usa `ui/ControlSegmentado.vue`, columnas iguales (`grid-cols-2/3/4`) a todo el ancho dentro de un contenedor redondeado, 44 px de alto y etiquetas cortas (p. ej. «Próximos (2)», «Pasados (0)», «Pendientes (1)»).
- Muestra siempre todas las opciones, aunque su conteo sea 0, y comprueba a 360 px que ninguna etiqueta se recorte. Con 5 o más opciones o listas dinámicas, usa la hoja de filtros.

### 5.8 Paneles ejecutivos (indicadores en móvil)
- No apiles una tarjeta grande por indicador. Orden: periodo rápido + «Filtros» en una fila; **una** tarjeta protagonista (cifra en `text-3xl`) con 3 datos de apoyo; métricas secundarias en `grid-cols-2 gap-3`; comparativas relacionadas dentro de una sola tarjeta con columnas.
- Todo porcentaje de ocupación o avance lleva `ui/BarraProgreso.vue`. No omitas cifras que el panel de escritorio sí muestra.
- En escritorio, los filtros viven en una sola barra de control: periodos rápidos, campos con la etiqueta arriba y la misma altura, acción principal y «Limpiar filtros».

### 5.9 Cero formularios de creación apilados en vistas de gestión
- En las pantallas móviles de administración y operación (p. ej. *Taquillas y Cajeros*) la vista principal es el **listado limpio y accionable**. Los formularios de alta y edición viven en una **hoja inferior** (`ui/ModalBase.vue`) que abre un botón «+» (`movil/BotonFlotante.vue`), nunca abiertos encima de la lista.
- El envío va en el pie de la hoja; los errores del servidor se muestran dentro de ella. Lo que solo se muestra una vez (contraseña temporal) queda visible en la lista, con «Copiar», hasta que la persona lo cierre.
- Cada fila ofrece sus acciones con «⋯» en hoja inferior: sin `<select>` ni botones pequeños dentro de la fila. Las acciones destructivas o que cambian credenciales piden confirmación.

### 5.10 Acción primaria integrada y alternancia Filas / Cuadrícula
- **Prohibido** un botón primario solitario ocupando una fila sobre el buscador: decláralo en `meta.accionMovil` (se pinta en la barra superior) o usa el botón flotante.
- En catálogos visuales, buscador, «Filtros» y el interruptor Filas/Cuadrícula (44×44) comparten **una sola fila** (ranura `acciones` de `BarraFiltros`). La preferencia se recuerda en `localStorage`.
- La cuadrícula usa `grid-cols-2 gap-3`: portada 4:3, estado flotante, título en 2 líneas, fecha corta, ocupación y toda la tarjeta abre la hoja de acciones.

### 5.11 Arquitectura de Perfil Nativo y Master-Detail
Vale para **escritorio y móvil/app** (excepción a «la vista de escritorio no cambia»). Prohibido: una columna angosta centrada con vacío a los lados, modales o hojas inferiores para los formularios de perfil (salvo la edición del expediente, 5.16), y varios formularios abiertos a la vez. Las secciones se definen una sola vez (`config/perfil.js`) y cada una tiene su ruta (`/perfil/{datos|seguridad|fiscales|expediente|compras}`), con sus roles.

**Móvil / App Android (`< 768px`): Profile Hero + sub-pantallas drill-down**
- La raíz (`/perfil`) tiene una **cabecera visual de cuenta** (`perfil/HeroCuenta.vue`: avatar de `72px` —iniciales de 64 px con borde de marca—, nombre, correo, insignias de rol y verificación) y una **banda de 2–3 tarjetas métricas tocables** según el rol, con datos reales («…» mientras cargan, «—» si fallan).
- Debajo, grupos de filas estilo iOS/Material 3 (`min-h-[56px]`, icono en contenedor redondeado de color suave, título, subtítulo dinámico, «›») y «Cerrar sesión».
- Tocar una opción abre una **sub-pantalla a pantalla completa**: oculta el menú raíz y la barra inferior (`meta.sinBarra`), usa la barra superior fija con «←» y el título de la sección (el gesto/botón «Atrás» regresa), entra con `entrada-lateral` (150 ms) y fija la acción principal al pie con `perfil/AccionesFormulario.vue`.

**Escritorio (`>= 768px`): maestro-detalle en 2 columnas**
- Contenedor `max-w-5xl`: **panel lateral `w-80`** (`perfil/MenuLateral.vue`: identidad con fondo de marca, menú vertical con fondo tintado y barra en la sección activa, accesos del rol y «Cerrar sesión» separado) + **panel de contenido `flex-1`**.
- La sección activa se pinta a la derecha (por defecto, datos personales) con encabezado descriptivo, insignias de estado reales y campos en `lg:grid-cols-2`.

- **Cliente:** «Solicitar ser organizador» y «Mis solicitudes» son pestañas del panel (`/perfil/solicitar-organizador[/recintos]`, `/perfil/mis-solicitudes[/:id]`), no accesos externos. Reutilizan las pantallas de `Views/solicitud/` (navegan con `useRutasSolicitud()` y omiten su encabezado dentro del panel). En móvil/app esas rutas redirigen a `/solicitud/nueva` y `/mis-solicitudes`, que siguen vigentes.

**Siempre:** las acciones que cambian credenciales usan un flujo por pasos (contraseña: pedir código OTP → confirmar) y el código nunca llega en la respuesta del API.

### 5.12 Flujo de compra enfocado y sin scroll confuso (evento y pago)
Solo móvil y app; escritorio no cambia.
- **Evento:** prohibido apilar en un solo scroll la descripción, los metadatos, el plano, la leyenda y el recinto (arrastrar el plano choca con el scroll de página). La ruta declara `meta.pantallaFija` (el layout mide exactamente `100dvh` y cada panel resuelve su propio desplazamiento).
  - Cabecera compacta (portada 64×64, título, fecha corta, recinto). Sin «Todos los eventos»: ya está el «←» de la barra superior.
  - `ui/ControlSegmentado.vue` en dos columnas: **Asientos** (por defecto) e **Información**.
  - Asientos: `SeatMap compacto` ocupa el alto restante, con `−`, porcentaje, `+` y «Ver todo», y una leyenda de zonas (color y precio) cuyas píldoras resaltan esa zona.
  - **Escenario arquitectónico:** nunca como celdas con forma de butaca. Frontal: franja delgada y curva (menos de media fila) con «ESCENARIO» en mayúsculas pequeñas y espaciadas. Al alejar, alto y letra compensan la escala para que el rótulo siga legible (≈ 7 px en pantalla). Arena 360°: un bloque central continuo y tenue, con una sola etiqueta, en su posición real.
  - **Encuadre inicial (móvil, comprador y taquilla):** el plano abre ajustado al ancho (sin recortes y a 100 % como máximo), con el escenario y las primeras filas a la vista. Para tocar con comodidad se acerca con `+`; «Ver todo» ajusta ancho y alto.
  - Información: portada completa, categoría y clasificación, datos, «Acerca del evento», dirección, taquilla y «Ver en mapa».
  - La barra inferior fija (asientos, «Ver desglose», total y «Reservar y pagar») se mantiene.
- **Pago:** toda la decisión cabe en **un viewport sin scroll** sobre la barra fija: paso compacto (`Asientos ✓ → Pago → Listo`), temporizador delgado con barra de avance, tarjeta del pedido con los boletos en un **acordeón cerrado**, métodos en dos tarjetas (`grid-cols-2`, una línea de apoyo) y «Requiero factura» con el RFC configurado o un acceso para capturarlo **en una hoja**, sin salir del pago ni perder la reserva. Sin «Volver al evento» repetido.

### 5.13 Recintos en vista compacta (zero tedious scroll)
- Prohibidas las tarjetas gigantes con la suscripción desplegada y un «Editar plano» a todo el ancho por recinto.
- Suscripción: franja de 1–2 líneas (estado, días restantes, comisión) con «Ver detalles» para monto y vigencia.
- «Solicitar ampliación» va en la barra superior (`meta.accionMovil`, «+ Ampliar»).
- Encabezado «Tus recintos (N)», buscador solo con más de 3, y **una fila por recinto** (menos de la mitad del alto de la tarjeta): icono, nombre, dirección en una línea, tipo y estado del plano, butacas y eventos, y toda la fila abre el editor del plano.

### 5.14 Consentimiento de privacidad y cookies (escritorio, móvil y app)
- Fuente única `composables/useConsentimiento.js` (clave `kikiitick_cookie_consent`): `esenciales` siempre activas, `preferencias` (ciudad y vista elegidas) y `analitica`.
- `privacidad/CookieConsentBanner.vue`: tarjeta no bloqueante con «Aceptar todas», «Solo esenciales» y «Configurar» (interruptores y «Guardar selección»). Abajo y sobre la barra inferior; en pantallas con barra de acción propia, arriba, para no tapar «Pagar»; en acceso, registro y recuperación desde el teléfono va dentro de la página, debajo de la tarjeta (`meta.avisoEnTarjeta`), nunca flotando sobre el formulario.
- La elección **se cumple**: sin `preferencias` no se guarda la ciudad ni la vista (y se borran las guardadas). No afirmes que hay analítica: hoy no existe.
- Reabrible desde «Preferencias de cookies» (pie de escritorio, «Mi perfil» y acceso).
- En la app manda el consentimiento nativo (`consentimientoCookies()`): la web **no** vuelve a preguntar y devuelve los cambios con `guardarConsentimiento()`.
- La sesión y la protección CSRF no dependen de esta elección.

### 5.15 Sistema visual y movimiento
- Tipografía `Plus Jakarta Sans` (autohospedada por Vite), suavizado, títulos con `tracking-tight` y **cifras tabulares** en todo el cuerpo.
- Superficies por elevación sutil y bordes de 1 px (claro: gris pizarra; oscuro: `#111322` / `#181B2E` con blanco al 7–9 %). Evita cajas con borde dentro de cajas.
- Movimiento de 150–220 ms con `cubic-bezier(0.16, 1, 0.3, 1)`: clase `aparece` para pestañas, secciones y cambios de vista; las hojas y modales entran y salen con la transición de `ui/ModalBase.vue`. Con `prefers-reduced-motion` no hay movimiento.
- Mientras carga: `ui/Esqueleto.vue` con brillo (`tipo` según lo que llegará), también en escritorio en cartelera, boletos y panel; nunca una pantalla en blanco. Se precargan los módulos de las pantallas probables, **no** datos de disponibilidad.

### 5.16 Expediente del organizador en dos secciones
- Cabecera de estado (aprobado o en revisión, documentos verificados y RFC activo) y `ControlSegmentado` **Documentos** | **Datos fiscales**.
- Documentos: **una tarjeta por categoría oficial** con la versión vigente (icono tintado, nombre oficial, formato, archivo truncado, píldora de estado y botones «Ver» y «Actualizar»); las de solicitudes anteriores van en «Historial de versiones anteriores (X)», cerrado. El nombre del archivo nunca es el título.
- Datos fiscales: **ficha de lectura** en dos columnas con «Editar datos fiscales». La edición y el reemplazo de documentos se abren en una hoja (móvil) o modal (escritorio) con el código de seguridad; nada de formularios abiertos al entrar.

### 5.17 Taquilla: Lista | Cuadrícula
- Junto al buscador, selector de vista con iconos (mismo patrón que Eventos). Lista por defecto, agrupada por recinto; cuadrícula de 2 columnas en móvil (`grid-cols-2 gap-2.5`) y 3 en escritorio, con portada o color de categoría, fecha corta, disponibilidad, precio y «Vender».
- La vista se recuerda solo si no se rechazaron las cookies de preferencias.

### 5.18 Teléfono con lada y verificación por código en Telegram
- El teléfono es **un solo grupo** (`perfil/CampoTelefono.vue`): selector nativo con bandera, ISO y lada (`utils/telefono.js`, México por defecto) y a la derecha solo el número local (`inputmode="numeric"`, `tabular-nums`, borde fino). El modelo y lo que se envía es E.164; al editar se separa la lada.
- Excepción a 5.11: la verificación se abre en hoja (móvil) o modal (escritorio) con «Enviar código por Telegram».
- Junto al campo, una sola insignia: «Verificado» o «Pendiente de verificar».
- Chat vinculado y número ya demostrado: la hoja va directo a las 6 casillas y «Verificar código». Primera vez o número nuevo: paso 1 «Abrir @KikiiTickBot en Telegram» (`<a target="_blank">`; en la app, el puente) con «Compartir mi número», y paso 2 **siempre visible** con las casillas, «Confirmar código» y «Reenviar código» con cuenta de 60 s.
- El avance se consulta cada 3 s y al volver a la página. El éxito solo lo declara el servidor.
- **Nunca** se envía un código sin que ese chat haya demostrado el número con su contacto.
- Sin bot configurado se dice; no se simula.

## 6. Puente nativo `window.KikiiTickNative`
Solo a través de `composables/useNativo.js`. **Todo método es opcional y tiene alternativa web.**

| Método Android (`@JavascriptInterface`, solo cadenas y números) | Alternativa web |
|---|---|
| `vibrar(patronJson)` | `navigator.vibrate` |
| `compartir(titulo, texto)` | `navigator.share`, o copiar al portapapeles |
| `abrirEscaner()` → Android llama `window.KikiiTickEscaneo(codigo)` | cámara web (`getUserMedia`) |
| `abrirEnlaceExterno(url)` (Chrome Custom Tabs) | `window.location.assign(url)` |
| `setQrBrightness(activo)` (brillo máximo temporal) | ninguna; hoy la app lo activa sola al ver `img[alt^="Código QR"]` |
| `consentimientoCookies()` → `{"preferencias":bool,"analitica":bool}` o `""` | banner web |
| `guardarConsentimiento(preferencias, analitica)` | `localStorage` |

La app llama a `window.KikiiTickConsentimiento()` cuando cambia el consentimiento, `window.KikiiTickUbicacion()` para elegir la ciudad cercana y `window.KikiiTickElegirCiudad()` para abrir el selector.

- Nunca pases por el puente el token del QR, cookies ni datos personales. Valida que las URL sean `https:`.
- El contrato nativo vive en la skill `senior-android-webview`: si cambia uno, cambia el otro.

## 7. Verificación antes de terminar
1. `npm run test -- --run` (en jsdom no hay `matchMedia`: las pruebas existentes ven escritorio; lo móvil se prueba fijando `window.matchMedia` o el UserAgent).
2. `npm run build`.
3. Capturas a 360×800 y 390×844 de las pantallas tocadas; comprueba `scrollWidth <= innerWidth`, cero tablas y cero filas de filtros apiladas; una a 1440 px para confirmar que escritorio sigue igual.
4. E2E relacionados (`tests/e2e/run.sh <guion>`), que ya revisan 375 px.
