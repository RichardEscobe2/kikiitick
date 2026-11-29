<template>
  <div class="card overflow-hidden" :class="compacto ? 'flex h-full min-h-0 flex-col' : ''">
    <!-- Barra de herramientas -->
    <div class="border-b border-line/50 flex flex-wrap items-center justify-between gap-3 bg-surface-low/70" :class="compacto ? 'shrink-0 justify-center px-2' : 'px-5 py-3.5'">
      <div :class="compacto ? 'sr-only' : ''">
        <h2 class="text-sm font-bold text-ink">{{ titulo }}</h2>
        <p class="text-[11px] text-ink-muted">{{ subtitulo }}</p>
      </div>
      <div class="flex items-center gap-1.5" :class="compacto ? '' : 'bg-surface rounded-xl p-1 border border-line'" role="group" aria-label="Zoom del plano">
        <button type="button" @click="zoomOut" aria-label="Alejar" class="size-11 rounded-lg text-ink-muted font-black hover:bg-surface-low cursor-pointer escritorio:size-8">−</button>
        <span class="text-[11px] font-bold text-ink-muted w-11 text-center tabular-nums">{{ Math.round(zoomLevel * 100) }}%</span>
        <button type="button" @click="zoomIn" aria-label="Acercar" class="size-11 rounded-lg text-ink-muted font-black hover:bg-surface-low cursor-pointer escritorio:size-8">+</button>
        <button type="button" @click="resetZoom" class="ml-1 h-11 px-2.5 rounded-lg text-ink-muted text-[11px] font-bold hover:bg-surface-low cursor-pointer escritorio:h-8">{{ esMovil ? 'Ver todo' : 'Centrar' }}</button>
      </div>
    </div>

    <!-- Lienzo con zoom / pan -->
    <div
      ref="viewport"
      class="relative overflow-hidden bg-surface-low/60 select-none touch-none"
      :class="[arrastrando ? 'cursor-grabbing' : 'cursor-grab', compacto ? 'min-h-[200px] flex-1' : 'h-[400px] sm:h-[500px]']"
      @wheel.prevent="alRueda"
      @pointerdown="iniciarPan"
      @pointermove="moverPan"
      @pointerup="detenerPan"
      @pointercancel="detenerPan"
      @pointerleave="detenerPan"
      @click.capture="bloquearClickTrasArrastre"
    >
      <div
        ref="contenido"
        class="absolute inset-0 flex items-start justify-center transition-transform origin-top"
        :class="{ 'duration-200 ease-out': !arrastrando }"
        :style="{ transform: `translate(${panX}px, ${panY}px) scale(${zoomLevel})` }"
      >
        <div class="p-4">
          <!-- Cuadrícula del plano: el escenario, los pasillos y los espacios vacíos vienen dibujados en el propio plano -->
          <div v-if="!hayEscenarioEnGrid" class="mb-5 mx-auto w-2/3 max-w-xs py-1.5 text-center text-[10px] font-black tracking-[0.3em] text-amber-800 dark:text-amber-200 bg-gradient-to-b from-amber-300 to-amber-200 rounded-b-[2rem] shadow-card">ESCENARIO</div>
          <div class="space-y-2 flex flex-col items-center">
            <div v-for="(asientosFila, filaNombre) in filas" :key="filaNombre" class="flex items-center gap-2">
              <span class="w-6 text-xs font-bold text-ink-muted text-center uppercase shrink-0 font-mono">{{ rotulo(filaNombre) }}</span>
              <div class="flex items-center gap-1.5">
                <template v-for="asiento in asientosFila" :key="asiento.id">
                  <div
                    v-if="asiento.tipo === 'escenario'"
                    class="w-8 h-8 shrink-0 rounded-md bg-seat-stage text-gray-950 text-[8px] font-black flex items-center justify-center"
                    title="Escenario"
                  >ESC</div>
                  <div v-else-if="asiento.es_pasillo" class="w-8 h-8 shrink-0" :title="asiento.tipo === 'pasillo' ? 'Pasillo' : ''"></div>
                  <button
                    v-else
                    type="button"
                    @click="alClicAsiento(asiento)"
                    :disabled="!puedeSeleccionar(asiento)"
                    :aria-pressed="estaSeleccionado(asiento.id)"
                    :aria-label="tituloAsiento(asiento)"
                    :title="tituloAsiento(asiento)"
                    :style="colorDisponible(asiento)"
                    :class="[
                      'w-8 h-8 rounded-md text-[10px] font-bold flex items-center justify-center shrink-0 transition-all',
                      atenuado(asiento) ? 'opacity-25' : '',
                      estaSeleccionado(asiento.id)
                        ? 'bg-seat-selected text-white shadow-lg ring-2 ring-surface outline outline-2 outline-brand z-10 scale-110 cursor-pointer'
                        : asiento.estatus === 'reservado'
                          ? 'bg-seat-held text-amber-900 border border-seat-held-border cursor-not-allowed'
                          : asiento.estatus !== 'disponible'
                            ? 'bg-seat-sold text-ink-muted border border-line cursor-not-allowed'
                            : 'hover:brightness-110 hover:scale-110 hover:shadow-md cursor-pointer',
                    ]"
                  >{{ asiento.estatus === 'vendido' ? '✕' : asiento.numero }}</button>
                </template>
              </div>
              <span class="w-6 text-xs font-bold text-ink-muted text-center uppercase shrink-0 font-mono">{{ rotulo(filaNombre) }}</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Leyenda compacta (móvil): cada zona resalta sus butacas -->
    <div v-if="compacto" data-testid="leyenda-compacta" class="shrink-0 space-y-1.5 border-t border-line/50 bg-surface px-3 py-2">
      <div class="grid max-h-24 grid-cols-3 gap-1.5 overflow-y-auto" role="group" aria-label="Resaltar una zona">
        <button v-for="z in zonas" :key="z.id" type="button" :data-zona="z.id" :aria-pressed="String(zonaResaltada) === String(z.id)"
          class="flex min-h-11 min-w-0 cursor-pointer items-center gap-1.5 rounded-xl border px-2 text-left text-[11px] leading-tight text-ink"
          :class="String(zonaResaltada) === String(z.id) ? 'border-brand bg-brand-soft' : 'border-line bg-surface-low'" @click="resaltar(z.id)">
          <span class="size-3 shrink-0 rounded-full shadow" :style="{ backgroundColor: z.color_bg }" aria-hidden="true"></span>
          <span class="min-w-0 flex-1"><span class="block truncate font-semibold" :title="z.nombre_zona">{{ z.nombre_zona }}</span> <span class="block truncate font-bold tabular-nums">${{ precio(z.precio_base) }}</span></span>
        </button>
      </div>
      <p class="flex flex-wrap items-center gap-x-3 text-[11px] text-ink-muted">
        <span class="inline-flex items-center gap-1"><span class="size-3 rounded bg-seat-selected"></span> Tuyo</span>
        <span class="inline-flex items-center gap-1"><span class="size-3 rounded border border-seat-held-border bg-seat-held"></span> En reserva</span>
        <span class="inline-flex items-center gap-1"><span class="flex size-3 items-center justify-center rounded border border-line bg-seat-sold text-[8px]">✕</span> Ocupado</span>
      </p>
    </div>

    <!-- Leyenda de estados y tarifas -->
    <div v-else class="px-5 py-4 border-t border-line/50 bg-surface flex flex-wrap items-center justify-between gap-x-6 gap-y-3 text-xs">
      <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-ink-muted">
        <span class="inline-flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded bg-seat-selected"></span> Seleccionado</span>
        <span class="inline-flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded bg-seat-held border border-seat-held-border"></span> En reserva</span>
        <span class="inline-flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded bg-seat-sold border border-line text-[9px] text-ink-muted flex items-center justify-center">✕</span> Ocupado</span>
        <span v-if="hayEscenarioEnGrid" class="inline-flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded bg-seat-stage"></span> Escenario</span>
      </div>
      <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
        <span v-for="z in zonas" :key="z.id" class="inline-flex items-center gap-2 font-medium text-ink bg-surface-low border border-line/50 rounded-full pl-2 pr-3 py-1">
          <span class="w-3 h-3 rounded-full ring-2 ring-white shadow" :style="{ backgroundColor: z.color_bg }"></span>
          {{ z.nombre_zona }} <span class="font-bold tabular-nums text-ink">${{ precio(z.precio_base) }}</span>
        </span>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, nextTick, watch } from 'vue';
import { colorTexto } from '../utils/color';
import { useEsMovil } from '../composables/useDispositivo';

const props = defineProps({
  asientos: { type: Array, required: true },
  zonas: { type: Array, required: true },       // cada zona trae color_bg
  seleccionados: { type: Array, default: () => [] }, // ids
  bloqueado: { type: Boolean, default: false },
  titulo: { type: String, default: 'Elige tus asientos' },
  subtitulo: { type: String, default: 'Toca los asientos disponibles. Arrastra para mover el plano.' },
  /** Vista de compra en móvil: ocupa el alto disponible, sin título y con la leyenda de zonas tocable. */
  compacto: { type: Boolean, default: false },
});
const emit = defineEmits(['toggle']);
const esMovil = useEsMovil();
// Butaca de 32 px × 1.4 ≈ 45 px: en el teléfono el plano abre con áreas táctiles completas y se recorre con el dedo.
const ZOOM_TACTIL = 1.4;

// Resaltar una zona solo atenúa las demás: no cambia qué se puede elegir.
const zonaResaltada = ref(null);
const resaltar = (id) => { zonaResaltada.value = String(zonaResaltada.value) === String(id) ? null : id; };
const atenuado = (a) => zonaResaltada.value !== null && String(a.zona_evento_id) !== String(zonaResaltada.value) && !estaSeleccionado(a.id);

const precio = (v) => (Number(v) || 0).toFixed(2);
// Las filas sin butacas (p. ej. la del escenario) se rotulan '~N' internamente y no se muestran.
const rotulo = (nombre) => (String(nombre).startsWith('~') ? '' : nombre);

// ---- Derivados ----
const filas = computed(() => {
  const grupos = {};
  props.asientos.forEach((a) => { (grupos[a.fila] ||= []).push(a); });
  return grupos;
});
const hayEscenarioEnGrid = computed(() => props.asientos.some((a) => a.tipo === 'escenario'));

const idsSel = computed(() => new Set(props.seleccionados.map(String)));
const estaSeleccionado = (id) => idsSel.value.has(String(id));
const puedeSeleccionar = (a) =>
  !props.bloqueado && (a.estatus === 'disponible' || estaSeleccionado(a.id));

const zonaDe = (a) => props.zonas.find((z) => String(z.id) === String(a.zona_evento_id)) || null;
const tituloAsiento = (a) =>
  `Fila ${a.fila} · Asiento ${a.numero} · ${zonaDe(a)?.nombre_zona || 'General'} · $${precio(a.precio_base)} MXN` +
  (a.estatus === 'disponible' ? '' : ` (${a.estatus})`);
// El color de la zona lo elige el organizador: el texto se calcula para que siempre se lea (≥ 4.5:1).
const colorDisponible = (a) => {
  if (a.estatus !== 'disponible' || estaSeleccionado(a.id)) return {};
  const fondo = zonaDe(a)?.color_bg || '#059669';

  return { backgroundColor: fondo, color: colorTexto(fondo) };
};
const alClicAsiento = (a) => { if (puedeSeleccionar(a)) emit('toggle', a); };

// ---- Zoom / pan (mouse y táctil) ----
const zoomLevel = ref(1);
const panX = ref(0);
const panY = ref(0);
const arrastrando = ref(false);
let inicio = { x: 0, y: 0, panX: 0, panY: 0 };
let huboArrastre = false;

const zoomIn = () => { zoomLevel.value = Math.min(2.5, +(zoomLevel.value + 0.25).toFixed(2)); };
const zoomOut = () => { zoomLevel.value = Math.max(0.5, +(zoomLevel.value - 0.25).toFixed(2)); };
const viewport = ref(null);
const contenido = ref(null);
// Ajusta el zoom para que todo el plano quepa en el ancho visible (evita asientos recortados).
const ajustar = () => {
  const v = viewport.value;
  const inner = contenido.value?.firstElementChild;
  panX.value = 0; panY.value = 0;
  if (!v || !inner) { zoomLevel.value = 1; return; }
  const ancho = inner.scrollWidth;
  zoomLevel.value = ancho > 0 ? Math.max(0.5, Math.min(1, +((v.clientWidth - 8) / ancho).toFixed(2))) : 1;
};
const resetZoom = ajustar;
const encuadreInicial = () => {
  if (!esMovil.value) { ajustar(); return; }
  panX.value = 0; panY.value = 0;
  zoomLevel.value = ZOOM_TACTIL;
};
onMounted(() => nextTick(encuadreInicial));
watch(() => props.asientos.length, () => nextTick(encuadreInicial));


const alRueda = (e) => { (e.deltaY < 0 ? zoomIn : zoomOut)(); };

const iniciarPan = (e) => {
  arrastrando.value = true;
  huboArrastre = false;
  inicio = { x: e.clientX, y: e.clientY, panX: panX.value, panY: panY.value };
};
const moverPan = (e) => {
  if (!arrastrando.value) return;
  const dx = e.clientX - inicio.x;
  const dy = e.clientY - inicio.y;
  if (Math.abs(dx) + Math.abs(dy) > 6) huboArrastre = true;
  panX.value = inicio.panX + dx;
  panY.value = inicio.panY + dy;
};
const detenerPan = () => { arrastrando.value = false; };
// Un arrastre no debe contar como "clic" sobre el asiento donde terminó el gesto.
const bloquearClickTrasArrastre = (e) => {
  if (huboArrastre) { e.stopPropagation(); e.preventDefault(); huboArrastre = false; }
};

</script>
