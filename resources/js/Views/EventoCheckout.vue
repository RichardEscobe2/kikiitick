<template>
  <div class="min-h-screen bg-canvas pb-10">

    <!-- Temporizador de la reserva -->
    <div class="sticky top-0 z-40 shadow-md" :class="segundos <= 60 ? 'bg-rose-600 text-white' : 'bg-amber-400 text-amber-950'">
      <div class="max-w-5xl mx-auto px-4 sm:px-6 py-2.5 flex items-center justify-center gap-3 text-center flex-wrap" role="timer" aria-live="off">
        <span class="text-sm font-black">⏱️ Asientos retenidos</span>
        <span class="text-sm font-bold">
          Completa tu compra en <span class="font-mono text-base">{{ tiempoFormateado }}</span> o se liberarán.
        </span>
      </div>
    </div>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 pt-6 space-y-5">
      <!-- Pasos de compra -->
      <ol class="flex items-center gap-2 text-xs font-bold" aria-label="Progreso de compra">
        <li class="flex items-center gap-2 text-emerald-700"><span class="w-6 h-6 rounded-full bg-emerald-600 text-white flex items-center justify-center" aria-hidden="true">✓</span> Asientos</li>
        <li class="h-px flex-1 bg-emerald-300" aria-hidden="true"></li>
        <li class="flex items-center gap-2 text-indigo-700" aria-current="step"><span class="w-6 h-6 rounded-full bg-indigo-600 text-white flex items-center justify-center" aria-hidden="true">2</span> Pago</li>
        <li class="h-px flex-1 bg-gray-300" aria-hidden="true"></li>
        <li class="flex items-center gap-2 text-gray-500"><span class="w-6 h-6 rounded-full bg-gray-200 text-gray-600 flex items-center justify-center" aria-hidden="true">3</span> Boletos</li>
      </ol>

      <div class="flex items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-black text-gray-900">Confirma y paga tu orden</h1>
          <p v-if="evento" class="text-xs text-gray-500">{{ evento.titulo }} · {{ formatearFecha(evento.fecha_hora) }}</p>
        </div>
        <router-link :to="{ name: 'EventoLanding', params: { id: route.params.id } }" class="text-xs text-indigo-600 font-bold hover:underline shrink-0">
          ← Volver al evento
        </router-link>
      </div>

      <div v-if="errorMsg" role="alert" class="p-3 bg-red-50 border-l-4 border-red-500 text-red-700 text-sm rounded-r-xl">{{ errorMsg }}</div>

      <div v-if="cargando" class="text-center py-16 bg-white rounded-2xl border border-gray-100">
        <div class="inline-block animate-spin text-4xl mb-3">🎟️</div>
        <p class="text-sm text-gray-500">Preparando tu orden…</p>
      </div>

      <div v-else class="grid grid-cols-1 lg:grid-cols-5 gap-6 items-start">
        <!-- Resumen de la orden -->
        <section class="lg:col-span-3 card p-6" aria-label="Resumen de la orden">
          <h2 class="text-sm font-bold text-gray-900 pb-3 border-b border-gray-100">🛒 Resumen de tu orden</h2>

          <ul class="divide-y divide-gray-100">
            <li v-for="s in reserva.asientos" :key="s.id" class="py-3 flex items-center justify-between gap-3 text-sm">
              <div class="min-w-0">
                <p class="font-semibold text-gray-900 truncate">{{ s.nombre_zona }} · Asiento <span class="font-mono">{{ s.etiqueta }}</span></p>
                <p class="text-[11px] text-gray-500">{{ teatro?.nombre }}</p>
              </div>
              <span class="font-bold text-gray-800 tabular-nums">${{ formatearPrecio(s.precio_base) }}</span>
            </li>
          </ul>

          <dl class="pt-4 border-t border-gray-100 space-y-2 text-sm">
            <div class="flex justify-between text-gray-600"><dt>Cantidad de boletos</dt><dd>{{ reserva.asientos.length }}</dd></div>
            <div class="flex justify-between text-gray-600"><dt>Subtotal boletos</dt><dd class="tabular-nums">${{ formatearPrecio(subtotal) }}</dd></div>
            <div class="flex justify-between text-gray-600"><dt>Cargos por servicio</dt><dd class="tabular-nums">${{ formatearPrecio(comisionTotal) }}</dd></div>
            <div class="flex justify-between text-lg font-black text-gray-900 pt-2 border-t border-gray-100">
              <dt>Total a pagar</dt><dd class="text-indigo-600 tabular-nums">${{ formatearPrecio(total) }} MXN</dd>
            </div>
          </dl>
        </section>

        <!-- Método de pago -->
        <section class="lg:col-span-2 card p-6 lg:sticky lg:top-20 ring-1 ring-indigo-100" aria-label="Pago">
          <h2 class="text-sm font-bold text-gray-900 pb-3 border-b border-gray-100">Método de pago</h2>

          <div class="grid grid-cols-2 gap-2 mt-4 mb-4" role="radiogroup" aria-label="Método de pago">
            <button v-for="m in metodos" :key="m.id" type="button" role="radio" :aria-checked="metodoPago === m.id" @click="metodoPago = m.id"
              :class="['py-2.5 text-xs font-bold rounded-xl border-2 transition-all cursor-pointer flex items-center justify-center gap-1.5',
                metodoPago === m.id ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-gray-200 text-gray-500 hover:border-gray-300']">
              {{ m.icono }} {{ m.etiqueta }}
            </button>
          </div>

          <div v-if="metodoPago === 'tarjeta'" class="bg-gray-50 rounded-xl p-3.5 text-[11px] text-gray-600 leading-relaxed mb-4">
            Ingresarás los datos de tu tarjeta de forma segura en la página de pago de <strong>Mercado Pago</strong>
            (nunca los recibimos ni almacenamos en KikiiTick).
          </div>
          <div v-else class="bg-gray-50 rounded-xl p-3.5 text-[11px] text-gray-600 leading-relaxed mb-4">
            Generarás una ficha con código de barras para pagar en efectivo en cualquier tienda <strong>OXXO</strong> o
            <strong>7-Eleven</strong>. Válida por 24 horas — tus asientos permanecen apartados mientras tanto.
          </div>

          <button type="button" @click="confirmarPago" :disabled="procesandoPago"
            class="btn-cta w-full py-4 text-base">
            {{ procesandoPago ? '⏳ Procesando…' : (metodoPago === 'tarjeta' ? `💳 Pagar $${formatearPrecio(total)} MXN` : '🏪 Generar ficha de pago OXXO') }}
          </button>
          <p class="text-[11px] text-gray-500 text-center mt-3">🔒 Pago cifrado procesado por Mercado Pago · No almacenamos datos de tu tarjeta</p>
        </section>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { axios } from '../composables/useAuth';
import { useReserva } from '../composables/useReserva';

const route = useRoute();
const router = useRouter();
const { reserva, limpiar, vigentePara, segundosRestantes } = useReserva();

const cargando = ref(true);
const errorMsg = ref('');
const evento = ref(null);
const teatro = ref(null);
const metodoPago = ref('tarjeta'); // 'tarjeta' | 'oxxo'
const procesandoPago = ref(false);
const metodos = [
  { id: 'tarjeta', icono: '💳', etiqueta: 'Tarjeta' },
  { id: 'oxxo', icono: '🏪', etiqueta: 'Efectivo' },
];

const segundos = ref(0);
let reloj = null;
const tiempoFormateado = computed(() =>
  `${String(Math.floor(segundos.value / 60)).padStart(2, '0')}:${String(segundos.value % 60).padStart(2, '0')}`
);

const formatearPrecio = (v) => { const n = Number(v); return isNaN(n) ? '0.00' : n.toFixed(2); };
const formatearFecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { dateStyle: 'long', timeStyle: 'short' }) : '');

const subtotal = computed(() => reserva.asientos.reduce((a, s) => a + Number(s.precio_base || 0), 0));
// Comisión por boleto congelada al seleccionarlo (fija del evento + la de su zona); respaldo: la del evento.
const comisionTotal = computed(() => reserva.asientos.reduce((a, s) => a + Number(s.comision ?? evento.value?.comision_fija_empresa ?? 0), 0));
const total = computed(() => subtotal.value + comisionTotal.value);

const volverPorExpiracion = () => {
  limpiar();
  router.replace({ name: 'EventoLanding', params: { id: route.params.id }, query: { expirada: '1' } });
};

// 💳 Tarjeta y 🏪 OXXO comparten el flujo real: Mercado Pago Checkout Pro (redirect a init_point).
// Nunca capturamos datos de tarjeta en nuestro propio formulario.
const confirmarPago = async () => {
  errorMsg.value = '';
  procesandoPago.value = true;
  try {
    const { data } = await axios.post('/api/boletos/comprar', {
      evento_id: Number(route.params.id),
      asiento_ids: reserva.asientos.map((a) => a.id),
      metodo_pago: metodoPago.value,
    });
    clearInterval(reloj);
    limpiar();
    if (data.init_point) { window.location.href = data.init_point; return; }
    router.push({ name: 'ConfirmacionCompra', params: { ordenId: data.venta_id } });
  } catch (err) {
    errorMsg.value = err.response
      ? (err.response.data?.message || 'Ocurrió un problema al procesar el pago.')
      : 'Error al conectar con el servicio de procesamiento de pago.';
  } finally {
    procesandoPago.value = false;
  }
};

onMounted(async () => {
  // Sin reserva vigente de este evento (refresco tardío, enlace directo, expirada): de vuelta al mapa.
  if (!vigentePara(route.params.id)) { router.replace({ name: 'EventoLanding', params: { id: route.params.id } }); return; }

  segundos.value = segundosRestantes();
  reloj = setInterval(() => {
    segundos.value = segundosRestantes();
    if (segundos.value <= 0) { clearInterval(reloj); volverPorExpiracion(); }
  }, 1000);

  try {
    const { data } = await axios.get(`/api/eventos/${route.params.id}/mapa`);
    evento.value = data.evento;
    teatro.value = data.teatro;
  } catch {
    errorMsg.value = 'No se pudieron cargar los datos del evento, pero tu reserva sigue activa.';
  } finally {
    cargando.value = false;
  }
});
onUnmounted(() => clearInterval(reloj));
</script>
