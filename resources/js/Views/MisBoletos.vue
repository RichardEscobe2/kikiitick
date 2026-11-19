<script setup>
import { computed, onMounted, ref } from 'vue';
import { Armchair, Calendar, CircleCheck, MapPin, QrCode, TriangleAlert } from 'lucide-vue-next';
import QrBoleto from '../Components/QrBoleto.vue';
import EmptyState from '../Components/ui/EmptyState.vue';
import ModalBase from '../Components/ui/ModalBase.vue';
import MoneyText from '../Components/ui/MoneyText.vue';
import StatusBadge from '../Components/ui/StatusBadge.vue';
import { useApi } from '../composables/useApi';

const api = useApi();

const cargando = ref(true);
const error = ref('');
const ordenes = ref([]);
const modalAbierto = ref(false);
const ordenSel = ref(null);
const boletoSel = ref(null);

const formatearFecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }) : '');

// Un boleto ya usado o revocado NO es «válido para ingresar»: el pase lo dice con su estado real.
const puedeIngresar = computed(() => boletoSel.value?.estatus === 'pendiente');

const abrir = (orden, boleto) => {
  ordenSel.value = orden;
  boletoSel.value = boleto;
  modalAbierto.value = true;
};

onMounted(async () => {
  try {
    ordenes.value = await api.get('/api/mis-boletos', { silencioso: true });
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
});
</script>

<template>
  <div class="mx-auto w-full max-w-6xl px-4 py-10">
    <header class="mb-6">
      <h1 class="text-3xl font-black tracking-tight text-ink">Mis boletos</h1>
      <p class="mt-1 text-sm text-ink-muted">Órdenes con pago confirmado. Presenta el código QR de cada boleto en el acceso al evento.</p>
    </header>

    <p v-if="cargando" role="status" class="py-20 text-center text-sm font-medium text-ink-muted">Cargando tus boletos…</p>

    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <h2 class="mb-1 text-lg font-bold text-ink">No pudimos cargar tus boletos</h2>
      <p role="alert" class="text-sm text-ink-muted">{{ error }}</p>
    </div>

    <div v-else-if="ordenes.length === 0" class="card">
      <EmptyState titulo="Aún no tienes boletos confirmados" descripcion="Cuando completes una compra, tus boletos aparecerán aquí con su código QR." :icono="Armchair">
        <template #acciones><router-link to="/" class="btn-primary px-4 py-2 text-sm">Explorar eventos</router-link></template>
      </EmptyState>
    </div>

    <div v-else class="grid grid-cols-1 gap-6 md:grid-cols-2">
      <article v-for="orden in ordenes" :key="orden.id" data-testid="orden" class="flex flex-col overflow-hidden rounded-3xl bg-night-0 text-white shadow-lift">
        <div class="relative h-36 shrink-0">
          <img v-if="orden.evento?.imagen_url" :src="orden.evento.imagen_url" alt="" class="absolute inset-0 size-full object-cover opacity-60" />
          <div class="absolute inset-0 bg-gradient-to-t from-night-0 via-night-0/50 to-transparent" />
          <span class="badge absolute right-3 top-3 bg-cta text-white"><CircleCheck class="size-3.5" aria-hidden="true" /> Pago confirmado</span>
          <div class="absolute bottom-3 left-5 right-5">
            <h2 class="line-clamp-1 text-lg font-black leading-tight">{{ orden.evento?.titulo || 'Evento' }}</h2>
            <p class="flex flex-wrap items-center gap-x-3 text-xs text-gray-200">
              <span class="inline-flex items-center gap-1"><Calendar class="size-3.5" aria-hidden="true" />{{ formatearFecha(orden.evento?.fecha_hora) }}</span>
              <span class="inline-flex items-center gap-1"><MapPin class="size-3.5" aria-hidden="true" />{{ orden.evento?.teatro?.nombre || 'Recinto' }}</span>
            </p>
          </div>
        </div>

        <div class="relative mx-5 h-0 border-t-2 border-dashed border-white/20" aria-hidden="true" />

        <ul class="flex flex-1 flex-col gap-2 p-5">
          <li v-for="boleto in orden.boletos" :key="boleto.numero_control">
            <button
              type="button"
              class="flex w-full items-center justify-between gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-left transition-colors hover:bg-white/10"
              :aria-label="`Ver QR del asiento ${boleto.numero_asiento}, fila ${boleto.fila_palco}`"
              @click="abrir(orden, boleto)"
            >
              <span class="min-w-0">
                <span class="block truncate text-xs font-bold tracking-wide text-indigo-200">{{ boleto.seccion_pasillo }}</span>
                <span class="block text-sm font-bold">Fila {{ boleto.fila_palco }} · Asiento {{ boleto.numero_asiento }}</span>
              </span>
              <span class="flex shrink-0 items-center gap-2">
                <StatusBadge dominio="acceso" :valor="boleto.estatus" />
                <span class="inline-flex items-center gap-1.5 rounded-lg bg-brand px-3 py-1.5 text-xs font-bold"><QrCode class="size-4" aria-hidden="true" /> Ver QR</span>
              </span>
            </button>
          </li>
          <li class="mt-auto flex items-center justify-between pt-3 text-xs text-gray-300">
            <span class="font-mono">{{ orden.folio }}</span>
            <span class="font-bold text-white"><MoneyText :valor="orden.monto_total" /></span>
          </li>
        </ul>
      </article>
    </div>

    <ModalBase v-model="modalAbierto" titulo="Pase de entrada" tamano="sm">
      <div v-if="boletoSel" data-testid="pase" class="text-center">
        <h3 class="text-lg font-black leading-tight text-ink">{{ ordenSel?.evento?.titulo }}</h3>
        <p class="mt-1 text-xs text-ink-muted">{{ formatearFecha(ordenSel?.evento?.fecha_hora) }} · {{ ordenSel?.evento?.teatro?.nombre }}</p>
        <dl class="mt-4 grid grid-cols-3 gap-3 rounded-2xl bg-surface-low py-3 text-center">
          <div><dt class="text-xs text-ink-muted">Zona</dt><dd class="truncate px-1 text-sm font-black text-ink">{{ boletoSel.seccion_pasillo }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Fila</dt><dd class="text-sm font-black text-ink">{{ boletoSel.fila_palco }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Asiento</dt><dd class="text-sm font-black text-ink">{{ boletoSel.numero_asiento }}</dd></div>
        </dl>

        <div class="my-5 flex justify-center" :class="puedeIngresar ? '' : 'opacity-40'">
          <QrBoleto :token="boletoSel.token_qr" :etiqueta="boletoSel.numero_control" :tamano="224" />
        </div>

        <p v-if="puedeIngresar" data-testid="valido" class="badge-ok"><CircleCheck class="size-3.5" aria-hidden="true" /> Válido para ingresar</p>
        <p v-else data-testid="no-valido" role="status" class="badge-danger">{{ boletoSel.estatus === 'validado' ? 'Este boleto ya fue usado en la puerta' : 'Este boleto fue revocado y no permite el ingreso' }}</p>
        <p class="mt-3 break-all font-mono text-xs text-ink-muted">Folio {{ boletoSel.numero_control }}</p>
        <p v-if="puedeIngresar" class="mt-1 text-xs text-ink-muted">Sube el brillo de tu pantalla al llegar a la puerta.</p>
      </div>
    </ModalBase>
  </div>
</template>
