<script setup>
import { computed } from 'vue';
import { Ticket } from 'lucide-vue-next';
import MoneyText from '../ui/MoneyText.vue';
import { clasificarOrdenes, resumenBoletos } from '../../utils/boletos';

/** Resumen de compras del perfil, derivado de «Mis boletos»: boletos activos, órdenes pagadas y total pagado. */
const props = defineProps({ ordenes: { type: Array, default: () => [] } });

const grupos = computed(() => clasificarOrdenes(props.ordenes));
const pagadas = computed(() => [...grupos.value.proximas, ...grupos.value.pasadas]);
const resumen = computed(() => resumenBoletos(grupos.value.proximas));
const total = computed(() => pagadas.value.reduce((n, o) => n + Number(o.monto_total || 0), 0));
</script>

<template>
  <dl data-testid="resumen-compras" class="mt-4 grid grid-cols-3 gap-3 text-center">
    <div class="rounded-2xl bg-surface-low p-3"><dt class="text-xs text-ink-muted">Boletos activos</dt><dd class="mt-0.5 flex items-center justify-center gap-1 text-lg font-black text-ink" data-testid="activos"><Ticket class="size-4 text-brand-text" aria-hidden="true" />{{ resumen.activos }}</dd></div>
    <div class="rounded-2xl bg-surface-low p-3"><dt class="text-xs text-ink-muted">Órdenes pagadas</dt><dd class="mt-0.5 text-lg font-black text-ink" data-testid="ordenes">{{ pagadas.length }}</dd></div>
    <div class="rounded-2xl bg-surface-low p-3"><dt class="text-xs text-ink-muted">Total pagado</dt><dd class="mt-0.5 text-lg font-black text-ink" data-testid="total"><MoneyText :valor="total" :mostrar-moneda="false" /></dd></div>
  </dl>
</template>
