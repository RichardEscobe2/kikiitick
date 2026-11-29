<script setup>
import Esqueleto from '../Components/ui/Esqueleto.vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { CreditCard, Lock, Store } from 'lucide-vue-next';
import EventoResumen from '../Components/orden/EventoResumen.vue';
import DatosFacturaCheckout from '../Components/orden/DatosFacturaCheckout.vue';
import MoneyText from '../Components/ui/MoneyText.vue';
import BarraAccion from '../Components/movil/BarraAccion.vue';
import TransicionPago from '../Components/movil/TransicionPago.vue';
import ModalBase from '../Components/ui/ModalBase.vue';
import { useEsMovil } from '../composables/useDispositivo';
import { useNativo } from '../composables/useNativo';
import { useApi } from '../composables/useApi';
import { useCountdown } from '../composables/useCountdown';
import { useReserva } from '../composables/useReserva';

const route = useRoute();
const router = useRouter();
const api = useApi();
const { abrirEnlaceExterno } = useNativo();
const esMovil = useEsMovil();
const desgloseAbierto = ref(false);
// Pantalla de continuidad hacia la pasarela (móvil): el total se congela porque la reserva se limpia al crear la orden.
const urlPago = ref('');
const totalEnPago = ref(0);
// Al volver con «atrás» desde Mercado Pago el navegador restaura la página: la pantalla de espera no debe seguir ahí.
const alRestaurar = (e) => { if (e.persisted) urlPago.value = ''; };
window.addEventListener('pageshow', alRestaurar);
onUnmounted(() => window.removeEventListener('pageshow', alRestaurar));
const { reserva, limpiar, vigentePara, sincronizar } = useReserva();

const cargando = ref(true);
const errorMsg = ref('');
const evento = ref(null);
const teatro = ref(null);
const metodoPago = ref('tarjeta'); // 'tarjeta' | 'oxxo' (ambos por Mercado Pago Checkout Pro)
const procesandoPago = ref(false);
const tieneDatosFiscales = ref(false);
const requiereFactura = ref(false);
const facturaLista = ref(false);

const METODOS = [
  { id: 'tarjeta', icono: CreditCard, etiqueta: 'Tarjeta' },
  { id: 'oxxo', icono: Store, etiqueta: 'Efectivo en OXXO' },
];

const formatearFecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { dateStyle: 'long', timeStyle: 'short' }) : '');
const subtotal = computed(() => reserva.asientos.reduce((a, s) => a + Number(s.precio_base || 0), 0));
// Cargo por boleto congelado al elegirlo (fijo del evento + el de su zona); respaldo: el del evento.
const comisionTotal = computed(() => reserva.asientos.reduce((a, s) => a + Number(s.comision ?? evento.value?.comision_por_boleto ?? 0), 0));
const total = computed(() => subtotal.value + comisionTotal.value);

// El reloj visible lo pinta CheckoutLayout (meta.temporizador); aquí solo se actúa al vencer.
const volverPorExpiracion = () => {
  limpiar();
  router.replace({ name: 'EventoLanding', params: { id: route.params.id }, query: { expirada: '1' } });
};
// El vencimiento solo cuenta cuando la reserva está confirmada (en una pestaña nueva se trae primero del servidor).
const reservaLista = ref(false);
useCountdown(computed(() => (reservaLista.value ? reserva.expiraEn : Number.MAX_SAFE_INTEGER)), { onExpire: volverPorExpiracion });

// Mercado Pago Checkout Pro: se crea la orden y se redirige a `init_point`. Nunca capturamos datos de tarjeta aquí.
const pagar = async () => {
  errorMsg.value = '';
  procesandoPago.value = true;
  totalEnPago.value = total.value;
  try {
    const data = await api.post('/api/boletos/comprar', {
      evento_id: Number(route.params.id),
      asiento_ids: reserva.asientos.map((a) => a.id),
      metodo_pago: metodoPago.value,
      requiere_factura: requiereFactura.value,
    }, { silencioso: true });

    urlPago.value = data.init_point ?? '';
    limpiar();
    // En la app el pago se abre en Custom Tabs y la web queda en la orden, que consulta el estado al servidor.
    if (data.init_point && !abrirEnlaceExterno(data.init_point)) return;
    router.push({ name: 'ConfirmacionCompra', params: { ordenId: data.venta_id } });
  } catch (e) {
    // La reserva sigue vigente: el comprador puede reintentar sin perder sus asientos.
    errorMsg.value = e.message;
  } finally {
    procesandoPago.value = false;
  }
};

onMounted(async () => {
  // Sin reserva vigente de este evento (refresco tardío, enlace directo, expirada): de vuelta al mapa.
  // Si no está en este navegador (pestaña nueva desde el banner, otro dispositivo), se pide al servidor antes de rendirse.
  if (!vigentePara(route.params.id)) await sincronizar(api);
  if (!vigentePara(route.params.id)) {
    router.replace({ name: 'EventoLanding', params: { id: route.params.id } });
    return;
  }
  reservaLista.value = true;

  const [mapa, fiscales] = await Promise.allSettled([
    api.get(`/api/eventos/${route.params.id}/mapa`, { silencioso: true }),
    api.get('/api/perfil/datos-fiscales', { silencioso: true }),
  ]);
  if (mapa.status === 'fulfilled') {
    evento.value = mapa.value.evento;
    teatro.value = mapa.value.teatro;
  } else {
    errorMsg.value = 'No se pudieron cargar los datos del evento, pero tu reserva sigue activa.';
  }
  tieneDatosFiscales.value = fiscales.status === 'fulfilled' && !!fiscales.value.data;
  cargando.value = false;
});
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 class="titulo-pagina text-xl font-black text-ink">Confirma y paga tu orden</h1>
        <p v-if="evento" class="text-sm text-ink-muted">{{ evento.titulo }} · {{ formatearFecha(evento.fecha_hora) }}</p>
      </div>
      <router-link :to="{ name: 'EventoLanding', params: { id: route.params.id } }" class="text-sm font-bold text-brand-text hover:underline">Volver al evento</router-link>
    </div>

    <p v-if="errorMsg" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ errorMsg }}</p>

    <Esqueleto v-if="cargando" tipo="detalle" texto="Preparando tu orden…" class="card py-16 text-center text-sm text-ink-muted" />

    <div v-else class="grid grid-cols-1 items-start gap-6 lg:grid-cols-5">
      <section class="card p-6 lg:col-span-3" aria-labelledby="t-resumen">
        <EventoResumen :evento="evento" :teatro="teatro" class="mb-5 border-b border-line/50 pb-5" />
        <h2 id="t-resumen" class="border-b border-line/50 pb-3 text-sm font-bold text-ink">Resumen de tu orden</h2>
        <ul class="divide-y divide-line/50">
          <li v-for="s in reserva.asientos" :key="s.id" class="flex items-center justify-between gap-3 py-3 text-sm">
            <div class="min-w-0">
              <p class="truncate font-semibold text-ink">{{ s.nombre_zona }} · Asiento <span class="font-mono">{{ s.etiqueta }}</span></p>
              <p class="text-xs text-ink-muted">{{ teatro?.nombre }}</p>
            </div>
            <MoneyText :valor="s.precio_base" :mostrar-moneda="false" class="font-bold text-ink" />
          </li>
        </ul>
        <dl class="space-y-2 border-t border-line/50 pt-4 text-sm">
          <div class="flex justify-between text-ink-muted"><dt>Cantidad de boletos</dt><dd data-testid="cantidad">{{ reserva.asientos.length }}</dd></div>
          <div class="flex justify-between text-ink-muted"><dt>Subtotal boletos</dt><dd data-testid="subtotal"><MoneyText :valor="subtotal" :mostrar-moneda="false" /></dd></div>
          <div class="flex justify-between text-ink-muted"><dt>Cargo por servicio</dt><dd data-testid="comisiones"><MoneyText :valor="comisionTotal" :mostrar-moneda="false" /></dd></div>
          <div class="flex justify-between border-t border-line/50 pt-2 text-lg font-black text-ink">
            <dt>Total a pagar</dt><dd data-testid="total" class="text-brand-text"><MoneyText :valor="total" /></dd>
          </div>
        </dl>
      </section>

      <section class="card p-6 ring-1 ring-brand lg:sticky lg:top-6 lg:col-span-2" aria-labelledby="t-pago">
        <h2 id="t-pago" class="border-b border-line/50 pb-3 text-sm font-bold text-ink">Método de pago</h2>

        <div class="mb-4 mt-4 grid grid-cols-2 gap-2" role="radiogroup" aria-label="Método de pago">
          <button
            v-for="m in METODOS"
            :key="m.id"
            type="button"
            role="radio"
            :aria-checked="metodoPago === m.id"
            :class="['flex items-center justify-center gap-1.5 rounded-xl border-2 py-2.5 text-xs font-bold transition-all', metodoPago === m.id ? 'border-brand bg-brand-soft text-brand-text' : 'border-line text-ink-muted hover:border-brand/40']"
            @click="metodoPago = m.id"
          >
            <component :is="m.icono" class="size-4" aria-hidden="true" /> {{ m.etiqueta }}
          </button>
        </div>

        <p v-if="metodoPago === 'tarjeta'" class="mb-4 rounded-xl bg-surface-low p-3.5 text-xs leading-relaxed text-ink-muted">
          Te llevamos a la página de pago de <strong>Mercado Pago</strong>: ahí escribes los datos de tu tarjeta. KikiiTick no los recibe ni los guarda.
        </p>
        <p v-else class="mb-4 rounded-xl bg-surface-low p-3.5 text-xs leading-relaxed text-ink-muted">
          Pagarás en efectivo en una tienda <strong>OXXO</strong> con la ficha que te muestra Mercado Pago. Tus asientos quedan apartados 24 horas.
        </p>

        <div v-if="esMovil" class="mb-4 space-y-3 text-sm">
          <label class="flex min-h-11 cursor-pointer items-center gap-3">
            <input v-model="requiereFactura" type="checkbox" data-testid="requiere-factura" class="size-5 rounded border-line accent-brand" />
            <span class="font-semibold text-ink">Requiero factura</span>
          </label>
          <DatosFacturaCheckout v-if="requiereFactura" @listo="(v) => (facturaLista = v)" />
        </div>

        <div v-else class="mb-4 text-sm">
          <label class="flex items-start gap-2" :class="tieneDatosFiscales ? 'cursor-pointer' : 'opacity-70'">
            <input v-model="requiereFactura" type="checkbox" class="mt-1 size-4 rounded border-line accent-brand" :disabled="!tieneDatosFiscales" />
            <span class="text-ink">Requiero factura</span>
          </label>
          <p v-if="!tieneDatosFiscales" class="ml-6 mt-1 text-xs text-ink-muted">
            Para solicitar factura registra tus <router-link to="/perfil/fiscales" class="font-semibold text-brand-text underline">datos fiscales</router-link>.
          </p>
          <p v-else-if="requiereFactura" class="ml-6 mt-1 text-xs text-ink-muted">Registraremos tu solicitud de factura con los datos de tu perfil.</p>
        </div>

        <component :is="esMovil ? BarraAccion : 'div'">
          <button v-if="esMovil" type="button" data-testid="ver-desglose" class="mb-2 flex min-h-11 w-full cursor-pointer items-center justify-between text-sm" :aria-expanded="desgloseAbierto" @click="desgloseAbierto = true">
            <span class="font-semibold text-ink-muted underline">Ver desglose</span>
            <span class="text-lg font-black text-brand-text"><MoneyText :valor="total" /></span>
          </button>
          <button type="button" data-testid="pagar" class="btn-cta w-full py-4 text-base" :disabled="procesandoPago || (esMovil && requiereFactura && !facturaLista)" @click="pagar">
            <Lock class="size-4" aria-hidden="true" />
            {{ procesandoPago ? 'Procesando…' : metodoPago === 'tarjeta' ? 'Pagar con Mercado Pago' : 'Generar ficha de pago OXXO' }}
          </button>
        </component>
      </section>
    </div>

    <TransicionPago v-if="esMovil && (procesandoPago || urlPago)" :total="totalEnPago" :efectivo="metodoPago === 'oxxo'" :url="urlPago" @abrir="abrirEnlaceExterno(urlPago)" />

    <ModalBase v-if="esMovil" v-model="desgloseAbierto" titulo="Desglose del pago" tamano="sm">
      <dl class="space-y-3 text-sm">
        <div class="flex justify-between text-ink-muted"><dt>Subtotal boletos ({{ reserva.asientos.length }})</dt><dd><MoneyText :valor="subtotal" :mostrar-moneda="false" /></dd></div>
        <div class="flex justify-between text-ink-muted"><dt>Cargo por servicio</dt><dd><MoneyText :valor="comisionTotal" :mostrar-moneda="false" /></dd></div>
        <div class="flex justify-between border-t border-line/50 pt-3 text-lg font-black text-ink"><dt>Total a pagar</dt><dd class="text-brand-text"><MoneyText :valor="total" /></dd></div>
      </dl>
    </ModalBase>
  </div>
</template>
