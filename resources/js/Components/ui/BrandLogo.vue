<script setup>
import { Ticket } from 'lucide-vue-next';

/**
 * Marca KikiiTick: isotipo morado (boleto) + «Kikii**Tick**». Un solo componente para barra pública, B2B,
 * checkout, operación en sitio, panel y pies de página, para que la identidad no cambie entre layouts.
 */
defineProps({
  /** Muestra el isotipo morado junto al nombre. */
  conIsotipo: { type: Boolean, default: true },
  /** Texto claro para fondos oscuros (pie de página). */
  sobreOscuro: { type: Boolean, default: false },
  /** 'sm' para cabeceras compactas, 'md' para la barra principal. */
  tamano: { type: String, default: 'md', validator: (v) => ['sm', 'md'].includes(v) },
});
</script>

<template>
  <span class="inline-flex items-center gap-2" data-testid="brand-logo">
    <span
      v-if="conIsotipo"
      aria-hidden="true"
      class="flex shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm"
      :class="tamano === 'sm' ? 'size-7' : 'size-8'"
    >
      <Ticket :class="tamano === 'sm' ? 'size-4' : 'size-[18px]'" />
    </span>
    <span class="font-black tracking-tight" :class="[tamano === 'sm' ? 'text-base' : 'text-xl', sobreOscuro ? 'text-white' : 'text-ink']">
      Kikii<span :class="sobreOscuro ? 'text-indigo-300' : 'text-brand-text'">Tick</span>
    </span>
  </span>
</template>
