<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { X } from 'lucide-vue-next';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  titulo: { type: String, required: true },
  tamano: { type: String, default: 'md', validator: (v) => ['sm', 'md', 'lg'].includes(v) },
  cerrarAlClickFuera: { type: Boolean, default: true },
});

const emit = defineEmits(['update:modelValue', 'close']);

const FOCUSABLES = 'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';
const idTitulo = `modal-titulo-${Math.random().toString(36).slice(2, 8)}`;
const dialogo = ref(null);
const contenido = ref(null);
let elementoPrevio = null;

// Arrastrar la hoja hacia abajo desde su asa o su encabezado la cierra (móvil).
const arrastre = ref(0);
let origen = null;
const iniciarArrastre = (e) => { if (e.pointerType !== 'mouse' && !e.target.closest('button')) origen = e.clientY; };
const moverArrastre = (e) => { if (origen !== null) arrastre.value = Math.max(0, e.clientY - origen); };
const soltarArrastre = () => {
  if (origen === null) return;
  const cierra = arrastre.value > 90;
  origen = null;
  arrastre.value = 0;
  if (cierra) cerrar();
};

const cerrar = () => {
  emit('update:modelValue', false);
  emit('close');
};

const alAbrir = () => {
  elementoPrevio = document.activeElement;
  document.body.style.overflow = 'hidden';
  nextTick(() => {
    // Primero el contenido (un campo del formulario); si no hay, el propio diálogo.
    (contenido.value?.querySelector(FOCUSABLES) ?? dialogo.value)?.focus();
  });
};

const alCerrar = () => {
  document.body.style.overflow = '';
  nextTick(() => elementoPrevio?.focus?.());
};

watch(() => props.modelValue, (abierto, antes) => {
  if (abierto && !antes) alAbrir();
  else if (!abierto && antes) alCerrar();
});
onMounted(() => { if (props.modelValue) alAbrir(); });
onBeforeUnmount(() => { if (props.modelValue) document.body.style.overflow = ''; });

/** Mantiene el foco dentro del diálogo mientras está abierto. */
const atraparTab = (e) => {
  const lista = [...dialogo.value.querySelectorAll(FOCUSABLES)];
  if (!lista.length) { e.preventDefault(); return; }
  const primero = lista[0];
  const ultimo = lista[lista.length - 1];

  if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
  else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
};

const alTecla = (e) => {
  if (e.key === 'Escape') { e.stopPropagation(); cerrar(); }
  else if (e.key === 'Tab') atraparTab(e);
};

const anchos = { sm: 'max-w-sm', md: 'max-w-lg', lg: 'max-w-3xl' };
</script>

<template>
  <Teleport to="body">
    <Transition name="modal">
    <div
      v-if="modelValue"
      data-testid="fondo"
      class="fixed inset-0 z-50 flex items-end justify-center bg-night-0/60 p-0 escritorio:items-center escritorio:p-4"
      @click.self="cerrarAlClickFuera && cerrar()"
    >
      <div
        ref="dialogo"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="idTitulo"
        tabindex="-1"
        class="flex max-h-[90dvh] w-full flex-col rounded-t-3xl bg-surface pb-[env(safe-area-inset-bottom)] shadow-pop escritorio:rounded-2xl escritorio:pb-0"
        :class="anchos[tamano]"
        :style="arrastre ? { transform: `translateY(${arrastre}px)` } : undefined"
        @keydown="alTecla"
        @pointermove="moverArrastre"
        @pointerup="soltarArrastre"
        @pointercancel="soltarArrastre"
      >
        <div class="flex shrink-0 touch-none justify-center py-2 escritorio:hidden" aria-hidden="true" @pointerdown="iniciarArrastre"><span class="h-1.5 w-10 rounded-full bg-line" /></div>
        <header class="flex touch-none items-start justify-between gap-4 border-b border-line/60 px-6 py-4 escritorio:touch-auto" @pointerdown="iniciarArrastre">
          <h2 :id="idTitulo" class="text-lg font-bold text-ink">{{ titulo }}</h2>
          <button type="button" aria-label="Cerrar" class="-mr-2 flex min-h-11 min-w-11 items-center justify-center rounded-lg p-2 text-ink-muted hover:bg-surface-low escritorio:min-h-0 escritorio:min-w-0" @click="cerrar">
            <X class="size-5" aria-hidden="true" />
          </button>
        </header>

        <div ref="contenido" class="flex-1 overflow-y-auto px-6 py-5"><slot /></div>

        <footer v-if="$slots.footer" class="flex flex-wrap justify-end gap-3 border-t border-line/60 px-6 py-4">
          <slot name="footer" />
        </footer>
      </div>
    </div>
    </Transition>
  </Teleport>
</template>
