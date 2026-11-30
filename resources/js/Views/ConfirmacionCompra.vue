<script setup>
import { ZONA } from '../utils/zona';
import Esqueleto from '../Components/ui/Esqueleto.vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { CircleCheck, CircleX, Clock, Download, Ticket, TriangleAlert } from 'lucide-vue-next';
import QrBoleto from '../Components/QrBoleto.vue';
import BotonCopiar from '../Components/ui/BotonCopiar.vue';
import DesgloseOrden from '../Components/orden/DesgloseOrden.vue';
import EventoResumen from '../Components/orden/EventoResumen.vue';
import StatusBadge from '../Components/ui/StatusBadge.vue';
import { useApi } from '../composables/useApi';
import { estadoOrden, vencimientoEfectivo } from '../utils/orden';

const POLL_MS = 15000;
const route = useRoute();
const api = useApi();

const cargando = ref(true);
const error = ref('');
const orden = ref(null);
let timer = null;

const estado = computed(() => (orden.value ? estadoOrden(orden.value) : null));
// El servidor informa hasta cuándo siguen apartadas las butacas; el cálculo local solo es respaldo.
const vencimiento = computed(() => (orden.value?.pago_expira_at ? new Date(orden.value.pago_expira_at) : vencimientoEfectivo(orden.value?.fecha_venta)));
const formatearFecha = (f) => {
  const d = f instanceof Date ? f : f ? new Date(f) : null;

  return d ? d.toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'long', timeStyle: 'short' }) : '';
};

// Dinero devuelto o por devolver: los boletos ya no sirven.
const DEVUELTAS = {
  reembolso: { titulo: 'Te reembolsaremos esta orden', texto: 'Los boletos no son válidos. Pedimos la devolución de tu pago; el abono puede tardar según tu banco o medio de pago.' },
  reembolsada: { titulo: 'Esta orden se reembolsó', texto: 'El pago se devolvió y los boletos ya no permiten el ingreso.' },
  contracargo: { titulo: 'Esta orden tiene un contracargo', texto: 'El cobro fue desconocido ante el banco, así que los boletos ya no permiten el ingreso.' },
};
const devuelta = computed(() => DEVUELTAS[estado.value] ?? null);

const detener = () => { clearInterval(timer); timer = null; };

const cargar = async () => {
  try {
    // Mercado Pago agrega payment_id/status a esta URL al volver: se reenvían tal cual y el backend SOLO las usa
    // como puntero para re-verificar el pago contra su API (nunca confía en el status de la URL).
    orden.value = await api.get(`/api/ventas/${route.params.ordenId}`, { params: route.query, silencioso: true });
    error.value = '';
    // Mientras siga pendiente (OXXO confirma horas después por webhook) se refresca sola.
    if (orden.value.estatus_pago === 'pendiente') timer ??= setInterval(cargar, POLL_MS);
    else detener();
  } catch (e) {
    error.value = e.message;
    detener();
  } finally {
    cargando.value = false;
  }
};

const imprimir = () => window.print();

onMounted(cargar);
onUnmounted(detener);
</script>

<template>
  <div class="mx-auto w-full max-w-2xl">
    <Esqueleto v-if="cargando" siempre tipo="detalle" texto="Buscando tu orden…" class="py-20 text-center text-sm font-medium text-ink-muted" />

    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <h1 class="mb-1 text-lg font-bold text-ink">No pudimos encontrar esta orden</h1>
      <p role="alert" class="mb-4 text-sm text-ink-muted">{{ error }}</p>
      <router-link to="/" class="btn-primary px-4 py-2 text-sm">Volver al inicio</router-link>
    </div>

    <template v-else>
      <!-- Estado de la orden -->
      <section class="mb-6 rounded-2xl border p-6 text-center print:hidden" :class="{
        'border-emerald-200 bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950': estado === 'pagada',
        'border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-950': ['pendiente', 'pendiente_oxxo', 'reembolso'].includes(estado),
        'border-danger/30 bg-danger-soft': estado === 'fallida' || estado === 'contracargo',
        'border-line bg-surface-low': estado === 'cancelada' || estado === 'reembolsada',
      }" data-testid="estado" :data-estado="estado" aria-live="polite">
        <CircleCheck v-if="estado === 'pagada'" class="mx-auto mb-2 size-10 text-cta dark:text-emerald-300" aria-hidden="true" />
        <Clock v-else-if="['pendiente', 'pendiente_oxxo', 'reembolso'].includes(estado)" class="mx-auto mb-2 size-10 text-amber-700 dark:text-amber-300" aria-hidden="true" />
        <CircleX v-else class="mx-auto mb-2 size-10 text-danger dark:text-rose-300" aria-hidden="true" />

        <template v-if="estado === 'pagada'">
          <h1 class="text-2xl font-black text-ink">¡Compra confirmada!</h1>
          <p class="mt-1 text-sm text-ink-muted">Enviamos el comprobante a tu correo. Orden {{ orden.folio }}</p>
        </template>
        <template v-else-if="estado === 'pendiente'">
          <h1 class="text-xl font-black text-ink">Estamos confirmando tu pago</h1>
          <p class="mt-1 text-sm text-ink-muted">Orden {{ orden.folio }} · Mercado Pago está validando el cobro. Esta página se actualiza sola cuando se confirme.</p>
        </template>
        <template v-else-if="estado === 'pendiente_oxxo'">
          <h1 class="text-xl font-black text-ink">Tu orden espera el pago en OXXO</h1>
          <p class="mt-1 text-sm text-ink-muted">Orden {{ orden.folio }} · Paga con la ficha de Mercado Pago antes del <strong>{{ formatearFecha(vencimiento) }}</strong>. La confirmación puede tardar algunas horas y esta página se actualiza sola.</p>
          <router-link :to="{ name: 'FichaOxxo', params: { ordenId: orden.id } }" class="btn-primary mt-4 px-4 py-2 text-sm">Ver cómo pagar en OXXO</router-link>
        </template>
        <template v-else-if="devuelta">
          <h1 class="text-xl font-black text-ink">{{ devuelta.titulo }}</h1>
          <p class="mt-1 text-sm text-ink-muted">Orden {{ orden.folio }} · {{ devuelta.texto }}</p>
        </template>
        <template v-else-if="estado === 'cancelada'">
          <h1 class="text-xl font-black text-ink">Esta orden se canceló</h1>
          <p class="mt-1 text-sm text-ink-muted">Orden {{ orden.folio }} · El pago no se completó a tiempo, no se hizo ningún cargo y los asientos se liberaron.</p>
          <router-link v-if="orden.evento" :to="{ name: 'EventoLanding', params: { id: orden.evento.id } }" class="btn-primary mt-4 px-4 py-2 text-sm">Elegir asientos de nuevo</router-link>
        </template>
        <template v-else>
          <h1 class="text-xl font-black text-ink">El pago no se pudo procesar</h1>
          <p class="mt-1 text-sm text-ink-muted">Orden {{ orden.folio }} · No se realizó ningún cargo.</p>
          <router-link v-if="orden.evento" :to="{ name: 'EventoLanding', params: { id: orden.evento.id } }" class="btn-primary mt-4 px-4 py-2 text-sm">Intentar de nuevo</router-link>
        </template>
      </section>

      <!-- Boletos con QR: solo con el pago confirmado (RN-11) -->
      <section v-if="estado === 'pagada'" id="ticket-card" class="card mb-6 overflow-hidden" aria-label="Tus boletos">
        <div class="border-b border-line/50 p-5"><EventoResumen :evento="orden.evento" /></div>
        <ul class="divide-y divide-line/50 p-5">
          <li v-for="b in orden.boletos" :key="b.numero_control" data-testid="boleto" class="flex items-center gap-4 py-4 first:pt-0 last:pb-0">
            <QrBoleto :token="b.token_qr" :etiqueta="b.numero_control" :tamano="88" />
            <div class="min-w-0 flex-1">
              <p class="text-sm font-bold text-ink">{{ b.seccion_pasillo }}</p>
              <p class="text-xs text-ink-muted">Fila {{ b.fila_palco }} · Asiento {{ b.numero_asiento }}</p>
              <p class="mt-0.5 flex flex-wrap items-center gap-x-1 font-mono text-xs text-ink-muted">Folio {{ b.numero_control }} <BotonCopiar :texto="b.numero_control" etiqueta="número de control" class="print:hidden" /></p>
            </div>
            <StatusBadge dominio="acceso" :valor="b.estatus" />
          </li>
        </ul>
        <div class="space-y-3 bg-surface-low p-5">
          <DesgloseOrden :lineas="orden.lineas" :neto="orden.monto_neto" :comisiones="orden.total_comisiones" :total="orden.monto_total" etiqueta-total="Total pagado" />
          <p v-if="orden.requiere_factura" data-testid="factura" class="text-xs text-ink-muted">Solicitaste factura: quedó registrada con los datos fiscales de tu perfil.</p>
        </div>
      </section>

      <!-- Resumen sin QR mientras no esté pagada -->
      <section v-else-if="orden.evento" class="card mb-6 space-y-4 p-5 text-sm text-ink-muted" aria-label="Resumen de la orden">
        <EventoResumen :evento="orden.evento" />
        <ul v-if="orden.boletos?.length" class="text-xs">
          <li v-for="(b, i) in orden.boletos" :key="i">{{ b.seccion_pasillo }} · Fila {{ b.fila_palco }} · Asiento {{ b.numero_asiento }}</li>
        </ul>
        <DesgloseOrden :lineas="orden.lineas" :neto="orden.monto_neto" :comisiones="orden.total_comisiones" :total="orden.monto_total" />
        <p v-if="!devuelta">Los códigos QR aparecen aquí cuando se confirme el pago.</p>
      </section>

      <div class="flex flex-col gap-3 sm:flex-row print:hidden">
        <template v-if="estado === 'pagada'">
          <button type="button" class="btn-ghost flex-1 py-3 text-sm" @click="imprimir"><Download class="size-4" aria-hidden="true" /> Imprimir o guardar como PDF</button>
          <router-link :to="{ name: 'MisBoletos' }" class="btn-primary flex-1 py-3 text-sm"><Ticket class="size-4" aria-hidden="true" /> Ver mis boletos</router-link>
        </template>
        <router-link v-else to="/" class="btn-ghost flex-1 py-3 text-sm">Volver al inicio</router-link>
      </div>
    </template>
  </div>
</template>

<style>
@media print {
  body * { visibility: hidden; }
  #ticket-card, #ticket-card * { visibility: visible; }
  #ticket-card { position: absolute; left: 0; top: 0; width: 100%; }
}
</style>
