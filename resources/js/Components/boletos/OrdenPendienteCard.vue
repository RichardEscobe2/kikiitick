<script setup>
import { Clock, Store } from 'lucide-vue-next';
import MoneyText from '../ui/MoneyText.vue';
import SlaCountdown from '../ui/SlaCountdown.vue';
import EventoResumen from '../orden/EventoResumen.vue';

/** Orden de efectivo (OXXO) apartada y aún sin pagar: cuenta regresiva y acceso directo a su ficha. Sin QR hasta que se acredite. */
defineProps({ orden: { type: Object, required: true } });
const emit = defineEmits(['vencida']);
</script>

<template>
  <article data-testid="orden-pendiente" class="card flex flex-col gap-4 border-amber-300 p-5 dark:border-amber-700">
    <div class="flex items-start justify-between gap-3">
      <span class="badge bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200"><Clock class="size-3.5" aria-hidden="true" /> Pendiente de pago</span>
      <span class="font-mono text-xs text-ink-muted">{{ orden.folio }}</span>
    </div>
    <EventoResumen :evento="orden.evento" />
    <ul v-if="orden.boletos?.length" class="rounded-xl bg-surface-low p-3 text-xs text-ink-muted" aria-label="Butacas apartadas">
      <li v-for="(b, i) in orden.boletos" :key="i">{{ b.seccion_pasillo }} · Fila {{ b.fila_palco }} · Asiento {{ b.numero_asiento }}</li>
    </ul>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <SlaCountdown v-if="orden.pago_expira_at" :hasta="orden.pago_expira_at" formato="largo" etiqueta="Vence en" :umbral-urgente-seg="3600" @expirado="emit('vencida')" />
      <span class="text-sm font-black text-ink"><MoneyText :valor="orden.monto_total" /></span>
    </div>
    <router-link :to="{ name: 'FichaOxxo', params: { ordenId: orden.id } }" class="btn-primary justify-center py-2.5 text-sm"><Store class="size-4" aria-hidden="true" /> Ver cómo pagar en OXXO</router-link>
  </article>
</template>
