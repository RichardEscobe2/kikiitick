<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Loader2, Lock } from 'lucide-vue-next';
import MoneyText from '../ui/MoneyText.vue';

/** Pantalla de continuidad mientras se abre la pasarela. No afirma nada sobre el pago: eso lo confirma el servidor. */
const props = defineProps({
  total: { type: Number, required: true },
  efectivo: { type: Boolean, default: false },
  /** URL de pago, cuando ya existe la orden. */
  url: { type: String, default: '' },
});
const emit = defineEmits(['abrir']);

// Si la pasarela tarda, se ofrece abrirla a mano para que nadie quede atrapado en esta pantalla.
const tarda = ref(false);
let reloj = 0;
onMounted(() => { reloj = setTimeout(() => { tarda.value = true; }, 6000); });
onBeforeUnmount(() => clearTimeout(reloj));
</script>

<template>
  <Teleport to="body">
    <div role="alertdialog" aria-modal="true" aria-label="Conectando con Mercado Pago" data-testid="transicion-pago" class="fixed inset-0 z-[70] flex flex-col items-center justify-center gap-5 bg-canvas px-8 pb-[env(safe-area-inset-bottom)] pt-[env(safe-area-inset-top)] text-center">
      <span class="relative flex size-24 items-center justify-center">
        <Loader2 class="absolute inset-0 size-24 animate-spin text-brand-text" :stroke-width="1.25" aria-hidden="true" />
        <Lock class="size-9 text-cta-accent" aria-hidden="true" />
      </span>
      <div role="status" aria-live="polite">
        <p class="text-xl font-black text-ink">{{ !url ? 'Preparando tu orden…' : efectivo ? 'Abriendo tu ficha de pago…' : 'Conectando con Mercado Pago…' }}</p>
        <p class="mt-2 text-sm text-ink-muted">{{ efectivo ? 'La ficha para pagar en OXXO se genera en Mercado Pago.' : 'Ahí escribes los datos de tu tarjeta. KikiiTick no los recibe.' }}</p>
      </div>
      <p class="text-3xl font-black text-brand-text"><MoneyText :valor="props.total" /></p>
      <div v-if="tarda && url" class="w-full max-w-xs">
        <p class="mb-2 text-xs text-ink-muted">¿No se abrió?</p>
        <button type="button" data-testid="abrir-pago" class="btn-primary min-h-12 w-full text-sm" @click="emit('abrir')">Abrir Mercado Pago</button>
      </div>
      <p v-else class="text-xs text-ink-muted">No cierres la aplicación.</p>
    </div>
  </Teleport>
</template>
