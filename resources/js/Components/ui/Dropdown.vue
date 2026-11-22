<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Menú desplegable accesible (patrón «menu button»): el disparador abre un panel con role="menu"; los
 * elementos del panel llevan role="menuitem". Esc cierra y devuelve el foco, las flechas/Inicio/Fin mueven el
 * foco, Tab o un clic fuera lo cierran, y elegir una opción también.
 */
defineProps({
  /** Nombre accesible del botón y del menú. */
  etiqueta: { type: String, required: true },
  claseDisparador: { type: String, default: '' },
  /** Ancho del panel (clases de Tailwind). */
  clasePanel: { type: String, default: 'w-64' },
  /** Alineación del panel respecto del disparador. */
  alinear: { type: String, default: 'derecha', validator: (v) => ['derecha', 'izquierda'].includes(v) },
});

const abierto = ref(false);
const raiz = ref(null);
const disparador = ref(null);
const panel = ref(null);

const opciones = () => [...(panel.value?.querySelectorAll('[role="menuitem"]') ?? [])];
const enfocar = (i) => { const o = opciones(); if (o.length) o[(i + o.length) % o.length].focus(); };

const abrir = async (enfocarPrimera = false) => {
  abierto.value = true;
  await nextTick();
  if (enfocarPrimera) enfocar(0);
};
const cerrar = (devolverFoco = false) => {
  if (!abierto.value) return;
  abierto.value = false;
  if (devolverFoco) nextTick(() => disparador.value?.focus());
};
const alternar = () => (abierto.value ? cerrar() : abrir());

const alTeclearPanel = (e) => {
  const o = opciones();
  const i = o.indexOf(document.activeElement);
  if (e.key === 'ArrowDown') { e.preventDefault(); enfocar(i + 1); }
  else if (e.key === 'ArrowUp') { e.preventDefault(); enfocar(i - 1); }
  else if (e.key === 'Home') { e.preventDefault(); enfocar(0); }
  else if (e.key === 'End') { e.preventDefault(); enfocar(o.length - 1); }
  else if (e.key === 'Escape') { e.preventDefault(); cerrar(true); }
  else if (e.key === 'Tab') cerrar();
};
const alTeclearDisparador = (e) => {
  if (e.key === 'ArrowDown') { e.preventDefault(); abrir(true); }
  else if (e.key === 'Escape') cerrar(true);
};
// Elegir una opción cierra el menú (el consumidor no tiene que cablear cada enlace).
const alClicPanel = (e) => { if (e.target.closest('[role="menuitem"]')) cerrar(); };
const alPulsarFuera = (e) => { if (abierto.value && !raiz.value?.contains(e.target)) cerrar(); };

onMounted(() => document.addEventListener('pointerdown', alPulsarFuera));
onBeforeUnmount(() => document.removeEventListener('pointerdown', alPulsarFuera));
defineExpose({ cerrar });
</script>

<template>
  <div ref="raiz" class="relative">
    <button
      ref="disparador"
      type="button"
      :aria-label="etiqueta"
      aria-haspopup="menu"
      :aria-expanded="abierto ? 'true' : 'false'"
      :class="claseDisparador"
      @click="alternar"
      @keydown="alTeclearDisparador"
    >
      <slot name="disparador" :abierto="abierto" />
    </button>

    <div
      v-if="abierto"
      ref="panel"
      role="menu"
      :aria-label="etiqueta"
      class="absolute z-50 mt-2 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-line/60 bg-surface text-ink shadow-xl"
      :class="[clasePanel, alinear === 'derecha' ? 'right-0' : 'left-0']"
      @keydown="alTeclearPanel"
      @click="alClicPanel"
    >
      <slot />
    </div>
  </div>
</template>
