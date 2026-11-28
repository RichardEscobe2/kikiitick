<template>
  <div class="min-h-screen bg-canvas pb-16">

    <Esqueleto v-if="cargando && esMovil" tipo="mapa" texto="Cargando evento…" />
    <div v-else-if="cargando" class="text-center py-24">
      <Loader2 class="mx-auto mb-3 size-8 animate-spin text-brand-text" aria-hidden="true" />
      <p class="text-sm font-medium text-ink-muted" role="status">Cargando evento…</p>
    </div>

    <div v-else-if="error" class="max-w-2xl mx-auto text-center py-20 px-6">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <h1 class="text-lg font-bold text-ink mb-1">No pudimos cargar el evento</h1>
      <p role="alert" class="text-sm text-ink-muted mb-4">{{ error }}</p>
      <router-link to="/" class="btn-primary px-4 py-2 text-xs">Volver al Inicio</router-link>
    </div>

    <template v-else>
      <!-- Cabecera inmersiva del evento -->
      <header class="relative overflow-hidden bg-night-0 text-white">
        <img v-if="evento?.imagen_url" :src="evento.imagen_url" alt="" aria-hidden="true"
          class="absolute inset-0 w-full h-full object-cover opacity-30 blur-2xl scale-125" @error="(e) => (e.target.style.display = 'none')" />
        <div class="absolute inset-0 bg-gradient-to-t from-night-0 via-night-0/60 to-night-0/30"></div>
        <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
          <router-link to="/" data-testid="volver-cartelera"
            class="inline-flex min-h-11 items-center gap-2 rounded-full bg-white/10 px-4 text-sm font-semibold text-white ring-1 ring-white/25 backdrop-blur transition-colors hover:bg-white/20 focus-visible:ring-2 focus-visible:ring-white">
            <ArrowLeft class="size-4" aria-hidden="true" /> Todos los eventos
          </router-link>
          <div class="mt-5 flex flex-col sm:flex-row gap-6 sm:items-end">
          <img :src="evento?.imagen_url" :alt="evento?.titulo"
            class="w-full sm:w-64 aspect-[16/10] object-cover rounded-2xl bg-night-2 shrink-0 shadow-pop ring-1 ring-white/10"
            @error="(e) => (e.target.style.display = 'none')" />
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="badge bg-indigo-500/90 text-white uppercase tracking-wider">{{ evento?.categoria }}</span>
              <span v-if="evento?.clasificacion" data-testid="clasificacion" class="badge bg-white/15 text-white ring-1 ring-white/30">{{ evento.clasificacion }}</span>
            </div>
            <h1 class="text-3xl sm:text-4xl font-black tracking-tight leading-tight mt-2 text-balance">{{ evento?.titulo }}</h1>
            <p v-if="evento?.subtitulo" data-testid="subtitulo" class="mt-1 text-base text-indigo-100/90">{{ evento.subtitulo }}</p>
            <div class="flex flex-wrap items-center gap-x-5 gap-y-1.5 mt-3 text-sm text-gray-200">
              <span class="inline-flex items-center gap-1.5"><Calendar class="size-4" aria-hidden="true" /> {{ formatearFecha(evento?.fecha_hora) }}</span>
              <span v-if="evento?.apertura_puertas_minutos != null" class="inline-flex items-center gap-1.5"><DoorOpen class="size-4" aria-hidden="true" /> Puertas {{ evento.apertura_puertas_minutos }} min antes</span>
              <span class="inline-flex items-center gap-1.5"><MapPin class="size-4" aria-hidden="true" /> {{ teatro?.nombre }} · {{ lugarRecinto }}</span>
            </div>
            <p class="mt-4 inline-flex items-baseline gap-2 bg-surface/10 backdrop-blur rounded-xl px-4 py-2 ring-1 ring-white/15">
              <span class="text-xs text-gray-300">Desde</span>
              <span class="text-2xl font-black text-emerald-300 tabular-nums">${{ formatearPrecio(precioDesde) }}</span>
              <span class="text-xs text-gray-300">MXN</span>
            </p>
          </div>
          </div>
        </div>
      </header>

      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-6 space-y-6">
        <p v-if="route.query.expirada" class="p-3 bg-amber-50 dark:bg-amber-950 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200 text-sm rounded-xl">
          Tu tiempo de reserva expiró y los asientos se liberaron. Elige de nuevo para continuar.
        </p>

        <!-- Ficha del evento: solo muestra los datos que el organizador capturó -->
        <dl data-testid="ficha-evento" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <div v-for="d in ficha" :key="d.etiqueta" class="flex items-start gap-3 rounded-2xl border border-line/60 bg-surface p-4">
            <component :is="d.icono" class="mt-0.5 size-5 shrink-0 text-brand-text" aria-hidden="true" />
            <div class="min-w-0">
              <dt class="text-xs font-semibold text-ink-muted">{{ d.etiqueta }}</dt>
              <dd class="mt-0.5 text-sm font-bold text-ink">{{ d.valor }}</dd>
              <dd v-if="d.detalle" class="text-xs text-ink-muted">{{ d.detalle }}</dd>
            </div>
          </div>
        </dl>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
          <!-- Mapa -->
          <div class="lg:col-span-8">
            <SeatMap
              :asientos="asientos"
              :zonas="zonas"
              :seleccionados="seleccionados.map((s) => s.id)"
              :bloqueado="reservando"
              @toggle="alternarAsiento"
            />
          </div>

          <!-- Tu selección -->
          <!-- Escritorio: panel lateral. Móvil: el mismo contenido en una hoja inferior. -->
          <component :is="esMovil ? ModalBase : 'aside'" v-bind="propsPanel">
          <div class="space-y-4">
            <div v-if="!esMovil" class="flex items-center justify-between gap-2 pb-3 border-b border-line/50">
              <div>
                <h2 class="text-base font-bold text-ink">Tu Selección</h2>
                <p class="text-xs text-ink-muted">Máximo {{ maxBoletos }} boletos por orden</p>
              </div>
              <span class="badge-brand font-mono tabular-nums">{{ seleccionados.length }} / {{ maxBoletos }}</span>
            </div>

            <p v-if="mensaje" role="alert" class="p-3 bg-danger-soft border border-danger/30 text-danger dark:text-rose-300 text-xs rounded-lg">{{ mensaje }}</p>

            <div v-if="seleccionados.length === 0" class="py-8 text-center border border-dashed border-line rounded-xl">
              <p class="text-sm font-medium text-ink">Ningún asiento seleccionado</p>
              <p class="text-xs text-ink-muted mt-1 px-4">Haz clic en los asientos disponibles del mapa para agregarlos.</p>
            </div>
            <ul v-else class="divide-y divide-line/50 max-h-64 overflow-y-auto pr-1">
              <li v-for="s in seleccionados" :key="s.id" class="py-2.5 flex items-center justify-between gap-3">
                <div class="min-w-0">
                  <p class="text-xs font-semibold text-ink truncate">{{ s.nombre_zona }} · Asiento <span class="font-mono">{{ s.etiqueta }}</span></p>
                  <p class="text-[11px] text-ink-muted tabular-nums">${{ formatearPrecio(s.precio_base) }} + ${{ formatearPrecio(s.comision) }} com.</p>
                </div>
                <button type="button" @click="quitar(s.id)" :disabled="reservando" :aria-label="`Quitar asiento ${s.etiqueta}`" class="flex min-h-11 min-w-11 items-center justify-center text-ink-muted hover:text-danger dark:text-rose-300 cursor-pointer escritorio:min-h-0 escritorio:min-w-0 escritorio:p-1">✕</button>
              </li>
            </ul>

            <dl class="pt-3 border-t border-line/50 space-y-2 text-sm">
              <div class="flex justify-between text-ink-muted"><dt>Subtotal boletos</dt><dd class="tabular-nums">${{ formatearPrecio(subtotal) }}</dd></div>
              <div class="flex justify-between text-ink-muted"><dt>Cargos por servicio</dt><dd class="tabular-nums">${{ formatearPrecio(comisionTotal) }}</dd></div>
              <div class="flex justify-between text-base font-black text-ink pt-2 border-t border-line/50">
                <dt>Total</dt><dd class="text-brand-text tabular-nums">${{ formatearPrecio(total) }} MXN</dd>
              </div>
            </dl>

            <button
              type="button"
              @click="reservar"
              :disabled="seleccionados.length === 0 || reservando"
              class="btn-cta w-full py-4 text-base"
            >
              <Lock class="size-4" aria-hidden="true" /> {{ reservando ? 'Apartando asientos…' : 'Reservar y pagar' }}
            </button>
            <p class="text-[11px] text-ink-muted text-center">Tus asientos se apartan por unos minutos mientras completas el pago; verás el tiempo restante al reservar.</p>
          </div>
          </component>
        </div>

        <!-- Información adicional (plegable para no estorbar al mapa) -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
          <details class="bg-surface rounded-2xl border border-line/50 shadow-sm p-5 group" open>
            <summary class="text-sm font-bold text-ink cursor-pointer">Acerca del evento</summary>
            <p class="text-sm text-ink-muted leading-relaxed whitespace-pre-line mt-3">{{ evento?.descripcion || 'Sin descripción disponible para este evento.' }}</p>
          </details>
          <details class="bg-surface rounded-2xl border border-line/50 shadow-sm p-5" open>
            <summary class="text-sm font-bold text-ink cursor-pointer">Ubicación del recinto</summary>
            <div class="mt-3 flex items-center justify-between gap-3 bg-surface-low rounded-xl p-4">
              <div class="min-w-0">
                <p class="text-sm font-bold text-ink truncate">{{ teatro?.nombre }}</p>
                <p class="text-xs text-ink-muted mt-0.5">{{ lugarRecinto }}</p>
                <p v-if="teatro?.telefono" class="text-xs text-ink-muted mt-0.5">Taquilla: <a :href="`tel:${teatro.telefono.replace(/[^+\d]/g, '')}`" class="font-semibold text-brand-text hover:underline">{{ teatro.telefono }}</a></p>
              </div>
              <a :href="urlMapa" target="_blank" rel="noopener noreferrer" class="px-3 py-2 bg-brand hover:bg-brand-strong text-white text-xs font-bold rounded-xl whitespace-nowrap">Ver mapa</a>
            </div>
          </details>
        </div>
      </div>

      <BarraAccion v-if="esMovil">
        <p v-if="mensaje && !hojaAbierta" role="alert" class="mb-2 text-xs font-semibold text-danger dark:text-rose-300">{{ mensaje }}</p>
        <div class="flex items-center gap-3">
          <button type="button" data-testid="ver-seleccion" class="min-h-11 min-w-0 flex-1 cursor-pointer text-left" :aria-expanded="hojaAbierta" @click="hojaAbierta = true">
            <span class="block text-xs font-semibold text-ink-muted">{{ seleccionados.length }} / {{ maxBoletos }} asientos · Ver desglose</span>
            <span class="block text-lg font-black text-brand-text tabular-nums">${{ formatearPrecio(total) }} MXN</span>
          </button>
          <button type="button" data-testid="reservar-movil" class="btn-cta min-h-12 shrink-0 px-5 text-sm" :disabled="seleccionados.length === 0 || reservando" @click="reservar">
            <Lock class="size-4" aria-hidden="true" /> {{ reservando ? 'Apartando…' : 'Reservar y pagar' }}
          </button>
        </div>
      </BarraAccion>
    </template>
  </div>
</template>

<script setup>
import Esqueleto from '../Components/ui/Esqueleto.vue';
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuth } from '../composables/useAuth';
import { useAuthModal } from '../composables/useAuthModal';
import { useReserva } from '../composables/useReserva';
import { ArrowLeft, Building2, Calendar, DoorOpen, Hourglass, Loader2, Lock, MapPin, ShieldCheck, TriangleAlert } from 'lucide-vue-next';
import { formatDuracion, formatFechaHora, horaApertura } from '../utils/format';
import SeatMap from '../Components/SeatMap.vue';
import BarraAccion from '../Components/movil/BarraAccion.vue';
import ModalBase from '../Components/ui/ModalBase.vue';
import { useEsMovil } from '../composables/useDispositivo';
import { useApi } from '../composables/useApi';

// Misma paleta (y orden por índice de zona) que usa el editor de layout del organizador.
const PALETA = ['#8b5cf6', '#2563eb', '#059669', '#d97706', '#db2777', '#0891b2'];

const route = useRoute();
const router = useRouter();
const { isAuthenticated } = useAuth();
const { openAuthModal } = useAuthModal();
const { iniciar } = useReserva();

const api = useApi();
const esMovil = useEsMovil();
const hojaAbierta = ref(false);
const propsPanel = computed(() => (esMovil.value
  ? { modelValue: hojaAbierta.value, titulo: 'Tu selección', 'onUpdate:modelValue': (v) => { hojaAbierta.value = v; } }
  : { class: 'lg:col-span-4 card p-6 lg:sticky lg:top-24 ring-1 ring-brand', 'aria-label': 'Tu selección' }));
// Tope por orden: el que fija el evento (máx. 7, RN-08); mientras no llega el evento se usa el tope de la plataforma.
const maxBoletos = computed(() => evento.value?.max_boletos_por_orden ?? 7);
const cargando = ref(true);
const error = ref('');
const mensaje = ref('');
const evento = ref(null);
const teatro = ref(null);
const zonas = ref([]);
const asientos = ref([]);
const seleccionados = ref([]);
const reservando = ref(false);

const formatearPrecio = (v) => { const n = Number(v); return isNaN(n) ? '0.00' : n.toFixed(2); };
const formatearFecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { dateStyle: 'long', timeStyle: 'short' }) : '');

const precioDesde = computed(() => {
  const precios = zonas.value.map((z) => Number(z.precio_base)).filter((p) => p > 0);
  return precios.length ? Math.min(...precios) : 0;
});
const subtotal = computed(() => seleccionados.value.reduce((a, s) => a + Number(s.precio_base || 0), 0));
const comisionTotal = computed(() => seleccionados.value.reduce((a, s) => a + Number(s.comision || 0), 0));
const total = computed(() => subtotal.value + comisionTotal.value);

// Dirección del recinto con su ciudad (sin repetirla si la dirección ya la menciona).
const lugarRecinto = computed(() => {
  const dir = teatro.value?.ubicacion ?? '';
  const ciudad = teatro.value?.ciudad ?? '';

  return ciudad && !dir.toLowerCase().includes(ciudad.toLowerCase()) ? `${dir}, ${ciudad}` : dir;
});

const ficha = computed(() => {
  const e = evento.value;
  const apertura = horaApertura(e?.fecha_hora, e?.apertura_puertas_minutos);

  return [
    { icono: Building2, etiqueta: 'Recinto', valor: teatro.value?.nombre, detalle: lugarRecinto.value },
    { icono: Calendar, etiqueta: 'Fecha y hora', valor: formatFechaHora(e?.fecha_hora), detalle: apertura ? `Puertas a las ${apertura} hrs` : '' },
    { icono: Hourglass, etiqueta: 'Duración', valor: formatDuracion(e?.duracion_minutos) },
    { icono: ShieldCheck, etiqueta: 'Clasificación', valor: e?.clasificacion },
  ].filter((d) => d.valor);
});

const urlMapa = computed(() => {
  const q = encodeURIComponent(`${teatro.value?.nombre || ''} ${lugarRecinto.value}`.trim());
  return `https://www.google.com/maps/search/?api=1&query=${q}`;
});

const cargarEvento = async (silencioso = false) => {
  if (!silencioso) cargando.value = true;
  error.value = '';
  try {
    const data = await api.get(`/api/eventos/${route.params.id}/mapa`, { silencioso: true });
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
    error.value = err.message;
  } finally {
    cargando.value = false;
  }
};

const alternarAsiento = (a) => {
  mensaje.value = '';
  const i = seleccionados.value.findIndex((s) => String(s.id) === String(a.id));
  if (i !== -1) { seleccionados.value.splice(i, 1); return; }
  if (seleccionados.value.length >= maxBoletos.value) {
    mensaje.value = `Solo puedes seleccionar hasta ${maxBoletos.value} boletos por orden.`;
    return;
  }
  const z = zonas.value.find((x) => String(x.id) === String(a.zona_evento_id));
  seleccionados.value.push({
    id: a.id,
    etiqueta: a.etiqueta || `${a.fila}${a.numero}`,
    nombre_zona: z?.nombre_zona || a.nombre_zona || 'General',
    precio_base: Number(a.precio_base || 0),
    // Cargo por servicio de ESTE boleto: el fijo del evento + el de su zona.
    comision: Number(evento.value?.comision_por_boleto || 0) + Number(z?.comision_unitaria || 0),
  });
};
const quitar = (id) => { seleccionados.value = seleccionados.value.filter((s) => String(s.id) !== String(id)); };

// 🛡️ Interceptor "frictionless": conserva la selección en memoria y pide login solo al reservar.
const reservar = async () => {
  if (seleccionados.value.length === 0) return;
  hojaAbierta.value = false;
  if (!isAuthenticated.value) { openAuthModal(() => ejecutarReserva(), 'login'); return; }
  await ejecutarReserva();
};

const ejecutarReserva = async () => {
  reservando.value = true;
  mensaje.value = '';
  try {
    await api.post('/api/boletos/reservar', {
      evento_id: evento.value.id,
      asiento_ids: seleccionados.value.map((s) => s.id),
    }, { silencioso: true, sesion: false });
    iniciar(evento.value.id, seleccionados.value, evento.value.titulo);
    router.push({ name: 'EventoCheckout', params: { id: route.params.id } });
  } catch (err) {
    if (err.status === 401) { openAuthModal(() => ejecutarReserva(), 'login'); return; }
    mensaje.value = err.message;
    await cargarEvento(true); // refresca disponibilidad tras un conflicto (409)
  } finally {
    reservando.value = false;
  }
};

// Al volver a la pestaña, refresca la disponibilidad (otros compradores pudieron tomar asientos).
const alVolverAPestana = () => { if (document.visibilityState === 'visible' && !reservando.value) cargarEvento(true); };

onMounted(() => {
  cargarEvento();
  document.addEventListener('visibilitychange', alVolverAPestana);
});
onUnmounted(() => {
  document.removeEventListener('visibilitychange', alVolverAPestana);
});
</script>
