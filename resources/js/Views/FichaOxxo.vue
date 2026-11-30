<script setup>
import { ZONA } from '../utils/zona';
import Esqueleto from '../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Clock, Printer, Store, TriangleAlert } from 'lucide-vue-next';
import DesgloseOrden from '../Components/orden/DesgloseOrden.vue';
import EventoResumen from '../Components/orden/EventoResumen.vue';
import MoneyText from '../Components/ui/MoneyText.vue';
import SlaCountdown from '../Components/ui/SlaCountdown.vue';
import { useApi } from '../composables/useApi';
import { estadoOrden, vencimientoEfectivo } from '../utils/orden';

const route = useRoute();
const api = useApi();

const cargando = ref(true);
const error = ref('');
const orden = ref(null);

const estado = computed(() => (orden.value ? estadoOrden(orden.value) : null));
// Límite real de pago que informa el servidor (butacas apartadas); respaldo: el plazo de efectivo desde la compra.
const vencimiento = computed(() => (orden.value?.pago_expira_at ? new Date(orden.value.pago_expira_at) : vencimientoEfectivo(orden.value?.fecha_venta)));
const formatearFecha = (f) => (f ? f.toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'long', timeStyle: 'short' }) : '');

const imprimir = () => window.print();

onMounted(async () => {
  try {
    orden.value = await api.get(`/api/ventas/${route.params.ordenId}`, { silencioso: true });
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
});
</script>

<template>
  <div class="mx-auto w-full max-w-md py-4">
    <Esqueleto v-if="cargando" tipo="detalle" texto="Cargando tu orden…" class="py-20 text-center text-sm font-medium text-ink-muted" />

    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <h1 class="titulo-pagina mb-1 text-lg font-bold text-ink">No pudimos encontrar la orden</h1>
      <p role="alert" class="mb-4 text-sm text-ink-muted">{{ error }}</p>
      <router-link to="/" class="btn-primary px-4 py-2 text-sm">Volver al inicio</router-link>
    </div>

    <template v-else>
      <header class="mb-6 text-center print:hidden">
        <Store class="mx-auto mb-2 size-10 text-brand-text" aria-hidden="true" />
        <h1 class="titulo-pagina text-2xl font-black text-ink">Pago en efectivo en OXXO</h1>
        <p class="mt-1 text-sm text-ink-muted">Resumen de tu orden {{ orden.folio }}</p>
      </header>

      <div id="voucher-card" class="card overflow-hidden">
        <div class="bg-night-1 py-4 text-center text-white">
          <p class="text-xs tracking-widest text-gray-300">KikiiTick · Orden</p>
          <p class="font-mono text-lg font-black">{{ orden.folio }}</p>
        </div>
        <div class="space-y-5 p-6">
          <div class="rounded-xl bg-surface-low p-4 text-center">
            <p class="text-xs font-bold text-ink-muted">Monto a pagar</p>
            <p data-testid="monto" class="text-3xl font-black text-brand-text"><MoneyText :valor="orden.monto_total" /></p>
          </div>

          <EventoResumen :evento="orden.evento" />

          <template v-if="estado === 'pendiente_oxxo'">
            <div class="flex justify-center"><SlaCountdown :hasta="vencimiento" formato="largo" etiqueta="Tiempo para pagar:" :umbral-urgente-seg="3600" /></div>
            <p class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
              <Clock class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
              <span>Vence el <strong>{{ formatearFecha(vencimiento) }}</strong>. Tus asientos siguen apartados hasta entonces; si no se paga, se liberan solos.</span>
            </p>
            <ol class="list-inside list-decimal space-y-1.5 text-sm leading-relaxed text-ink-muted">
              <li>Abre la ficha que te mostró <strong>Mercado Pago</strong> al pagar (también te la envía por correo).</li>
              <li>Acude a una tienda OXXO y paga el monto exacto en efectivo.</li>
              <li>Cuando Mercado Pago acredite el pago, tus boletos se activan en <router-link to="/mis-boletos" class="font-semibold text-brand-text underline">Mis boletos</router-link>.</li>
            </ol>
            <ul v-if="orden.boletos?.length" class="rounded-xl bg-surface-low p-3 text-xs text-ink-muted" aria-label="Butacas apartadas">
              <li v-for="(b, i) in orden.boletos" :key="i">{{ b.seccion_pasillo }} · Fila {{ b.fila_palco }} · Asiento {{ b.numero_asiento }}</li>
            </ul>
            <DesgloseOrden :lineas="orden.lineas" :neto="orden.monto_neto" :comisiones="orden.total_comisiones" :total="orden.monto_total" />
            <p class="text-xs text-ink-muted">Esta página es un resumen de tu orden: la referencia de pago es la de Mercado Pago, no el folio de KikiiTick.</p>
          </template>

          <p v-else-if="estado === 'pagada'" data-testid="estado" class="text-center text-sm font-semibold text-cta dark:text-emerald-300">Esta orden ya está pagada. Tus boletos están en Mis boletos.</p>
          <p v-else data-testid="estado" class="text-center text-sm text-ink-muted">Esta orden ya no admite pago en efectivo ({{ estado === 'cancelada' ? 'se canceló y sus asientos se liberaron' : ['reembolso', 'reembolsada', 'contracargo'].includes(estado) ? 'el pago se devolvió y los boletos quedaron sin efecto' : 'el pago no se completó' }}).</p>
        </div>
      </div>

      <div class="mt-4 flex flex-col gap-3 sm:flex-row print:hidden">
        <button type="button" class="btn-ghost flex-1 py-3 text-sm" @click="imprimir">
          <Printer class="size-4" aria-hidden="true" /> Imprimir resumen
        </button>
        <router-link :to="{ name: 'ConfirmacionCompra', params: { ordenId: orden.id } }" class="btn-primary flex-1 py-3 text-sm">Ver estado de mi orden</router-link>
      </div>
    </template>
  </div>
</template>

<style>
@media print {
  body * { visibility: hidden; }
  #voucher-card, #voucher-card * { visibility: visible; }
  #voucher-card { position: absolute; left: 0; top: 0; width: 100%; }
}
</style>
