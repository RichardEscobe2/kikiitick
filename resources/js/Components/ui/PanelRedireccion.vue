<script setup>
import { nextTick, onMounted, ref } from 'vue';
import { CircleCheck } from 'lucide-vue-next';

/**
 * Panel de éxito con redirección diferida: título, cuenta regresiva visible, barra de progreso y botón para
 * ir ya. El lector de pantalla oye el éxito una sola vez (el contador que cambia cada segundo va `aria-hidden`).
 * La animación de la barra se omite con `prefers-reduced-motion` (queda solo el conteo en texto).
 */
const props = defineProps({
  titulo: { type: String, required: true },
  /** Texto antes del contador: «Te llevamos a iniciar sesión en». */
  mensaje: { type: String, required: true },
  restante: { type: Number, required: true },
  /** Duración total en segundos (para la animación de la barra). */
  duracion: { type: Number, default: 3 },
  accion: { type: String, required: true },
});
defineEmits(['ir']);

const llena = ref(false);
const boton = ref(null);

onMounted(async () => {
  await nextTick();
  llena.value = true; // dispara la transición de ancho 0 → 100 %
  boton.value?.focus();
});
</script>

<template>
  <div role="status" data-testid="panel-redireccion" class="mt-5 space-y-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-800 dark:bg-emerald-950 text-center">
    <CircleCheck class="mx-auto size-9 text-cta dark:text-emerald-300" aria-hidden="true" />
    <p class="text-base font-bold text-ink">{{ titulo }}</p>
    <p class="text-sm text-ink-muted">
      {{ mensaje }}
      <span data-testid="restante" class="font-bold tabular-nums text-ink" aria-hidden="true">{{ restante }} s</span>
    </p>

    <div
      class="h-2 overflow-hidden rounded-full bg-line/70"
      role="progressbar"
      aria-label="Redirección en curso"
      :aria-valuenow="Math.round(((props.duracion - restante) / props.duracion) * 100)"
      aria-valuemin="0"
      aria-valuemax="100"
    >
      <div class="barra h-full rounded-full bg-cta" :style="{ width: llena ? '100%' : '0%', transitionDuration: `${duracion}s` }"></div>
    </div>

    <button ref="boton" type="button" data-testid="ir-ya" class="btn-primary w-full py-3" @click="$emit('ir')">{{ accion }}</button>
  </div>
</template>

<style scoped>
.barra { transition-property: width; transition-timing-function: linear; }
@media (prefers-reduced-motion: reduce) {
  .barra { transition: none !important; width: 100% !important; opacity: 0.35; }
}
</style>
