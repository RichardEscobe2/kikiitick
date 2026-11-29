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
          <div v-if="!hayEscenarioEnGrid" data-testid="franja-escenario" title="Escenario" class="mx-auto mb-4 w-2/3 max-w-xs" :class="FRANJA" :style="rotuloEscenario">Escenario</div>
          <div class="space-y-2 flex flex-col items-center">
            <div v-for="fila in plano" :key="fila.nombre" class="flex items-center gap-2" :data-fila-escenario="fila.franja ? '' : undefined">
              <span class="w-6 text-xs font-bold text-ink-muted text-center uppercase shrink-0 font-mono">{{ rotulo(fila.nombre) }}</span>
              <div class="flex items-center gap-1.5">
                <template v-for="(tramo, i) in fila.tramos" :key="i">
                  <!-- Escenario frontal: franja delgada que no se parece a una butaca. -->
                  <div v-if="tramo.escenario && fila.franja" data-testid="franja-escenario" title="Escenario" class="shrink-0" :class="FRANJA" :style="{ ...rotuloEscenario, width: ancho(tramo.n) }">Escenario</div>
                  <!-- Escenario central (arena 360°): un solo bloque continuo en su lugar. -->
                  <div v-else-if="tramo.escenario" data-testid="bloque-escenario" title="Escenario" class="-my-1 flex h-10 shrink-0 items-center justify-center border-x border-amber-500/30 bg-amber-400/15 font-bold uppercase leading-none tracking-widest text-amber-800 dark:text-amber-200"
                    :class="[fila.primera ? 'rounded-t-xl border-t' : '', fila.ultima ? 'rounded-b-xl border-b' : '']" :style="{ fontSize: rotuloEscenario.fontSize, width: ancho(tramo.n) }"><span v-if="fila.rotulada" class="truncate">Escenario</span></div>
                  <div v-else-if="tramo.asiento.es_pasillo || tramo.asiento.tipo === 'vacio'" class="w-8 shrink-0" :class="fila.franja ? 'h-3.5' : 'h-8'" :title="tramo.asiento.tipo === 'pasillo' ? 'Pasillo' : ''"></div>
                  <button
                    v-else
                    type="button"
                    @click="alClicAsiento(tramo.asiento)"
                    :disabled="!puedeSeleccionar(tramo.asiento)"
                    :aria-pressed="estaSeleccionado(tramo.asiento.id)"
                    :aria-label="tituloAsiento(tramo.asiento)"
                    :title="tituloAsiento(tramo.asiento)"
                    :style="colorDisponible(tramo.asiento)"
                    :class="[
                      'w-8 h-8 rounded-md text-[10px] font-bold flex items-center justify-center shrink-0 transition-all',
                      atenuado(tramo.asiento) ? 'opacity-25' : '',
                      estaSeleccionado(tramo.asiento.id)
                        ? 'bg-seat-selected text-white shadow-lg ring-2 ring-surface outline outline-2 outline-brand z-10 scale-110 cursor-pointer'
                        : tramo.asiento.estatus === 'reservado'
                          ? 'bg-seat-held text-amber-900 border border-seat-held-border cursor-not-allowed'
                          : tramo.asiento.estatus !== 'disponible'
                            ? 'bg-seat-sold text-ink-muted border border-line cursor-not-allowed'
                            : 'hover:brightness-110 hover:scale-110 hover:shadow-md cursor-pointer',
                    ]"
                  >{{ tramo.asiento.estatus === 'vendido' ? '✕' : tramo.asiento.numero }}</button>
                </template>
              </div>
              <span class="w-6 text-xs font-bold text-ink-muted text-center uppercase shrink-0 font-mono">{{ rotulo(fila.nombre) }}</span>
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
        <span v-if="hayEscenarioEnGrid" class="inline-flex items-center gap-1.5"><span class="h-2 w-5 rounded-b-full border border-amber-500/40 bg-amber-400/30"></span> Escenario</span>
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
// En el teléfono el plano abre completo a lo ancho (puede quedar bajo 50 %); para tocar con comodidad se acerca con «+».
const ZOOM_MINIMO = { movil: 0.3, escritorio: 0.5 };
const FRANJA = 'flex items-center justify-center overflow-hidden rounded-t-md rounded-b-[2rem] border border-amber-500/40 bg-gradient-to-b from-amber-400/40 to-amber-400/5 font-bold uppercase leading-none tracking-widest text-amber-800 dark:text-amber-200';
// Ancho de un tramo de n celdas: 32 px por celda y 6 px entre celdas.
const ancho = (n) => `${n * 32 + (n - 1) * 6}px`;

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

/** Filas listas para dibujar: las celdas contiguas del escenario se funden en un tramo. */
const plano = computed(() => {
  const lista = Object.entries(filas.value).map(([nombre, celdas]) => {
    const tramos = [];
    for (const asiento of celdas) {
      if (asiento.tipo !== 'escenario') tramos.push({ asiento });
      else if (tramos.at(-1)?.escenario) tramos.at(-1).n += 1;
      else tramos.push({ escenario: true, n: 1 });
    }
    const conEscenario = tramos.some((t) => t.escenario);
    // Fila solo de escenario (frontal): no tiene butacas ni pasillos que alinear.
    const franja = conEscenario && celdas.every((c) => c.tipo === 'escenario' || c.tipo === 'vacio' || c.es_pasillo);

    return { nombre, tramos, franja, conEscenario };
  });
  // Un escenario frontal de varias filas se dibuja como una sola franja.
  const visibles = lista.filter((f, i) => !(f.franja && lista[i - 1]?.franja));
  const centrales = visibles.filter((f) => f.conEscenario && !f.franja);
  centrales.forEach((f, i) => Object.assign(f, { primera: i === 0, ultima: i === centrales.length - 1, rotulada: i === Math.floor((centrales.length - 1) / 2) }));

  return visibles;
});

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
// Al 100 % la franja mide menos de media fila; al alejar se compensa la escala para que «Escenario» siga legible.
const rotuloEscenario = computed(() => ({
  height: `${Math.round(Math.max(14, 9.5 / zoomLevel.value))}px`,
  fontSize: `${Math.round(Math.max(8, 7 / zoomLevel.value))}px`,
}));
const panX = ref(0);
const panY = ref(0);
const arrastrando = ref(false);
let inicio = { x: 0, y: 0, panX: 0, panY: 0 };
let huboArrastre = false;

const minimo = () => (esMovil.value ? ZOOM_MINIMO.movil : ZOOM_MINIMO.escritorio);
const zoomIn = () => { zoomLevel.value = Math.min(2.5, +(zoomLevel.value + 0.25).toFixed(2)); };
const zoomOut = () => { zoomLevel.value = Math.max(minimo(), +(zoomLevel.value - 0.25).toFixed(2)); };
const viewport = ref(null);
const contenido = ref(null);
// Ajusta el zoom para que el plano quepa a lo ancho (sin pasar del 100 %); con `completo`, también a lo alto.
const ajustar = ({ completo = false } = {}) => {
  const v = viewport.value;
  const inner = contenido.value?.firstElementChild;
  panX.value = 0; panY.value = 0;
  if (!v || !inner || !(inner.scrollWidth > 0)) { zoomLevel.value = 1; return; }
  let escala = (v.clientWidth - 8) / inner.scrollWidth;
  if (completo && inner.offsetHeight > 0) escala = Math.min(escala, (v.clientHeight - 8) / inner.offsetHeight);
  zoomLevel.value = Math.max(minimo(), Math.min(1, Math.floor(escala * 100) / 100));
};
const resetZoom = () => ajustar({ completo: esMovil.value });
const encuadreInicial = () => ajustar();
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
