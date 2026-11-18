<template>
  <div class="min-h-screen bg-canvas pb-16">

    <div v-if="cargando" class="text-center py-24">
      <div class="inline-block animate-spin text-4xl mb-3">🎟️</div>
      <p class="text-sm font-medium text-gray-500">Cargando evento...</p>
    </div>

    <div v-else-if="error" class="max-w-2xl mx-auto text-center py-20 px-6">
      <div class="text-4xl mb-3">⚠️</div>
      <h3 class="text-lg font-bold text-gray-900 mb-1">No pudimos cargar el evento</h3>
      <p class="text-xs text-gray-500 mb-4">{{ error }}</p>
      <router-link to="/" class="btn-primary px-4 py-2 text-xs">Volver al Inicio</router-link>
    </div>

    <template v-else>
      <!-- Reserva activa pendiente de pago -->
      <div v-if="reservaActiva" class="bg-amber-500 text-amber-950 shadow-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex flex-wrap items-center justify-center gap-3 text-sm">
          <span class="font-black">⏱️ Tienes {{ reserva.asientos.length }} asiento(s) apartado(s)</span>
          <span class="font-mono font-bold">{{ tiempoFormateado }}</span>
          <router-link :to="{ name: 'EventoCheckout', params: { id: route.params.id } }" class="px-3 py-1 bg-amber-950 text-amber-50 text-xs font-bold rounded-lg hover:bg-black">
            Continuar al pago →
          </router-link>
        </div>
      </div>

      <!-- Cabecera inmersiva del evento -->
      <header class="relative overflow-hidden bg-ink-950 text-white">
        <img v-if="evento?.imagen_url" :src="evento.imagen_url" alt="" aria-hidden="true"
          class="absolute inset-0 w-full h-full object-cover opacity-30 blur-2xl scale-125" @error="(e) => (e.target.style.display = 'none')" />
        <div class="absolute inset-0 bg-gradient-to-t from-ink-950 via-ink-950/60 to-ink-950/30"></div>
        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 flex flex-col sm:flex-row gap-6 sm:items-end">
          <img :src="evento?.imagen_url" :alt="evento?.titulo"
            class="w-full sm:w-64 aspect-[16/10] object-cover rounded-2xl bg-ink-800 shrink-0 shadow-pop ring-1 ring-white/10"
            @error="(e) => (e.target.style.display = 'none')" />
          <div class="min-w-0 flex-1">
            <router-link to="/" class="text-xs font-semibold text-indigo-300 hover:text-white transition-colors">← Todos los eventos</router-link>
            <div class="mt-2"><span class="badge bg-indigo-500/90 text-white uppercase tracking-wider">{{ evento?.categoria }}</span></div>
            <h1 class="text-3xl sm:text-4xl font-black tracking-tight leading-tight mt-2 text-balance">{{ evento?.titulo }}</h1>
            <div class="flex flex-wrap items-center gap-x-5 gap-y-1.5 mt-3 text-sm text-gray-200">
              <span>📅 {{ formatearFecha(evento?.fecha_hora) }}</span>
              <span>📍 {{ teatro?.nombre }} · {{ teatro?.ubicacion }}</span>
            </div>
            <p class="mt-4 inline-flex items-baseline gap-2 bg-white/10 backdrop-blur rounded-xl px-4 py-2 ring-1 ring-white/15">
              <span class="text-xs text-gray-300">Desde</span>
              <span class="text-2xl font-black text-emerald-300 tabular-nums">${{ formatearPrecio(precioDesde) }}</span>
              <span class="text-xs text-gray-300">MXN</span>
            </p>
          </div>
        </div>
      </header>

      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-6 space-y-6">
        <p v-if="route.query.expirada" class="p-3 bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded-xl">
          Tu tiempo de reserva expiró y los asientos se liberaron. Elige de nuevo para continuar.
        </p>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
          <!-- Mapa -->
          <div class="lg:col-span-8">
            <MapaAsientos
              :asientos="asientos"
              :zonas="zonas"
              :seleccionados="seleccionados.map((s) => s.id)"
              :bloqueado="reservando"
              @toggle="alternarAsiento"
            />
          </div>

          <!-- Tu selección -->
          <aside class="lg:col-span-4 card p-6 space-y-4 lg:sticky lg:top-24 ring-1 ring-indigo-100" aria-label="Tu selección">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-gray-100">
              <div>
                <h2 class="text-base font-bold text-gray-900">Tu Selección</h2>
                <p class="text-xs text-gray-500">Máximo {{ MAX_BOLETOS }} boletos por orden</p>
              </div>
              <span class="badge-brand font-mono tabular-nums">{{ seleccionados.length }} / {{ MAX_BOLETOS }}</span>
            </div>

            <p v-if="mensaje" role="alert" class="p-3 bg-rose-50 border border-rose-200 text-rose-700 text-xs rounded-lg">{{ mensaje }}</p>

            <div v-if="seleccionados.length === 0" class="py-8 text-center border border-dashed border-gray-200 rounded-xl">
              <p class="text-sm font-medium text-gray-700">Ningún asiento seleccionado</p>
              <p class="text-xs text-gray-500 mt-1 px-4">Haz clic en los asientos disponibles del mapa para agregarlos.</p>
            </div>
            <ul v-else class="divide-y divide-gray-100 max-h-64 overflow-y-auto pr-1">
              <li v-for="s in seleccionados" :key="s.id" class="py-2.5 flex items-center justify-between gap-3">
                <div class="min-w-0">
                  <p class="text-xs font-semibold text-gray-900 truncate">{{ s.nombre_zona }} · Asiento <span class="font-mono">{{ s.etiqueta }}</span></p>
                  <p class="text-[11px] text-gray-500 tabular-nums">${{ formatearPrecio(s.precio_base) }} + ${{ formatearPrecio(s.comision) }} com.</p>
                </div>
                <button type="button" @click="quitar(s.id)" :disabled="reservando" :aria-label="`Quitar asiento ${s.etiqueta}`" class="p-1 text-gray-400 hover:text-rose-600 cursor-pointer">✕</button>
              </li>
            </ul>

            <dl class="pt-3 border-t border-gray-100 space-y-2 text-sm">
              <div class="flex justify-between text-gray-600"><dt>Subtotal boletos</dt><dd class="tabular-nums">${{ formatearPrecio(subtotal) }}</dd></div>
              <div class="flex justify-between text-gray-600"><dt>Cargos por servicio</dt><dd class="tabular-nums">${{ formatearPrecio(comisionTotal) }}</dd></div>
              <div class="flex justify-between text-base font-black text-gray-900 pt-2 border-t border-gray-100">
                <dt>Total</dt><dd class="text-indigo-600 tabular-nums">${{ formatearPrecio(total) }} MXN</dd>
              </div>
            </dl>

            <button
              type="button"
              @click="reservar"
              :disabled="seleccionados.length === 0 || reservando"
              class="btn-cta w-full py-4 text-base"
            >
              {{ reservando ? '⏳ Apartando asientos…' : '🔒 Reservar 05:00 min y pagar' }}
            </button>
            <p class="text-[11px] text-gray-400 text-center">Tus asientos se apartan 5 minutos mientras completas el pago.</p>
          </aside>
        </div>

        <!-- Información adicional (plegable para no estorbar al mapa) -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <details class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 group" open>
            <summary class="text-sm font-bold text-gray-900 cursor-pointer">📝 Acerca del evento</summary>
            <p class="text-sm text-gray-600 leading-relaxed whitespace-pre-line mt-3">{{ evento?.descripcion || 'Sin descripción disponible para este evento.' }}</p>
          </details>
          <details class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5" open>
            <summary class="text-sm font-bold text-gray-900 cursor-pointer">🗺️ Ubicación del recinto</summary>
            <div class="mt-3 flex items-center justify-between gap-3 bg-gray-50 rounded-xl p-4">
              <div class="min-w-0">
                <p class="text-sm font-bold text-gray-900 truncate">{{ teatro?.nombre }}</p>
                <p class="text-xs text-gray-500 mt-0.5">{{ teatro?.ubicacion }}</p>
              </div>
              <a :href="urlMapa" target="_blank" rel="noopener noreferrer" class="px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl whitespace-nowrap">Ver mapa 📍</a>
            </div>
          </details>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { axios, useAuth } from '../composables/useAuth';
import { useAuthModal } from '../composables/useAuthModal';
import { useReserva } from '../composables/useReserva';
import MapaAsientos from '../Components/MapaAsientos.vue';

const MAX_BOLETOS = 7;
// Misma paleta (y orden por índice de zona) que usa el editor de layout del organizador.
const PALETA = ['#8b5cf6', '#2563eb', '#059669', '#d97706', '#db2777', '#0891b2'];

const route = useRoute();
const router = useRouter();
const { isAuthenticated } = useAuth();
const { openAuthModal } = useAuthModal();
const { reserva, iniciar, limpiar, vigentePara, segundosRestantes } = useReserva();

const cargando = ref(true);
const error = ref('');
const mensaje = ref('');
const evento = ref(null);
const teatro = ref(null);
const zonas = ref([]);
const asientos = ref([]);
const seleccionados = ref([]);
const reservando = ref(false);

const ahora = ref(Date.now());
let reloj = null;

const reservaActiva = computed(() => { void ahora.value; return vigentePara(route.params.id); });
const tiempoFormateado = computed(() => {
  void ahora.value;
  const s = segundosRestantes();
  return `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
});

const formatearPrecio = (v) => { const n = Number(v); return isNaN(n) ? '0.00' : n.toFixed(2); };
const formatearFecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { dateStyle: 'long', timeStyle: 'short' }) : '');

const precioDesde = computed(() => {
  const precios = zonas.value.map((z) => Number(z.precio_base)).filter((p) => p > 0);
  return precios.length ? Math.min(...precios) : 0;
});
const subtotal = computed(() => seleccionados.value.reduce((a, s) => a + Number(s.precio_base || 0), 0));
const comisionTotal = computed(() => seleccionados.value.reduce((a, s) => a + Number(s.comision || 0), 0));
const total = computed(() => subtotal.value + comisionTotal.value);

const urlMapa = computed(() => {
  const q = encodeURIComponent(`${teatro.value?.nombre || ''} ${teatro.value?.ubicacion || ''}`.trim());
  return `https://www.google.com/maps/search/?api=1&query=${q}`;
});

const cargarEvento = async (silencioso = false) => {
  if (!silencioso) cargando.value = true;
  error.value = '';
  try {
    const { data } = await axios.get(`/api/eventos/${route.params.id}/mapa`);
    evento.value = data.evento;
    teatro.value = data.teatro;
    zonas.value = (data.zonas || []).map((z, i) => ({ ...z, color_bg: z.color || PALETA[i % PALETA.length] }));
    asientos.value = data.asientos || [];
    // Si un asiento elegido ya no está disponible (otro comprador), se quita de la selección.
    const libres = new Set(asientos.value.filter((a) => a.estatus === 'disponible').map((a) => String(a.id)));
    const antes = seleccionados.value.length;
    seleccionados.value = seleccionados.value.filter((s) => libres.has(String(s.id)));
    if (silencioso && seleccionados.value.length < antes) {
      mensaje.value = 'Algunos asientos que habías elegido ya no están disponibles.';
    }
  } catch (err) {
    error.value = err.response ? (err.response.data?.message || 'Error al obtener los datos del evento.') : 'Error de conexión con el servidor.';
  } finally {
    cargando.value = false;
  }
};

const alternarAsiento = (a) => {
  mensaje.value = '';
  const i = seleccionados.value.findIndex((s) => String(s.id) === String(a.id));
  if (i !== -1) { seleccionados.value.splice(i, 1); return; }
  if (seleccionados.value.length >= MAX_BOLETOS) {
    mensaje.value = `Solo puedes seleccionar hasta ${MAX_BOLETOS} boletos por orden.`;
    return;
  }
  const z = zonas.value.find((x) => String(x.id) === String(a.zona_evento_id));
  seleccionados.value.push({
    id: a.id,
    etiqueta: a.etiqueta || `${a.fila}${a.numero}`,
    nombre_zona: z?.nombre_zona || a.nombre_zona || 'General',
    precio_base: Number(a.precio_base || 0),
    // Cargo por servicio de ESTE boleto: el fijo del evento + el de su zona.
    comision: Number(evento.value?.comision_fija_empresa || 0) + Number(z?.comision_unitaria || 0),
  });
};
const quitar = (id) => { seleccionados.value = seleccionados.value.filter((s) => String(s.id) !== String(id)); };

// 🛡️ Interceptor "frictionless": conserva la selección en memoria y pide login solo al reservar.
const reservar = async () => {
  if (seleccionados.value.length === 0) return;
  if (!isAuthenticated.value) { openAuthModal(() => ejecutarReserva(), 'login'); return; }
  await ejecutarReserva();
};

const ejecutarReserva = async () => {
  reservando.value = true;
  mensaje.value = '';
  try {
    await axios.post('/api/boletos/reservar', {
      evento_id: evento.value.id,
      asiento_ids: seleccionados.value.map((s) => s.id),
    });
    iniciar(evento.value.id, seleccionados.value);
    router.push({ name: 'EventoCheckout', params: { id: route.params.id } });
  } catch (err) {
    if (err.response?.status === 401) { openAuthModal(() => ejecutarReserva(), 'login'); return; }
    mensaje.value = err.response ? (err.response.data?.message || 'No se pudieron reservar los asientos.') : 'Ocurrió un error de conexión al apartar los asientos.';
    await cargarEvento(true); // refresca disponibilidad tras un conflicto (409)
  } finally {
    reservando.value = false;
  }
};

// Al volver a la pestaña, refresca la disponibilidad (otros compradores pudieron tomar asientos).
const alVolverAPestana = () => { if (document.visibilityState === 'visible' && !reservando.value) cargarEvento(true); };

onMounted(() => {
  cargarEvento();
  reloj = setInterval(() => { ahora.value = Date.now(); if (reserva.expiraEn && reserva.expiraEn <= ahora.value) limpiar(); }, 1000);
  document.addEventListener('visibilitychange', alVolverAPestana);
});
onUnmounted(() => {
  clearInterval(reloj);
  document.removeEventListener('visibilitychange', alVolverAPestana);
});
</script>
