<script setup>
import MoneyText from '../ui/MoneyText.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import EventoResumen from '../orden/EventoResumen.vue';

/** Orden devuelta, por devolver o con contracargo: sin QR; solo qué pasó y su importe. */
defineProps({ orden: { type: Object, required: true } });
</script>

<template>
  <article data-testid="orden-devuelta" class="card flex min-w-0 flex-col gap-4 p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <StatusBadge dominio="venta" :valor="orden.estatus_pago" />
      <span class="font-mono text-xs text-ink-muted">{{ orden.folio }}</span>
    </div>
    <EventoResumen :evento="orden.evento" />
    <p class="text-xs text-ink-muted">Los boletos de esta orden ya no permiten el ingreso.</p>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <router-link :to="{ name: 'ConfirmacionCompra', params: { ordenId: orden.id } }" class="inline-flex min-h-11 items-center text-sm font-bold text-brand-text underline">Ver detalle</router-link>
      <span class="text-sm font-black text-ink"><MoneyText :valor="orden.monto_total" /></span>
    </div>
  </article>
</template>
