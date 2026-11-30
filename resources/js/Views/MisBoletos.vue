<script setup>
import Esqueleto from '../Components/ui/Esqueleto.vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Armchair, CircleCheck, Share2, Ticket, TriangleAlert } from 'lucide-vue-next';
import OrdenCard from '../Components/boletos/OrdenCard.vue';
import OrdenDevueltaCard from '../Components/boletos/OrdenDevueltaCard.vue';
import OrdenPendienteCard from '../Components/boletos/OrdenPendienteCard.vue';
import QrBoleto from '../Components/QrBoleto.vue';
import BotonCopiar from '../Components/ui/BotonCopiar.vue';
import ControlSegmentado from '../Components/ui/ControlSegmentado.vue';
import EmptyState from '../Components/ui/EmptyState.vue';
import ModalBase from '../Components/ui/ModalBase.vue';
import { useApi } from '../composables/useApi';
import { useEsMovil } from '../composables/useDispositivo';
import { useNativo } from '../composables/useNativo';
import { useToast } from '../composables/useToast';
import { clasificarOrdenes, resumenBoletos } from '../utils/boletos';
import { formatFechaHora } from '../utils/format';

const api = useApi();
const nativo = useNativo();
const toast = useToast();
const esMovil = useEsMovil();
// En el teléfono el QR ocupa casi todo el ancho de la hoja para que el lector lo capte a la primera.
const tamanoQr = computed(() => (esMovil.value ? Math.max(240, Math.min(288, window.innerWidth - 80)) : 224));

const cargando = ref(true);
const error = ref('');
const ordenes = ref([]);
const pestana = ref('');
const modalAbierto = ref(false);
const ordenSel = ref(null);
const boletoSel = ref(null);

const grupos = computed(() => clasificarOrdenes(ordenes.value));
const resumen = computed(() => resumenBoletos(grupos.value.proximas));
const PESTANAS = computed(() => [
  { id: 'proximos', etiqueta: 'Próximos', n: grupos.value.proximas.length },
  { id: 'pasados', etiqueta: 'Pasados', n: grupos.value.pasadas.length },
  ...(grupos.value.pendientes.length ? [{ id: 'pendientes', etiqueta: 'Pendientes de pago', n: grupos.value.pendientes.length }] : []),
]);
// Móvil: tres columnas fijas con etiquetas cortas (sin carrusel).
const SEGMENTOS = computed(() => [
  { valor: 'proximos', etiqueta: `Próximos (${grupos.value.proximas.length})` },
  { valor: 'pasados', etiqueta: `Pasados (${grupos.value.pasadas.length})` },
  { valor: 'pendientes', etiqueta: `Pendientes (${grupos.value.pendientes.length})` },
]);
const visibles = computed(() => ({ proximos: grupos.value.proximas, pasados: grupos.value.pasadas, pendientes: grupos.value.pendientes })[pestana.value] ?? []);

// Un boleto ya usado o revocado NO es «válido para ingresar»: el pase lo dice con su estado real.
const puedeIngresar = computed(() => boletoSel.value?.estatus === 'pendiente');
const usadoEl = computed(() => (boletoSel.value?.escaneado_at ? formatFechaHora(boletoSel.value.escaneado_at) : ''));

const abrir = (orden, boleto) => {
  ordenSel.value = orden;
  boletoSel.value = boleto;
  modalAbierto.value = true;
};

// Se comparten los datos de la función, nunca el QR ni el folio: cualquiera de los dos permite entrar.
const compartirPase = async () => {
  const e = ordenSel.value?.evento;
  const b = boletoSel.value;
  const r = await nativo.compartir({
    titulo: e?.titulo ?? 'Mi boleto',
    texto: `${formatFechaHora(e?.fecha_hora)} · ${e?.teatro?.nombre ?? ''} · ${b.seccion_pasillo}, fila ${b.fila_palco}, asiento ${b.numero_asiento}`,
  });
  if (r === 'copiado') toast.info('Datos del evento copiados.');
};

// Con el pase abierto se pide mantener la pantalla encendida (si el navegador lo permite).
let bloqueoPantalla = null;
const soltarPantalla = () => { bloqueoPantalla?.release?.().catch(() => {}); bloqueoPantalla = null; };
watch(modalAbierto, async (abierto) => {
  if (!abierto) { soltarPantalla(); return; }
  try { bloqueoPantalla = await navigator.wakeLock?.request('screen'); } catch { /* sin permiso: no es un error */ }
});
onUnmounted(soltarPantalla);

async function cargar() {
  try {
    ordenes.value = await api.get('/api/mis-boletos', { silencioso: true });
    const g = grupos.value;
    pestana.value = g.proximas.length ? 'proximos' : g.pendientes.length ? 'pendientes' : g.pasadas.length ? 'pasados' : 'proximos';
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
}

onMounted(cargar);
</script>

<template>
  <div class="mx-auto w-full max-w-6xl px-4 py-5 escritorio:py-10">
    <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
      <div>
        <h1 class="titulo-pagina text-3xl font-black tracking-tight text-ink">Mis boletos</h1>
        <p class="titulo-pagina mt-1 text-sm text-ink-muted">Presenta el código QR de cada boleto en el acceso al evento.</p>
      </div>
      <dl v-if="!cargando && !error && ordenes.length" class="flex w-full min-w-0 gap-3 escritorio:w-auto" data-testid="resumen">
        <div class="rounded-2xl border border-line bg-surface px-4 py-2.5">
          <dt class="text-xs font-semibold text-ink-muted">Boletos activos</dt>
          <dd class="flex items-center gap-1.5 text-xl font-black text-ink" data-testid="activos"><Ticket class="size-5 text-brand-text" aria-hidden="true" />{{ resumen.activos }}</dd>
        </div>
        <div v-if="resumen.proximo" class="min-w-0 flex-1 escritorio:max-w-56 escritorio:flex-none rounded-2xl border border-line bg-surface px-4 py-2.5">
          <dt class="text-xs font-semibold text-ink-muted">Próximo evento</dt>
          <dd class="truncate text-sm font-black text-ink" data-testid="proximo">{{ resumen.proximo.titulo }}</dd>
          <dd class="text-xs text-ink-muted">{{ formatFechaHora(resumen.proximo.fecha_hora) }}</dd>
        </div>
      </dl>
    </header>

    <Esqueleto v-if="cargando" siempre tipo="tarjetas" texto="Cargando tus boletos…" class="py-20 text-center text-sm font-medium text-ink-muted" />

    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <h2 class="mb-1 text-lg font-bold text-ink">No pudimos cargar tus boletos</h2>
      <p role="alert" class="text-sm text-ink-muted">{{ error }}</p>
    </div>

    <div v-else-if="ordenes.length === 0" class="card">
      <EmptyState titulo="Aún no tienes boletos" descripcion="Cuando completes una compra, tus boletos aparecerán aquí con su código QR." :icono="Armchair">
        <template #acciones><router-link to="/" class="btn-primary px-4 py-2 text-sm">Explorar eventos</router-link></template>
      </EmptyState>
    </div>

    <template v-else>
      <section v-if="grupos.devueltas.length" class="mb-6 space-y-3" aria-labelledby="t-devueltas">
        <h2 id="t-devueltas" class="text-sm font-bold text-ink">Reembolsos</h2>
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
          <OrdenDevueltaCard v-for="orden in grupos.devueltas" :key="orden.id" :orden="orden" />
        </div>
      </section>
      <ControlSegmentado v-if="esMovil" v-model="pestana" rol="tablist" etiqueta="Mis órdenes" :opciones="SEGMENTOS" class="mb-4" />
      <div v-else role="tablist" aria-label="Mis órdenes" class="mb-6 flex gap-2 overflow-x-auto">
        <button
          v-for="p in PESTANAS"
          :id="`tab-${p.id}`"
          :key="p.id"
          type="button"
          role="tab"
          :aria-selected="pestana === p.id"
          :aria-controls="`panel-${p.id}`"
          class="min-h-11 shrink-0 cursor-pointer rounded-full px-4 py-2 text-sm font-semibold transition-colors escritorio:min-h-0"
          :class="pestana === p.id ? 'bg-brand text-white' : 'bg-surface text-ink ring-1 ring-line hover:bg-brand-soft'"
          @click="pestana = p.id"
        >
          {{ p.etiqueta }} <span class="ml-1 tabular opacity-80">{{ p.n }}</span>
        </button>
      </div>

      <div :id="`panel-${pestana}`" :key="pestana" class="aparece" role="tabpanel" :aria-labelledby="`tab-${pestana}`">
        <div v-if="visibles.length" class="grid grid-cols-1 gap-6 md:grid-cols-2">
          <template v-for="orden in visibles" :key="orden.id">
            <OrdenPendienteCard v-if="orden.estatus_pago === 'pendiente'" :orden="orden" @vencida="cargar" />
            <OrdenCard v-else :orden="orden" @abrir="(b) => abrir(orden, b)" />
          </template>
        </div>
        <p v-else data-testid="vacio" class="card p-8 text-center text-sm text-ink-muted">
          {{ pestana === 'proximos' ? 'No tienes eventos próximos.' : 'No hay órdenes en esta sección.' }}
          <router-link v-if="pestana === 'proximos'" to="/" class="font-semibold text-brand-text underline">Explorar eventos</router-link>
        </p>
      </div>
    </template>

    <ModalBase v-model="modalAbierto" titulo="Pase de entrada" tamano="sm">
      <div v-if="boletoSel" data-testid="pase" class="text-center">
        <h3 class="text-lg font-black leading-tight text-ink">{{ ordenSel?.evento?.titulo }}</h3>
        <p class="mt-1 text-xs text-ink-muted">{{ formatFechaHora(ordenSel?.evento?.fecha_hora) }} · {{ ordenSel?.evento?.teatro?.nombre }}</p>
        <dl class="mt-4 grid grid-cols-3 gap-3 rounded-2xl bg-surface-low py-3 text-center">
          <div><dt class="text-xs text-ink-muted">Zona</dt><dd class="truncate px-1 text-sm font-black text-ink">{{ boletoSel.seccion_pasillo }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Fila</dt><dd class="text-sm font-black text-ink">{{ boletoSel.fila_palco }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Asiento</dt><dd class="text-sm font-black text-ink">{{ boletoSel.numero_asiento }}</dd></div>
        </dl>

        <div class="my-5 flex justify-center" :class="puedeIngresar ? '' : 'opacity-40'">
          <QrBoleto :token="boletoSel.token_qr" :etiqueta="boletoSel.numero_control" :tamano="tamanoQr" />
        </div>

        <p v-if="puedeIngresar" data-testid="valido" class="badge-ok"><CircleCheck class="size-3.5" aria-hidden="true" /> Válido para ingresar</p>
        <p v-else data-testid="no-valido" role="status" class="badge-danger">{{ boletoSel.estatus === 'validado' ? `Este boleto ya fue usado en la puerta${usadoEl ? ` (${usadoEl})` : ''}` : 'Este boleto fue revocado y no permite el ingreso' }}</p>
        <p class="mt-3 flex flex-wrap items-center justify-center gap-x-1 break-all font-mono text-xs text-ink-muted">Folio {{ boletoSel.numero_control }} <BotonCopiar :texto="boletoSel.numero_control" etiqueta="número de control" /></p>
        <p v-if="puedeIngresar" class="mt-1 text-xs text-ink-muted">Sube el brillo de tu pantalla al llegar a la puerta.</p>
        <button v-if="esMovil" type="button" data-testid="compartir" class="btn-secondary mt-4 min-h-12 w-full text-sm" @click="compartirPase">
          <Share2 class="size-4" aria-hidden="true" /> Compartir datos del evento
        </button>
      </div>
    </ModalBase>
  </div>
</template>
