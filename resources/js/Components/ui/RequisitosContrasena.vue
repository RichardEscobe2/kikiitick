<script setup>
import { computed } from 'vue';
import { Check, Circle } from 'lucide-vue-next';
import { requisitosContrasena } from '../../composables/useSaneoFormulario';

/** Lista en vivo de los requisitos de contraseña (misma política que `ReglasContrasena` del servidor). El estado se anuncia con texto, no solo con color. */
const props = defineProps({ contrasena: { type: String, default: '' } });
const requisitos = computed(() => requisitosContrasena(props.contrasena));
</script>

<template>
  <ul class="mt-3 space-y-1.5 rounded-xl border border-line/50 bg-surface-low p-3" aria-label="Requisitos de la contraseña">
    <li
      v-for="r in requisitos"
      :key="r.clave"
      data-testid="requisito"
      :data-cumplido="String(r.cumplido)"
      class="flex items-center gap-2 text-xs"
      :class="r.cumplido ? 'font-semibold text-cta dark:text-emerald-300' : 'text-ink-muted'"
    >
      <Check v-if="r.cumplido" class="size-4" aria-hidden="true" />
      <Circle v-else class="size-4" aria-hidden="true" />
      {{ r.texto }}
      <span class="sr-only">{{ r.cumplido ? '(cumplido)' : '(pendiente)' }}</span>
    </li>
  </ul>
</template>
