<script setup>
import { CONTRATO_ORGANIZADORES } from '../../utils/textosLegales';

/** Texto legal en secciones (RN-28): una sola fuente para las páginas públicas y para la aceptación. Por defecto, el contrato de organizadores. */
defineProps({
  secciones: { type: Array, default: () => CONTRATO_ORGANIZADORES },
  compacto: { type: Boolean, default: false },
});
</script>

<template>
  <div class="space-y-4">
    <section v-for="[titulo, texto] in secciones" :key="titulo" :class="compacto ? 'space-y-1' : 'card space-y-2 p-6'">
      <h2 :class="compacto ? 'text-sm font-bold text-ink' : 'text-lg font-bold text-ink'">{{ titulo }}</h2>
      <p :class="compacto ? 'text-xs leading-relaxed text-ink-muted' : 'text-sm leading-relaxed text-ink-muted'">{{ texto }}</p>
    </section>
  </div>
</template>
