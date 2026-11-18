<template>
  <div class="max-w-6xl mx-auto w-full px-4 sm:px-6 py-8 space-y-6 min-w-0">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <router-link to="/organizador" class="text-xs font-semibold text-indigo-600 hover:underline">← Panel organizador</router-link>
        <h1 class="text-2xl font-extrabold text-gray-900 mt-1">📊 Dashboard de ventas</h1>
        <p class="text-sm text-gray-500">Ingresos, ocupación y control de acceso por evento.</p>
      </div>
      <div class="flex items-center gap-2 w-full sm:w-auto min-w-0">
        <select v-model="eventoId" @change="cargar" class="px-3 py-2 bg-white border border-gray-300 rounded-xl text-sm min-w-0 flex-1 sm:max-w-xs" aria-label="Evento">
          <option v-for="e in eventos" :key="e.id" :value="e.id">{{ e.titulo }} ({{ e.estatus }})</option>
        </select>
        <button type="button" @click="descargarCsv" :disabled="!datos" class="btn-primary px-4 py-2 text-sm shrink-0">
          ⬇️ CSV
        </button>
      </div>
    </div>

    <p v-if="error" class="p-3 bg-rose-50 border border-rose-200 text-rose-700 rounded-xl text-sm">{{ error }}</p>
    <p v-else-if="!cargando && eventos.length === 0" class="p-6 text-center text-sm text-gray-500 bg-white border border-gray-100 rounded-2xl">
      Aún no tienes eventos. Crea uno desde el panel del organizador.
    </p>
    <p v-else-if="cargando" class="text-sm text-gray-500">Cargando…</p>

    <template v-if="datos && !cargando">
      <!-- KPIs -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 *:min-w-0">
        <div v-for="k in kpis" :key="k.titulo" class="bg-white border border-gray-100 rounded-2xl p-4 shadow-sm">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">{{ k.titulo }}</p>
          <p :class="['text-2xl font-extrabold mt-1', k.clase]">{{ k.valor }}</p>
          <p v-if="k.nota" class="text-[11px] text-gray-400 mt-0.5">{{ k.nota }}</p>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 *:min-w-0">
        <!-- Ocupación -->
        <section class="bg-white border border-gray-100 rounded-2xl p-5 shadow-sm lg:col-span-2">
          <h2 class="text-sm font-bold text-gray-900 mb-3">Ocupación del recinto</h2>
          <div class="flex h-3 rounded-full overflow-hidden bg-gray-100" role="img" :aria-label="`Vendidos ${datos.ocupacion.vendidos}, reservados ${datos.ocupacion.reservados}, disponibles ${datos.ocupacion.disponibles}`">
            <div class="bg-emerald-500" :style="{ width: pct(datos.ocupacion.vendidos) + '%' }"></div>
            <div class="bg-amber-400" :style="{ width: pct(datos.ocupacion.reservados) + '%' }"></div>
          </div>
          <dl class="grid grid-cols-4 gap-2 mt-4 text-center text-xs *:min-w-0">
            <div><dt class="text-gray-500">Capacidad</dt><dd class="font-bold text-gray-900 text-base">{{ datos.ocupacion.total }}</dd></div>
            <div><dt class="text-gray-500">Vendidos</dt><dd class="font-bold text-emerald-600 text-base">{{ datos.ocupacion.vendidos }}</dd></div>
            <div><dt class="text-gray-500">En reserva</dt><dd class="font-bold text-amber-600 text-base">{{ datos.ocupacion.reservados }}</dd></div>
            <div><dt class="text-gray-500">Disponibles</dt><dd class="font-bold text-gray-700 text-base">{{ datos.ocupacion.disponibles }}</dd></div>
          </dl>
        </section>

        <!-- Puerta -->
        <section class="bg-white border border-gray-100 rounded-2xl p-5 shadow-sm">
          <h2 class="text-sm font-bold text-gray-900 mb-3">Control de acceso</h2>
          <dl class="grid grid-cols-2 gap-2 text-center text-xs *:min-w-0">
            <div class="p-3 bg-emerald-50 rounded-xl"><dt class="text-gray-500">Validados</dt><dd class="text-2xl font-extrabold text-emerald-600">{{ datos.accesos.validados }}</dd></div>
            <div class="p-3 bg-gray-50 rounded-xl"><dt class="text-gray-500">Pendientes</dt><dd class="text-2xl font-extrabold text-gray-700">{{ datos.accesos.pendientes }}</dd></div>
          </dl>
          <router-link to="/puerta" class="block mt-3 text-center px-3 py-2 text-xs font-semibold bg-indigo-50 text-indigo-700 hover:bg-indigo-100 rounded-lg">🚪 Abrir escáner de puerta</router-link>
        </section>
      </div>

      <!-- Canales -->
      <section class="bg-white border border-gray-100 rounded-2xl p-5 shadow-sm">
        <h2 class="text-sm font-bold text-gray-900 mb-3">Ventas por canal</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm *:min-w-0">
          <div v-for="c in canales" :key="c.nombre" class="p-4 rounded-xl border border-gray-100 bg-gray-50">
            <p class="font-semibold text-gray-800">{{ c.nombre }}</p>
            <p class="text-xs text-gray-500 mt-1">{{ c.datos.ordenes }} órdenes · {{ c.datos.boletos }} boletos</p>
            <p class="text-lg font-extrabold text-gray-900 mt-1">{{ dinero(c.datos.total) }}</p>
          </div>
        </div>
      </section>

      <!-- Por zona -->
      <section class="bg-white border border-gray-100 rounded-2xl shadow-sm overflow-x-auto">
        <h2 class="text-sm font-bold text-gray-900 p-5 pb-3">Rendimiento por zona</h2>
        <table class="w-full text-left text-xs text-gray-600 min-w-[640px]">
          <thead class="bg-gray-50 text-gray-700 font-semibold">
            <tr>
              <th class="p-3">Zona</th><th class="p-3 text-right">Precio base</th><th class="p-3 text-right">Capacidad</th>
              <th class="p-3 text-right">Vendidos</th><th class="p-3 text-right">Reservados</th><th class="p-3 text-right">Disponibles</th><th class="p-3 text-right">Recaudado</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="z in datos.por_zona" :key="z.zona">
              <td class="p-3 font-semibold text-gray-900">{{ z.zona }}</td>
              <td class="p-3 text-right">{{ dinero(z.precio_base) }}</td>
              <td class="p-3 text-right">{{ z.capacidad }}</td>
              <td class="p-3 text-right text-emerald-600 font-semibold">{{ z.vendidos }}</td>
              <td class="p-3 text-right text-amber-600">{{ z.reservados }}</td>
              <td class="p-3 text-right">{{ z.disponibles }}</td>
              <td class="p-3 text-right font-bold text-gray-900">{{ dinero(z.recaudado) }}</td>
            </tr>
            <tr v-if="datos.por_zona.length === 0"><td colspan="7" class="p-4 text-center text-gray-400 italic">Este evento aún no tiene tarifas por zona.</td></tr>
          </tbody>
        </table>
      </section>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import { axios } from '../composables/useAuth';

const route = useRoute();
const eventos = ref([]);
const eventoId = ref(null);
const datos = ref(null);
const cargando = ref(true);
const error = ref('');

const dinero = (v) => Number(v || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
const pct = (n) => (datos.value?.ocupacion.total ? Math.round((n / datos.value.ocupacion.total) * 100) : 0);

const kpis = computed(() => !datos.value ? [] : [
  { titulo: 'Total cobrado al público', valor: dinero(datos.value.ingresos.brutos), clase: 'text-gray-900' },
  { titulo: 'Comisiones', valor: dinero(datos.value.ingresos.comisiones), clase: 'text-amber-600' },
  { titulo: 'Ingreso neto organizador', valor: dinero(datos.value.ingresos.neto), clase: 'text-emerald-600', nota: 'Base sin comisión' },
  { titulo: 'Boletos vendidos', valor: datos.value.canales.online.boletos + datos.value.canales.taquilla.boletos, clase: 'text-indigo-600' },
]);
const canales = computed(() => !datos.value ? [] : [
  { nombre: '🌐 En línea', datos: datos.value.canales.online },
  { nombre: '🏧 Taquilla', datos: datos.value.canales.taquilla },
]);

const cargar = async () => {
  if (!eventoId.value) { cargando.value = false; return; }
  cargando.value = true;
  error.value = '';
  try {
    datos.value = (await axios.get(`/api/organizador/eventos/${eventoId.value}/dashboard`)).data;
  } catch (e) {
    datos.value = null;
    error.value = e.response?.data?.message || 'No se pudo cargar el dashboard.';
  } finally {
    cargando.value = false;
  }
};

const descargarCsv = async () => {
  try {
    const res = await axios.get(`/api/organizador/eventos/${eventoId.value}/dashboard/export`, { responseType: 'blob' });
    const url = URL.createObjectURL(res.data);
    const a = document.createElement('a');
    a.href = url;
    a.download = `dashboard-evento-${eventoId.value}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  } catch {
    error.value = 'No se pudo exportar el CSV.';
  }
};

onMounted(async () => {
  try {
    eventos.value = (await axios.get('/api/organizador/eventos')).data;
    const pedido = Number(route.query.evento);
    eventoId.value = eventos.value.find((e) => e.id === pedido)?.id ?? eventos.value[0]?.id ?? null;
  } catch {
    error.value = 'No se pudieron cargar tus eventos.';
  }
  await cargar();
});
</script>
