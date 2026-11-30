<script setup>
import { ZONA } from '../../utils/zona';
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { ArrowLeft, Banknote, CreditCard, Printer, TriangleAlert } from 'lucide-vue-next';
import SeatMap from '../../Components/SeatMap.vue';
import MoneyText from '../../Components/ui/MoneyText.vue';
import BarraAccion from '../../Components/movil/BarraAccion.vue';
import ModalBase from '../../Components/ui/ModalBase.vue';
import { useEsMovil } from '../../composables/useDispositivo';
import { useNativo } from '../../composables/useNativo';
import { useApi } from '../../composables/useApi';

const PALETA = ['#8b5cf6', '#2563eb', '#059669', '#d97706', '#db2777', '#0891b2'];
const route = useRoute();
const api = useApi();
const { vibrar } = useNativo();
const esMovil = useEsMovil();
const cobroAbierto = ref(false);
const propsCobro = computed(() => (esMovil.value
  ? { modelValue: cobroAbierto.value, titulo: 'Cobro', 'onUpdate:modelValue': (v) => { cobroAbierto.value = v; } }
  : { class: 'card p-5', 'aria-labelledby': 't-cobro' }));

const cargando = ref(true);
const error = ref('');
const evento = ref(null);
const teatro = ref(null);
const zonas = ref([]);
const asientos = ref([]);
const seleccionados = ref([]);
const metodo = ref('efectivo');
const email = ref('');
const recibido = ref('');
const vendiendo = ref(false);
const errorVenta = ref('');
const aviso = ref('');
const recibo = ref(null);

const maxBoletos = computed(() => evento.value?.max_boletos_por_orden ?? 7);
// R-01: la venta de mostrador no cobra cargo por servicio.
const comision = 0;
const total = computed(() => seleccionados.value.reduce((a, s) => a + s.precio_base, 0) + comision);
const cambio = computed(() => Math.round((Number(recibido.value) - total.value) * 100) / 100);
const emailValido = computed(() => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim()));
const efectivoSuficiente = computed(() => metodo.value !== 'efectivo' || (recibido.value !== '' && cambio.value >= 0));
const puedeVender = computed(() => seleccionados.value.length > 0 && emailValido.value && efectivoSuficiente.value && !vendiendo.value);
const fecha = (f) => new Date(f).toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'medium', timeStyle: 'short' });

const cargar = async () => {
  cargando.value = true;
  try {
    const d = await api.get(`/api/eventos/${route.params.id}/mapa`, { silencioso: true });
    evento.value = d.evento;
    teatro.value = d.teatro;
    zonas.value = (d.zonas ?? []).map((z, i) => ({ ...z, color_bg: z.color || PALETA[i % PALETA.length] }));
    asientos.value = d.asientos ?? [];
    const libres = new Set(asientos.value.filter((a) => a.estatus === 'disponible').map((a) => String(a.id)));
    seleccionados.value = seleccionados.value.filter((s) => libres.has(String(s.id)));
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
};

const alternar = (a) => {
  aviso.value = '';
  const i = seleccionados.value.findIndex((s) => String(s.id) === String(a.id));
  if (i !== -1) { seleccionados.value.splice(i, 1); return; }
  if (seleccionados.value.length >= maxBoletos.value) { aviso.value = `Máximo ${maxBoletos.value} boletos por venta.`; return; }
  const z = zonas.value.find((x) => String(x.id) === String(a.zona_evento_id));
  seleccionados.value.push({ id: a.id, etiqueta: a.etiqueta || `${a.fila}${a.numero}`, nombre_zona: z?.nombre_zona ?? a.nombre_zona ?? 'General', precio_base: Number(a.precio_base || 0) });
};

const vender = async () => {
  errorVenta.value = '';
  vendiendo.value = true;
  try {
    recibo.value = await api.post('/api/boletos/comprar-pos', {
      evento_id: Number(route.params.id), asiento_ids: seleccionados.value.map((s) => s.id), metodo_pago: metodo.value, cliente_email: email.value.trim(),
    }, { silencioso: true });
    cobroAbierto.value = false;
    vibrar(80);
    recibo.value = { ...recibo.value, recibido: metodo.value === 'efectivo' ? Number(recibido.value) : null, cambio: metodo.value === 'efectivo' ? cambio.value : null };
  } catch (e) {
    errorVenta.value = e.message;
    await cargar(); // otro cajero pudo tomar un asiento: se refresca el mapa
  } finally {
    vendiendo.value = false;
  }
};
const nuevaVenta = async () => {
  recibo.value = null;
  seleccionados.value = [];
  email.value = '';
  recibido.value = '';
  await cargar();
};
const imprimir = () => window.print();

onMounted(cargar);
</script>

<template>
  <div class="mx-auto w-full max-w-6xl space-y-4 px-4 py-5">
    <Esqueleto v-if="cargando" tipo="mapa" texto="Cargando mapa…" class="py-16 text-center text-sm text-ink-muted" />
    <div v-else-if="error" class="card p-8 text-center"><TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" /><p role="alert" class="text-sm text-ink-muted">{{ error }}</p></div>

    <!-- Comprobante: solo se imprime esto -->
    <section v-else-if="recibo" class="mx-auto max-w-sm space-y-4">
      <article id="recibo" data-testid="recibo" class="rounded-xl border border-line bg-white p-5 font-mono text-xs text-gray-900">
        <p class="text-center text-sm font-bold">KikiiTick · Taquilla</p>
        <p class="text-center">{{ evento.titulo }}</p>
        <p class="text-center">{{ teatro.nombre }} · {{ fecha(evento.fecha_hora) }}</p>
        <hr class="my-2 border-dashed border-gray-400" />
        <p>Folio: {{ recibo.folio }}</p>
        <p>Fecha: {{ fecha(recibo.fecha_venta) }}</p>
        <ul class="my-2 space-y-1">
          <li v-for="b in recibo.boletos" :key="b.numero_control">{{ b.seccion_pasillo }} · Fila {{ b.fila_palco }} · Asiento {{ b.numero_asiento }}<br /><span class="text-gray-600">{{ b.numero_control }}</span></li>
        </ul>
        <hr class="my-2 border-dashed border-gray-400" />
        <p class="flex justify-between"><span>Subtotal</span><span>${{ Number(recibo.monto_neto).toFixed(2) }}</span></p>
        <p class="flex justify-between"><span>Cargo por servicio</span><span>${{ Number(recibo.total_comisiones).toFixed(2) }}</span></p>
        <p class="flex justify-between text-sm font-bold"><span>Total</span><span>${{ Number(recibo.total).toFixed(2) }}</span></p>
        <template v-if="recibo.recibido !== null"><p class="flex justify-between"><span>Efectivo recibido</span><span>${{ recibo.recibido.toFixed(2) }}</span></p><p class="flex justify-between"><span>Cambio</span><span>${{ recibo.cambio.toFixed(2) }}</span></p></template>
        <p class="mt-2 text-center">{{ recibo.metodo_pago === 'efectivo' ? 'Pago en efectivo' : 'Pago con tarjeta física' }}</p>
      </article>
      <div class="flex gap-3 print:hidden">
        <button type="button" data-testid="imprimir" class="btn-ghost flex-1 py-3 text-sm" @click="imprimir"><Printer class="size-4" aria-hidden="true" /> Imprimir comprobante</button>
        <button type="button" data-testid="nueva" class="btn-primary flex-1 py-3 text-sm" @click="nuevaVenta">Nueva venta</button>
      </div>
    </section>

    <template v-else>
      <router-link :to="{ name: 'POSTaquilla' }" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-text"><ArrowLeft class="size-4" aria-hidden="true" /> Cambiar de evento</router-link>
      <h2 class="text-lg font-black text-ink">{{ evento.titulo }}</h2>

      <div class="grid items-start gap-5 lg:grid-cols-3">
        <div class="lg:col-span-2"><SeatMap :asientos="asientos" :zonas="zonas" :seleccionados="seleccionados.map((s) => s.id)" :bloqueado="vendiendo" titulo="Elige los asientos" @toggle="alternar" /></div>

        <component :is="esMovil ? ModalBase : 'section'" v-bind="propsCobro">
        <div class="space-y-4">
          <h3 v-if="!esMovil" id="t-cobro" class="text-sm font-bold text-ink">Cobro</h3>
          <p v-if="errorVenta" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ errorVenta }}</p>
          <p v-if="aviso" role="status" class="text-xs font-semibold text-amber-700 dark:text-amber-300">{{ aviso }}</p>
          <p v-if="!seleccionados.length" class="text-sm text-ink-muted">Toca los asientos del mapa.</p>
          <ul v-else class="divide-y divide-line/50 text-sm">
            <li v-for="s in seleccionados" :key="s.id" class="flex justify-between py-2"><span>{{ s.nombre_zona }} · <span class="font-mono">{{ s.etiqueta }}</span></span><MoneyText :valor="s.precio_base" :mostrar-moneda="false" /></li>
          </ul>
          <dl class="space-y-1 text-sm">
            <div class="flex justify-between text-ink-muted"><dt>Cargo por servicio</dt><dd data-testid="comision"><MoneyText :valor="comision" :mostrar-moneda="false" /></dd></div>
            <div class="flex justify-between text-lg font-black text-ink"><dt>Total</dt><dd data-testid="total" class="text-brand-text"><MoneyText :valor="total" /></dd></div>
          </dl>

          <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Método de pago">
            <button type="button" role="radio" :aria-checked="metodo === 'efectivo'" :class="['flex items-center justify-center gap-1.5 rounded-xl border-2 py-3 text-sm font-bold', metodo === 'efectivo' ? 'border-brand bg-brand-soft text-brand-text' : 'border-line text-ink-muted']" @click="metodo = 'efectivo'"><Banknote class="size-4" aria-hidden="true" /> Efectivo</button>
            <button type="button" role="radio" :aria-checked="metodo === 'tarjeta_fisica'" :class="['flex items-center justify-center gap-1.5 rounded-xl border-2 py-3 text-sm font-bold', metodo === 'tarjeta_fisica' ? 'border-brand bg-brand-soft text-brand-text' : 'border-line text-ink-muted']" @click="metodo = 'tarjeta_fisica'"><CreditCard class="size-4" aria-hidden="true" /> Tarjeta</button>
          </div>

          <div v-if="metodo === 'efectivo'">
            <label for="rec" class="mb-1 block text-xs font-semibold text-ink">Efectivo recibido</label>
            <input id="rec" v-model="recibido" type="number" min="0" step="0.01" inputmode="decimal" class="field py-3 text-lg" />
            <p v-if="recibido !== ''" data-testid="cambio" class="mt-1 text-sm font-bold" :class="cambio >= 0 ? 'text-cta dark:text-emerald-300' : 'text-danger dark:text-rose-300'">{{ cambio >= 0 ? `Cambio: $${cambio.toFixed(2)}` : `Faltan $${Math.abs(cambio).toFixed(2)}` }}</p>
          </div>

          <div>
            <label for="mail" class="mb-1 block text-xs font-semibold text-ink">Correo del cliente <span aria-hidden="true" class="text-danger">*</span><span class="sr-only">(obligatorio)</span></label>
            <input id="mail" v-model="email" type="email" class="field py-3" autocomplete="off" />
            <p class="mt-1 text-xs text-ink-muted">Ahí recibirá sus boletos.</p>
          </div>

          <button type="button" data-testid="vender" class="btn-cta w-full py-4 text-base" :disabled="!puedeVender" @click="vender">{{ vendiendo ? 'Registrando…' : 'Cobrar y emitir boletos' }}</button>
        </div>
        </component>
      </div>

      <BarraAccion v-if="esMovil">
        <p v-if="aviso" role="status" class="mb-2 text-xs font-semibold text-amber-700 dark:text-amber-300">{{ aviso }}</p>
        <div class="flex items-center gap-3">
          <div class="min-w-0 flex-1">
            <p class="text-xs font-semibold text-ink-muted">{{ seleccionados.length }} / {{ maxBoletos }} asientos</p>
            <p class="text-xl font-black text-brand-text"><MoneyText :valor="total" /></p>
          </div>
          <button type="button" data-testid="abrir-cobro" class="btn-cta min-h-12 shrink-0 px-6 text-base" :disabled="!seleccionados.length" :aria-expanded="cobroAbierto" @click="cobroAbierto = true">Cobrar</button>
        </div>
      </BarraAccion>
    </template>
  </div>
</template>

<style>
@media print {
  body * { visibility: hidden; }
  #recibo, #recibo * { visibility: visible; }
  #recibo { position: absolute; left: 0; top: 0; width: 80mm; border: 0; }
}
</style>
