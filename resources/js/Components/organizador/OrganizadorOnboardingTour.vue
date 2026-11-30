<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { ChevronLeft, ChevronRight, X } from 'lucide-vue-next';
import { useAuth } from '../../composables/useAuth';
import { useOrganizadorTour } from '../../composables/useOrganizadorTour';

/**
 * Guía de 6 pasos del organizador: solo recorre y explica (nunca crea ni cambia nada), se puede omitir con un
 * clic y nunca bloquea la interfaz real (el aro y el fondo atenuado no reciben clics; la tarjeta sí, pero es
 * pequeña y no cubre la pantalla). No se auto-inicia en navegadores controlados por pruebas automatizadas.
 */
const { user } = useAuth();
const route = useRoute();
const tour = useOrganizadorTour();

const rect = ref(null);
let temporizador = null;

const pasoActual = computed(() => tour.pasos[tour.estado.paso]);

function medir() {
  const el = pasoActual.value ? document.querySelector(pasoActual.value.selector) : null;
  if (el) {
    rect.value = el.getBoundingClientRect();
  } else {
    rect.value = null;
  }
}

/**
 * Antes de revelar el aro/tarjeta en la nueva posición, se desplaza con scroll suave y se espera a que la vista
 * se estabilice (la ruta cambia antes de que el elemento real termine de pintarse): así la interpolación del
 * aro nunca "salta" a medio scroll.
 */
function medirTrasEstabilizar(el) {
  el.scrollIntoView({ behavior: 'smooth', block: 'center' });
  requestAnimationFrame(() => {
    setTimeout(() => { rect.value = el.getBoundingClientRect(); }, 120);
  });
}

/** La vista destino puede tardar en cargar sus datos antes de pintar el elemento real: se reintenta unos segundos. */
function sondear() {
  clearInterval(temporizador);
  let intentos = 0;
  const intentar = () => {
    intentos += 1;
    const el = pasoActual.value ? document.querySelector(pasoActual.value.selector) : null;
    if (el) {
      clearInterval(temporizador);
      medirTrasEstabilizar(el);
    } else if (intentos > 20) {
      clearInterval(temporizador);
      rect.value = null;
    }
  };
  intentar();
  temporizador = setInterval(intentar, 150);
}

watch(
  () => [tour.estado.activo, tour.estado.paso, route.fullPath].join('|'),
  () => { if (tour.estado.activo) nextTick(sondear); },
  { immediate: true },
);
watch(() => user.value?.id, (id) => { if (id) tour.autoiniciar(id); }, { immediate: true });

window.addEventListener('resize', medir);
window.addEventListener('scroll', medir, true);
onBeforeUnmount(() => {
  clearInterval(temporizador);
  window.removeEventListener('resize', medir);
  window.removeEventListener('scroll', medir, true);
});

const MARGEN = 8;
const estiloAro = computed(() => rect.value && {
  top: `${rect.value.top - MARGEN}px`,
  left: `${rect.value.left - MARGEN}px`,
  width: `${rect.value.width + MARGEN * 2}px`,
  height: `${rect.value.height + MARGEN * 2}px`,
  borderRadius: `${Math.min(20, Math.min(rect.value.width, rect.value.height) / 4)}px`,
});

const progreso = computed(() => ((tour.estado.paso + 1) / tour.pasos.length) * 100);

// La tarjeta va debajo del elemento si cabe; si no, arriba. Siempre dentro del viewport, también a 360 px.
const ANCHO_TARJETA = 300;
const estiloTarjeta = computed(() => {
  if (!rect.value) return { left: '50%', bottom: 'calc(1rem + env(safe-area-inset-bottom))', transform: 'translateX(-50%)' };

  const alto = Math.min(window.innerHeight - 24, 220);
  // 80 px de reserva: en móvil ahí vive la barra inferior (con su safe-area); en escritorio es solo un margen.
  const limite = window.innerHeight - 80;
  const abajoCabe = rect.value.bottom + 12 + alto < limite;
  const top = Math.min(abajoCabe ? rect.value.bottom + 12 : Math.max(12, rect.value.top - 12 - alto), limite - alto);
  const left = Math.min(Math.max(12, rect.value.left), window.innerWidth - ANCHO_TARJETA - 12);

  return { top: `${top}px`, left: `${left}px`, width: `${ANCHO_TARJETA}px` };
});

const siguiente = () => tour.siguiente(user.value?.id);
const atras = () => tour.atras();
const omitir = () => tour.cerrar(user.value?.id);
</script>

<template>
  <Teleport to="body">
    <div v-if="tour.estado.activo" class="pointer-events-none fixed inset-0 z-[70]">
      <!-- Atenuado: sin elemento que resaltar (vista aún cargando) cubre toda la pantalla; con elemento, el aro deja ver el real a través del hueco. -->
      <div
        v-if="!rect"
        class="pointer-events-none absolute inset-0 transition-opacity duration-200"
        style="background: rgba(5, 7, 15, 0.82)"
        aria-hidden="true"
      />
      <div
        v-else
        class="pointer-events-none absolute ring-2 ring-indigo-400 shadow-[0_0_28px_rgba(99,102,241,0.55)]"
        :style="{
          ...estiloAro,
          boxShadow: '0 0 0 9999px rgba(5, 7, 15, 0.82), 0 0 28px rgba(99,102,241,0.55)',
          transition: 'top 320ms cubic-bezier(0.22, 1, 0.36, 1), left 320ms cubic-bezier(0.22, 1, 0.36, 1), width 320ms cubic-bezier(0.22, 1, 0.36, 1), height 320ms cubic-bezier(0.22, 1, 0.36, 1), opacity 220ms ease',
        }"
        aria-hidden="true"
      />

      <div
        class="pointer-events-auto absolute max-w-[calc(100vw-1.5rem)] rounded-2xl border p-4 backdrop-blur-md bg-white border-indigo-300 shadow-2xl dark:bg-[#161929]/95 dark:border-indigo-400/50 dark:shadow-[0_20px_50px_rgba(0,0,0,0.75)]"
        :style="{
          ...estiloTarjeta,
          transition: 'top 320ms cubic-bezier(0.22, 1, 0.36, 1), left 320ms cubic-bezier(0.22, 1, 0.36, 1), width 320ms cubic-bezier(0.22, 1, 0.36, 1), height 320ms cubic-bezier(0.22, 1, 0.36, 1), opacity 220ms ease',
        }"
        role="dialog"
        aria-label="Guía rápida del panel de organizador"
        data-testid="tour-organizador"
      >
        <div class="mb-2 h-1 w-full overflow-hidden rounded-full bg-ink/10 dark:bg-white/10">
          <div class="h-full rounded-full bg-indigo-500 transition-all duration-300" :style="{ width: `${progreso}%` }" />
        </div>
        <div class="mb-2 flex items-center justify-between gap-2">
          <span class="text-xs font-bold uppercase tracking-wide text-brand-text">Paso {{ tour.estado.paso + 1 }}/{{ tour.pasos.length }}</span>
          <button type="button" class="flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-full text-ink-muted hover:bg-surface-low" aria-label="Cerrar guía" @click="omitir">
            <X class="size-4" aria-hidden="true" />
          </button>
        </div>
        <h2 class="text-sm font-black text-ink">{{ pasoActual.titulo }}</h2>
        <p class="mt-1 text-xs leading-relaxed text-ink-muted">{{ pasoActual.texto }}</p>
        <div class="mt-3 flex items-center justify-between gap-2">
          <button type="button" class="flex min-h-9 cursor-pointer items-center gap-0.5 text-xs font-semibold text-ink-muted disabled:invisible" :disabled="tour.estado.paso === 0" @click="atras">
            <ChevronLeft class="size-3.5" aria-hidden="true" /> Atrás
          </button>
          <button type="button" data-testid="omitir-tour" class="min-h-9 cursor-pointer text-xs font-semibold text-ink-muted underline-offset-2 hover:underline" @click="omitir">Omitir guía</button>
          <button type="button" data-testid="tour-siguiente" class="btn-primary flex min-h-9 shrink-0 items-center gap-0.5 rounded-full px-3 py-1.5 text-xs" @click="siguiente">
            {{ tour.estado.paso === tour.pasos.length - 1 ? 'Finalizar guía' : 'Siguiente' }}
            <ChevronRight v-if="tour.estado.paso < tour.pasos.length - 1" class="size-3.5" aria-hidden="true" />
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
