<script setup>
import { Banknote, CreditCard } from 'lucide-vue-next';
import MoneyText from '../ui/MoneyText.vue';

/** Lista cronológica de las ventas del día del cajero: hora, evento, boletos, método y total. Sin acciones. */
defineProps({ ventas: { type: Array, required: true } });
</script>

<template>
  <ul class="divide-y divide-line/50" aria-label="Ventas de hoy" data-testid="ventas-del-dia">
    <li v-for="v in ventas" :key="v.folio" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 text-sm" data-testid="venta-dia">
      <div class="min-w-0">
        <p class="break-words font-semibold text-ink">{{ v.evento }}</p>
        <p class="text-xs text-ink-muted"><span class="tabular">{{ v.hora }}</span> · {{ v.folio }} · {{ v.boletos }} {{ v.boletos === 1 ? 'boleto' : 'boletos' }}</p>
      </div>
      <div class="flex items-center gap-3">
        <span class="inline-flex items-center gap-1 text-xs text-ink-muted"><component :is="v.metodo_pago === 'efectivo' ? Banknote : CreditCard" class="size-4" aria-hidden="true" /> {{ v.metodo_pago === 'efectivo' ? 'Efectivo' : 'Terminal' }}</span>
        <MoneyText :valor="v.total" class="font-bold text-ink" />
      </div>
    </li>
  </ul>
</template>
