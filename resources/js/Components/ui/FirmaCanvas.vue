<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Eraser, PenLine, Undo2, Type } from 'lucide-vue-next';

/**
 * Lienzo de firma autógrafa (RN-28). Traza con ratón, dedo o lápiz (`PointerEvent`, `touch-action: none` para no
 * desplazar la página al firmar), con borrar y deshacer. Alternativa accesible: «Escribir mi nombre» dibuja el
 * nombre en el mismo lienzo (para quien no puede trazar). Siempre tinta oscura sobre fondo blanco, también en modo
 * oscuro, porque la firma es un documento. `exportarPng()` entrega el PNG que se guarda en el expediente.
 */
const props = defineProps({
  alto: { type: Number, default: 180 },
  etiqueta: { type: String, default: 'Área de firma' },
});
const emit = defineEmits(['cambio']);

const lienzo = ref(null);
const modo = ref('trazar');   // 'trazar' | 'escribir'
const nombre = ref('');
let trazos = [];              // [[{x,y}, …], …]
let actual = null;
const version = ref(0);       // fuerza el cálculo de `hayFirma` cuando cambian los trazos

const LARGO_MINIMO = 40;      // px de trazo para considerar que hay firma
const largo = (t) => t.reduce((a, p, i) => (i ? a + Math.hypot(p.x - t[i - 1].x, p.y - t[i - 1].y) : 0), 0);
const hayFirma = computed(() => {
  void version.value;
  if (modo.value === 'escribir') return nombre.value.trim().length >= 2;

  return trazos.reduce((a, t) => a + largo(t), 0) >= LARGO_MINIMO;
});
watch(hayFirma, (v) => emit('cambio', v));

let ctx = null;
let ancho = 0;

function preparar() {
  const c = lienzo.value;
  if (!c) return;
  ctx = c.getContext?.('2d') ?? null;
  if (!ctx) return;
  const dpr = window.devicePixelRatio || 1;
  ancho = c.parentElement?.clientWidth || 320;
  c.width = Math.round(ancho * dpr);
  c.height = Math.round(props.alto * dpr);
  c.style.width = `${ancho}px`;
  c.style.height = `${props.alto}px`;
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  dibujar();
}

function dibujar() {
  if (!ctx) return;
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, ancho, props.alto);
  ctx.strokeStyle = '#d1d5db';
  ctx.lineWidth = 1;
  ctx.beginPath();
  ctx.moveTo(16, props.alto - 36);
  ctx.lineTo(ancho - 16, props.alto - 36);
  ctx.stroke();

  ctx.strokeStyle = '#111827';
  ctx.fillStyle = '#111827';
  ctx.lineWidth = 2.4;
  ctx.lineCap = 'round';
  ctx.lineJoin = 'round';

  if (modo.value === 'escribir') {
    ctx.font = `italic ${Math.min(52, props.alto * 0.34)}px "Segoe Script", "Brush Script MT", "Snell Roundhand", cursive`;
    ctx.textBaseline = 'alphabetic';
    ctx.fillText(nombre.value, 24, props.alto - 48, ancho - 48);

    return;
  }

  for (const t of [...trazos, ...(actual ? [actual] : [])]) {
    if (t.length === 1) { ctx.beginPath(); ctx.arc(t[0].x, t[0].y, 1.2, 0, Math.PI * 2); ctx.fill(); continue; }
    ctx.beginPath();
    ctx.moveTo(t[0].x, t[0].y);
    for (let i = 1; i < t.length - 1; i++) {
      const mx = (t[i].x + t[i + 1].x) / 2;
      const my = (t[i].y + t[i + 1].y) / 2;
      ctx.quadraticCurveTo(t[i].x, t[i].y, mx, my);   // suaviza el trazo entre puntos medios
    }
    const u = t[t.length - 1];
    ctx.lineTo(u.x, u.y);
    ctx.stroke();
  }
}

const punto = (e) => { const r = lienzo.value.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; };

function alBajar(e) {
  if (modo.value !== 'trazar') return;
  e.preventDefault();
  lienzo.value.setPointerCapture?.(e.pointerId);
  actual = [punto(e)];
  dibujar();
}
function alMover(e) {
  if (!actual) return;
  actual.push(punto(e));
  dibujar();
}
function alSoltar() {
  if (!actual) return;
  trazos.push(actual);
  actual = null;
  version.value++;
  dibujar();
}

function limpiar() { trazos = []; actual = null; nombre.value = ''; version.value++; dibujar(); }
function deshacer() { trazos.pop(); version.value++; dibujar(); }
async function elegirModo(m) { modo.value = m; version.value++; await nextTick(); dibujar(); }

/** PNG de la firma (fondo blanco). */
function exportarPng() {
  return new Promise((resolve, reject) => {
    if (!lienzo.value?.toBlob) return reject(new Error('El navegador no puede exportar la firma.'));
    lienzo.value.toBlob((b) => (b ? resolve(b) : reject(new Error('No se pudo generar la firma.'))), 'image/png');
  });
}

let observador = null;
onMounted(() => {
  preparar();
  if (typeof ResizeObserver !== 'undefined' && lienzo.value?.parentElement) {
    observador = new ResizeObserver(() => { if (lienzo.value?.parentElement?.clientWidth !== ancho) preparar(); });
    observador.observe(lienzo.value.parentElement);
  }
});
onBeforeUnmount(() => observador?.disconnect());
watch(nombre, dibujar);

defineExpose({ exportarPng, limpiar, hayFirma });
</script>

<template>
  <div class="space-y-3">
    <div class="overflow-hidden rounded-xl border-2 border-line bg-white" :class="hayFirma ? 'border-brand/50' : ''">
      <canvas
        ref="lienzo"
        data-testid="lienzo-firma"
        class="block touch-none"
        :class="modo === 'trazar' ? 'cursor-crosshair' : 'cursor-default'"
        role="img"
        :aria-label="`${etiqueta}. ${modo === 'trazar' ? 'Dibuja tu firma con el mouse o el dedo.' : 'Se dibuja el nombre que escribas.'}`"
        @pointerdown="alBajar"
        @pointermove="alMover"
        @pointerup="alSoltar"
        @pointercancel="alSoltar"
        @pointerleave="alSoltar"
      ></canvas>
    </div>

    <div v-if="modo === 'escribir'" class="space-y-1">
      <label for="firma-nombre" class="block text-sm font-semibold text-ink">Tu nombre como aparecerá en la firma</label>
      <input id="firma-nombre" v-model="nombre" data-testid="firma-nombre" class="field" maxlength="60" autocomplete="name" />
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <button type="button" data-testid="firma-borrar" class="btn-ghost px-3 py-1.5 text-xs" @click="limpiar"><Eraser class="size-4" aria-hidden="true" /> Borrar</button>
      <button v-if="modo === 'trazar'" type="button" data-testid="firma-deshacer" class="btn-ghost px-3 py-1.5 text-xs" @click="deshacer"><Undo2 class="size-4" aria-hidden="true" /> Deshacer</button>
      <button v-if="modo === 'trazar'" type="button" data-testid="firma-escribir" class="btn-ghost px-3 py-1.5 text-xs" @click="elegirModo('escribir')"><Type class="size-4" aria-hidden="true" /> Escribir mi nombre</button>
      <button v-else type="button" data-testid="firma-trazar" class="btn-ghost px-3 py-1.5 text-xs" @click="elegirModo('trazar')"><PenLine class="size-4" aria-hidden="true" /> Dibujar mi firma</button>
      <span class="ml-auto text-xs" :class="hayFirma ? 'font-semibold text-cta dark:text-emerald-300' : 'text-ink-muted'" role="status">{{ hayFirma ? 'Firma lista' : 'Aún sin firma' }}</span>
    </div>
  </div>
</template>
