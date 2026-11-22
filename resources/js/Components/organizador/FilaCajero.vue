<script setup>
import { computed } from 'vue';
import { CircleCheck, Lock, TrendingDown, TrendingUp } from 'lucide-vue-next';
import FormField from '../ui/FormField.vue';
import InputMoneda from '../ui/InputMoneda.vue';
import MoneyText from '../ui/MoneyText.vue';
import { formatMxn } from '../../utils/format';

/**
 * Una caja (cajero) en el corte: lo esperado del sistema, el efectivo contado (lo captura el organizador) y la diferencia en
 * texto + icono (nunca solo color). Con el corte ya cerrado la fila es de solo lectura.
 */
const props = defineProps({
  cajero: { type: Object, required: true },
  diferencia: { type: Number, default: null },
  error: { type: String, default: '' },
  trabajando: { type: Boolean, default: false },
});
const contado = defineModel('contado', { type: [Number, null], default: null });
const notas = defineModel('notas', { type: String, default: '' });
const emit = defineEmits(['cerrar']);

const corte = computed(() => props.cajero.corte);
const dif = computed(() => (corte.value ? corte.value.diferencia : props.diferencia));
const resultado = computed(() => {
  if (dif.value === null) return null;
  if (dif.value === 0) return { icono: CircleCheck, texto: 'Caja cuadrada', clase: 'text-cta dark:text-emerald-300' };
  if (dif.value > 0) return { icono: TrendingUp, texto: `Sobrante de ${formatMxn(dif.value)}`, clase: 'text-amber-800 dark:text-amber-300' };

  return { icono: TrendingDown, texto: `Faltante de ${formatMxn(Math.abs(dif.value))}`, clase: 'text-danger dark:text-rose-300' };
});
</script>

<template>
  <li class="space-y-3 py-4" data-testid="fila-cajero">
    <div class="flex flex-wrap items-start justify-between gap-2">
      <div class="min-w-0">
        <p class="break-words font-bold text-ink">{{ cajero.nombre }}</p>
        <p class="text-xs text-ink-muted">{{ cajero.ventas }} {{ cajero.ventas === 1 ? 'orden' : 'órdenes' }} · {{ cajero.boletos }} boletos</p>
      </div>
      <p v-if="corte" data-testid="corte-cerrado" class="badge-ok"><Lock class="size-3.5" aria-hidden="true" /> Corte cerrado</p>
    </div>

    <dl class="grid grid-cols-3 gap-3 text-sm">
      <div class="min-w-0"><dt class="text-xs text-ink-muted">Total</dt><dd class="font-semibold text-ink"><MoneyText :valor="cajero.total" /></dd></div>
      <div class="min-w-0"><dt class="text-xs text-ink-muted">Efectivo esperado</dt><dd class="font-semibold text-ink" data-testid="efectivo-esperado"><MoneyText :valor="cajero.efectivo" /></dd></div>
      <div class="min-w-0"><dt class="text-xs text-ink-muted">Terminal</dt><dd class="font-semibold text-ink"><MoneyText :valor="cajero.tarjeta" /></dd></div>
    </dl>

    <div v-if="corte" class="grid gap-3 text-sm sm:grid-cols-2" data-testid="corte-detalle">
      <p class="text-ink-muted">Efectivo contado: <MoneyText :valor="corte.efectivo_contado" class="font-bold text-ink" /></p>
      <p v-if="resultado" :class="['inline-flex items-center gap-1.5 font-bold', resultado.clase]" data-testid="diferencia"><component :is="resultado.icono" class="size-4" aria-hidden="true" /> {{ resultado.texto }}</p>
      <p v-if="corte.observaciones" class="text-xs text-ink-muted sm:col-span-2">Observaciones: {{ corte.observaciones }}</p>
    </div>

    <form v-else class="grid items-start gap-3 sm:grid-cols-6" novalidate @submit.prevent="emit('cerrar')">
      <FormField v-slot="{ id, describedby }" label="Efectivo contado" requerido class="sm:col-span-2" :error="error">
        <InputMoneda :id="id" v-model="contado" data-testid="efectivo-contado" placeholder="Ej. 1500" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id }" label="Observaciones" ayuda="Opcional." class="sm:col-span-3">
        <input :id="id" v-model="notas" class="field" maxlength="500" placeholder="Ej. Faltó un billete de $50" />
      </FormField>
      <div class="sm:col-span-6" aria-live="polite">
        <p v-if="resultado" :class="['inline-flex items-center gap-1.5 text-sm font-bold', resultado.clase]" data-testid="diferencia"><component :is="resultado.icono" class="size-4" aria-hidden="true" /> {{ resultado.texto }}</p>
        <p v-else class="text-xs text-ink-muted">Captura el efectivo contado para ver si sobra o falta.</p>
      </div>
      <div class="sm:col-span-6"><button type="submit" data-testid="cerrar-corte" class="btn-primary px-4 py-2 text-sm" :disabled="trabajando || contado === null">Cerrar corte de {{ cajero.nombre }}</button></div>
    </form>
  </li>
</template>
