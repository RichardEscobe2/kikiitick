<script setup>
import { ZONA } from '../utils/zona';
import Esqueleto from '../Components/ui/Esqueleto.vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ChevronDown, CreditCard, Lock, Store } from 'lucide-vue-next';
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
import { formatFechaHora } from '../utils/format';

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
const fiscales = ref(null);
const tieneDatosFiscales = computed(() => !!fiscales.value);
const requiereFactura = ref(false);
// Móvil: boletos plegados y captura fiscal en una hoja, para que todo el pago quepa en una pantalla.
const detalleAbierto = ref(false);
const facturaAbierta = ref(false);
const alMarcarFactura = () => { if (requiereFactura.value && !tieneDatosFiscales.value) facturaAbierta.value = true; };
const alGuardarFiscales = (datos) => { fiscales.value = datos; facturaAbierta.value = false; };
// Cerrar la hoja sin guardar deja la factura sin marcar: no se puede pedir sin datos.
const alCerrarFactura = (abierta) => { facturaAbierta.value = abierta; if (!abierta && !tieneDatosFiscales.value) requiereFactura.value = false; };

// El servidor decide si el efectivo está disponible (teléfono verificado, antelación, orden pendiente) y por cuántas horas.
const efectivo = ref({ disponible: true, codigo: null, motivo: null, horas: 12 });
const METODOS = computed(() => [
  { id: 'tarjeta', icono: CreditCard, etiqueta: 'Tarjeta', apoyo: 'En Mercado Pago', deshabilitado: false },
  { id: 'oxxo', icono: Store, etiqueta: 'Efectivo en OXXO', apoyo: efectivo.value.disponible ? `Tienes ${efectivo.value.horas} horas` : 'No disponible', deshabilitado: !efectivo.value.disponible },
]);

const formatearFecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'long', timeStyle: 'short' }) : '');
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

  const [mapa, datos, activa] = await Promise.allSettled([
    api.get(`/api/eventos/${route.params.id}/mapa`, { silencioso: true }),
    api.get('/api/perfil/datos-fiscales', { silencioso: true }),
    api.get('/api/boletos/reserva-activa', { silencioso: true }),
  ]);
  if (activa.status === 'fulfilled' && activa.value?.data?.efectivo) efectivo.value = activa.value.data.efectivo;
  if (mapa.status === 'fulfilled') {
    evento.value = mapa.value.evento;
    teatro.value = mapa.value.teatro;
  } else {
    errorMsg.value = 'No se pudieron cargar los datos del evento, pero tu reserva sigue activa.';
  }
  fiscales.value = datos.status === 'fulfilled' ? (datos.value.data ?? null) : null;
  cargando.value = false;
});
</script>

<template>
  <!-- Móvil y app: toda la decisión de compra en una pantalla. -->
  <div v-if="esMovil" class="space-y-3" data-testid="pago-movil">
    <h1 class="titulo-pagina">Confirma y paga tu orden</h1>
    <p v-if="errorMsg" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ errorMsg }}</p>
    <Esqueleto v-if="cargando" tipo="detalle" texto="Preparando tu orden…" class="card py-16 text-center text-sm text-ink-muted" />

    <template v-else>
      <section class="card overflow-hidden" aria-label="Tu pedido" data-testid="pedido">
        <div class="flex items-center gap-3 p-3">
          <img v-if="evento?.imagen_url" :src="evento.imagen_url" alt="" class="size-12 shrink-0 rounded-lg bg-brand-soft object-cover" @error="$event.target.style.display = 'none'" />
          <div class="min-w-0 flex-1">
            <h2 class="truncate text-sm font-black text-ink">{{ evento?.titulo }}</h2>
            <p class="truncate text-xs text-ink-muted">{{ teatro?.nombre }}</p>
            <p v-if="evento" class="truncate text-xs text-ink-muted">{{ formatFechaHora(evento.fecha_hora) }}</p>
          </div>
        </div>
        <button type="button" data-testid="ver-detalle" class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-2 border-t border-line/50 px-3 text-sm font-semibold text-ink" :aria-expanded="detalleAbierto" aria-controls="boletos-pedido" @click="detalleAbierto = !detalleAbierto">
          <span><span data-testid="cantidad">{{ reserva.asientos.length }}</span> {{ reserva.asientos.length === 1 ? 'boleto seleccionado' : 'boletos seleccionados' }}</span>
          <span class="inline-flex items-center gap-1 text-brand-text">{{ detalleAbierto ? 'Ocultar' : 'Ver detalle' }} <ChevronDown class="size-4 transition-transform" :class="detalleAbierto ? 'rotate-180' : ''" aria-hidden="true" /></span>
        </button>
        <ul v-if="detalleAbierto" id="boletos-pedido" class="max-h-44 divide-y divide-line/50 overflow-y-auto border-t border-line/50 px-3">
          <li v-for="s in reserva.asientos" :key="s.id" class="flex items-center justify-between gap-3 py-2 text-sm">
            <p class="min-w-0 truncate text-ink">{{ s.nombre_zona }} · Asiento <span class="font-mono">{{ s.etiqueta }}</span></p>
            <MoneyText :valor="s.precio_base" :mostrar-moneda="false" class="font-bold text-ink" />
          </li>
        </ul>
      </section>

      <section aria-labelledby="t-pago-movil">
        <h2 id="t-pago-movil" class="mb-1.5 text-sm font-bold text-ink">Método de pago</h2>
        <div class="grid grid-cols-2 gap-2.5" role="radiogroup" aria-label="Método de pago">
          <button v-for="m in METODOS" :key="m.id" type="button" role="radio" :data-metodo="m.id" :aria-checked="metodoPago === m.id" :disabled="m.deshabilitado"
            class="flex min-h-[76px] min-w-0 cursor-pointer disabled:cursor-not-allowed disabled:opacity-50 flex-col items-center justify-center gap-0.5 rounded-2xl border-2 px-1.5 py-2 text-center"
            :class="metodoPago === m.id ? 'border-brand bg-brand-soft text-brand-text' : 'border-line bg-surface text-ink'" @click="metodoPago = m.id">
            <component :is="m.icono" class="size-5" aria-hidden="true" />
            <span class="text-[13px] font-bold leading-tight">{{ m.etiqueta }}</span>
            <span class="w-full truncate text-[11px] text-ink-muted">{{ m.apoyo }}</span>
          </button>
        </div>
        <p v-if="!efectivo.disponible" data-testid="motivo-efectivo" class="mt-1.5 text-xs text-ink-muted">
          {{ efectivo.motivo }}
          <router-link v-if="efectivo.codigo === 'telefono_no_verificado'" to="/perfil/datos" class="font-semibold text-brand-text underline">Verificar ahora</router-link>
        </p>
      </section>

      <div class="card flex min-h-14 items-center gap-3 px-3 py-1.5" data-testid="factura-movil">
        <label class="flex min-h-11 min-w-0 flex-1 cursor-pointer items-center gap-3">
          <input v-model="requiereFactura" type="checkbox" data-testid="requiere-factura" class="size-5 shrink-0 rounded border-line accent-brand" @change="alMarcarFactura" />
          <span class="min-w-0">
            <span class="block text-sm font-semibold text-ink">Requiero factura</span>
            <span class="block truncate text-xs text-ink-muted" data-testid="rfc-configurado">{{ tieneDatosFiscales ? `RFC ${fiscales.rfc}` : 'Sin datos fiscales' }}</span>
          </span>
        </label>
        <button type="button" data-testid="datos-fiscales-rapido" class="min-h-11 shrink-0 cursor-pointer px-2 text-sm font-bold text-brand-text" @click="facturaAbierta = true">{{ tieneDatosFiscales ? 'Editar' : 'Capturar' }}</button>
      </div>

      <p class="text-balance text-center text-xs text-ink-muted" data-testid="seguridad">
        <Lock class="mr-1 inline size-3.5 align-[-2px] text-cta-accent" aria-hidden="true" />Pago seguro con Mercado Pago; no guardamos tu tarjeta.
      </p>

      <BarraAccion hueco="h-32">
        <button type="button" data-testid="ver-desglose" class="mb-2 flex min-h-11 w-full cursor-pointer items-center justify-between text-sm" :aria-expanded="desgloseAbierto" @click="desgloseAbierto = true">
          <span class="font-semibold text-ink-muted underline">Ver desglose</span>
          <span data-testid="total" class="text-xl font-black text-brand-text"><MoneyText :valor="total" /></span>
        </button>
        <button type="button" data-testid="pagar" class="btn-cta w-full py-4 text-base" :disabled="procesandoPago" @click="pagar">
          <Lock class="size-4" aria-hidden="true" />
          {{ procesandoPago ? 'Procesando…' : metodoPago === 'tarjeta' ? 'Pagar con Mercado Pago' : 'Generar ficha de pago OXXO' }}
        </button>
      </BarraAccion>
    </template>

    <TransicionPago v-if="procesandoPago || urlPago" :total="totalEnPago" :efectivo="metodoPago === 'oxxo'" :url="urlPago" @abrir="abrirEnlaceExterno(urlPago)" />

    <ModalBase :model-value="facturaAbierta" titulo="Datos para tu factura" tamano="sm" @update:model-value="alCerrarFactura">
      <DatosFacturaCheckout @guardado="alGuardarFiscales" />
    </ModalBase>

    <ModalBase v-model="desgloseAbierto" titulo="Desglose del pago" tamano="sm">
      <dl class="space-y-3 text-sm">
        <div class="flex justify-between text-ink-muted"><dt>Subtotal boletos ({{ reserva.asientos.length }})</dt><dd data-testid="subtotal"><MoneyText :valor="subtotal" :mostrar-moneda="false" /></dd></div>
        <div class="flex justify-between text-ink-muted"><dt>Cargo por servicio</dt><dd data-testid="comisiones"><MoneyText :valor="comisionTotal" :mostrar-moneda="false" /></dd></div>
        <div class="flex justify-between border-t border-line/50 pt-3 text-lg font-black text-ink"><dt>Total a pagar</dt><dd class="text-brand-text"><MoneyText :valor="total" /></dd></div>
      </dl>
    </ModalBase>
  </div>

  <div v-else class="space-y-5">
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
            :data-metodo="m.id"
            :aria-checked="metodoPago === m.id"
            :disabled="m.deshabilitado"
            :class="['flex items-center justify-center gap-1.5 rounded-xl border-2 py-2.5 text-xs font-bold transition-all disabled:cursor-not-allowed disabled:opacity-50', metodoPago === m.id ? 'border-brand bg-brand-soft text-brand-text' : 'border-line text-ink-muted hover:border-brand/40']"
            @click="metodoPago = m.id"
          >
            <component :is="m.icono" class="size-4" aria-hidden="true" /> {{ m.etiqueta }}
          </button>
        </div>

        <p v-if="!efectivo.disponible" data-testid="motivo-efectivo" class="mb-4 text-xs text-ink-muted">
          {{ efectivo.motivo }}
          <router-link v-if="efectivo.codigo === 'telefono_no_verificado'" to="/perfil/datos" class="font-semibold text-brand-text underline">Verificar ahora</router-link>
        </p>

        <p v-if="metodoPago === 'tarjeta'" class="mb-4 rounded-xl bg-surface-low p-3.5 text-xs leading-relaxed text-ink-muted">
          Te llevamos a la página de pago de <strong>Mercado Pago</strong>: ahí escribes los datos de tu tarjeta. KikiiTick no los recibe ni los guarda.
        </p>
        <p v-else class="mb-4 rounded-xl bg-surface-low p-3.5 text-xs leading-relaxed text-ink-muted">
          Pagarás en efectivo en una tienda <strong>OXXO</strong> con la ficha que te muestra Mercado Pago. Tus asientos quedan apartados {{ efectivo.horas }} horas.
        </p>

        <div class="mb-4 text-sm">
          <label class="flex items-start gap-2" :class="tieneDatosFiscales ? 'cursor-pointer' : 'opacity-70'">
            <input v-model="requiereFactura" type="checkbox" class="mt-1 size-4 rounded border-line accent-brand" :disabled="!tieneDatosFiscales" />
            <span class="text-ink">Requiero factura</span>
          </label>
          <p v-if="!tieneDatosFiscales" class="ml-6 mt-1 text-xs text-ink-muted">
            Para solicitar factura registra tus <router-link to="/perfil/fiscales" class="font-semibold text-brand-text underline">datos fiscales</router-link>.
          </p>
          <p v-else-if="requiereFactura" class="ml-6 mt-1 text-xs text-ink-muted">Registraremos tu solicitud de factura con los datos de tu perfil.</p>
        </div>

        <div>
          <button type="button" data-testid="pagar" class="btn-cta w-full py-4 text-base" :disabled="procesandoPago" @click="pagar">
            <Lock class="size-4" aria-hidden="true" />
            {{ procesandoPago ? 'Procesando…' : metodoPago === 'tarjeta' ? 'Pagar con Mercado Pago' : 'Generar ficha de pago OXXO' }}
          </button>
        </div>
      </section>
    </div>
  </div>
</template>
