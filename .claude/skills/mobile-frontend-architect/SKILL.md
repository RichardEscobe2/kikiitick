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
- Se oculta en pantallas inmersivas con barra de acción propia (`meta.sinBarra: true`: evento, pago y venta en taquilla). El layout reserva su altura con la clase `con-barra-inferior`.
- **Barra superior** `h-14 sticky top-0`: en subvistas muestra botón «Regresar» (←) de 44×44 y el título (`meta.tituloMovil`); en las raíces de cada pestaña, la marca.

## 3. Patrones obligatorios
- **Prohibidas las tablas en móvil.** `ui/DataTable.vue` ya pinta tarjetas; una tabla hecha a mano necesita su lista de tarjetas con `v-if="esMovil"`.
- Áreas táctiles de **44×44 px** como mínimo (`min-h-11 min-w-11`). Nada con scroll horizontal de página entre 320 y 767 px.
- Asientos y pago: **barra CTA fija** inferior (`movil/BarraAccion.vue`) con total y acción principal; el desglose va en una **hoja inferior** (`ui/ModalBase.vue`, que en móvil sube desde abajo).
- *Mis boletos* como **pase digital**: QR grande (≥ 240 px) oscuro sobre blanco también en tema oscuro, evento, fecha, zona, fila y asiento sin desplazamiento horizontal, y «Compartir».
- Física nativa: `overscroll-behavior-y: none`, `-webkit-tap-highlight-color: transparent`, **`font-size: 16px` mínimo en campos** (evita el zoom del WebView) y `env(safe-area-inset-*)` en todo lo fijo.

## 4. Acabado de app nativa (calidad obligatoria)
Respeta la identidad (tokens, tipografía), la estructura y las funciones reales del proyecto; no copies flujos de otras plataformas ni inventes datos o filtros que el servidor no respalde.

**Listas sin aspecto de tabla.** Nada de renglones «Etiqueta: valor» repetidos. Cada elemento es una `movil/FilaCompacta.vue`: avatar o icono circular, título en negrita, **subtítulo truncado a una línea**, insignias en línea y, a la derecha, un valor, un «›» o el menú «⋯». Las acciones se abren en `movil/HojaAcciones.vue` (hoja inferior), nunca como fila de botones. Con `ui/DataTable.vue` usa la ranura `fila-movil`. La acción destructiva va al final, en rojo y con confirmación.

**Búsqueda y filtros.** `movil/Buscador.vue` (filtra mientras se escribe; si consulta al servidor, con espera de 300 ms) y `movil/Chips.vue` (píldoras deslizables) para el filtro principal. Sin `<select>` apilados ni botón «Buscar». Los filtros secundarios (fechas, listas largas) van en una hoja «Filtros» con contador. Si solo se puede filtrar lo ya cargado, dilo en el campo («Buscar en esta página»).

**Jerarquía.** La barra superior muestra el **título de la vista activa** (`meta.tituloMovil`), con «←» en subvistas; la marca solo en la portada (`/`). El `h1` repetido se marca `titulo-pagina` (en móvil queda solo para lectores de pantalla). La portada del cliente: búsqueda rápida, chips, tarjetas compactas y toque directo al mapa; sin bloques promocionales largos.

**Sensación y estados.**
- Carga: `ui/Esqueleto.vue` (`tipo`: lista, tarjetas, detalle, mapa) con el texto accesible; en escritorio conserva el texto.
- Vacío: `ui/EmptyState.vue` con icono, explicación y **una acción clara** («Limpiar filtros», «Explorar eventos»).
- Toque: la regla global aplica `active:scale` a botones y enlaces en móvil; no la dupliques ni animes más de 150 ms. Respeta `prefers-reduced-motion`.
- Salida a la pasarela: `movil/TransicionPago.vue` a pantalla completa con total, estado y salida de emergencia. Nunca una pantalla en blanco ni un estado de pago inventado: lo confirma el servidor.

## 5. Puente nativo `window.KikiiTickNative`
Solo a través de `composables/useNativo.js`. **Todo método es opcional y tiene alternativa web.**

| Método Android (`@JavascriptInterface`, solo cadenas y números) | Alternativa web |
|---|---|
| `vibrar(patronJson)` | `navigator.vibrate` |
| `compartir(titulo, texto)` | `navigator.share`, o copiar al portapapeles |
| `abrirEscaner()` → Android llama `window.KikiiTickEscaneo(codigo)` | cámara web (`getUserMedia`) |
| `abrirEnlaceExterno(url)` (Chrome Custom Tabs) | `window.location.assign(url)` |

- Nunca pases por el puente el token del QR, cookies ni datos personales. Valida que las URL sean `https:`.
- El contrato nativo vive en la skill `senior-android-webview`: si cambia uno, cambia el otro.

## 6. Verificación antes de terminar
1. `npm run test -- --run` (en jsdom no hay `matchMedia`: las pruebas existentes ven escritorio; lo móvil se prueba fijando `window.matchMedia` o el UserAgent).
2. `npm run build`.
3. Capturas a 360×800 y 390×844 de las pantallas tocadas y comprobación de `scrollWidth <= innerWidth`; una a 1440 px para confirmar que escritorio sigue igual.
4. E2E relacionados (`tests/e2e/run.sh <guion>`), que ya revisan 375 px.
