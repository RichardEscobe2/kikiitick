<template>
  <div>
    <div class="flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-4 mb-6">
      <div class="relative flex-1 max-w-md">
        <label for="buscar-evento" class="sr-only">Buscar evento</label>
        <input id="buscar-evento" v-model="filtro" type="text" placeholder="Buscar evento por título o categoría..."
          class="w-full pl-10 pr-4 py-2.5 bg-white border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all" />
        <span class="absolute left-3.5 top-3 text-gray-400 text-sm" aria-hidden="true">🔍</span>
      </div>
      <button type="button" @click="abrirWizard(null, 1)" class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl shadow-sm transition-all flex items-center justify-center gap-2 cursor-pointer">
        <span aria-hidden="true">🎟️</span> Nuevo Evento
      </button>
    </div>

    <div v-if="cargando" class="text-center py-16 text-gray-500 text-sm">Cargando tus eventos...</div>

    <div v-else-if="filtrados.length === 0" class="bg-white rounded-2xl border border-dashed border-gray-300 p-12 text-center">
      <div class="text-4xl mb-3" aria-hidden="true">🎟️</div>
      <h3 class="text-base font-semibold text-gray-800">No hay eventos creados</h3>
      <p class="text-sm text-gray-500 mt-1 max-w-sm mx-auto">Crea tu primer evento: eliges el recinto, pintas las zonas con sus tarifas y lo publicas.</p>
      <button type="button" @click="abrirWizard(null, 1)" class="mt-4 px-4 py-2 bg-indigo-50 text-indigo-600 text-sm font-medium rounded-xl hover:bg-indigo-100 transition-all cursor-pointer">Crear Evento</button>
    </div>

    <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
      <article v-for="e in filtrados" :key="e.id" class="bg-white rounded-2xl border border-gray-100 shadow-sm hover:shadow-md transition-all overflow-hidden flex flex-col justify-between">
        <div>
          <div class="h-40 w-full bg-gray-100 relative">
            <img :src="e.imagen_url" :alt="e.titulo" class="w-full h-full object-cover" @error="(ev) => (ev.target.style.display = 'none')" />
            <span :class="['absolute top-3 right-3 px-2.5 py-1 text-xs font-bold rounded-lg uppercase tracking-wide border shadow-sm',
              e.estatus === 'activo' ? 'bg-emerald-500 text-white border-emerald-600' : e.estatus === 'borrador' ? 'bg-amber-500 text-white border-amber-600' : 'bg-gray-500 text-white border-gray-600']">{{ e.estatus }}</span>
          </div>

          <div class="p-5">
            <span class="text-[11px] font-bold text-indigo-600 uppercase tracking-wider block mb-1">🏷️ {{ e.categoria }}</span>
            <h3 class="text-base font-bold text-gray-900 leading-snug line-clamp-1">{{ e.titulo }}</h3>
            <div class="mt-3 space-y-1 text-xs text-gray-600">
              <p>🏛️ <span class="font-semibold text-gray-800">{{ e.teatro ? e.teatro.nombre : 'Recinto no asignado' }}</span></p>
              <p>📅 {{ formatearFecha(e.fecha_hora) }}</p>
            </div>

            <!-- Estado comercial -->
            <div v-if="e.resumen" class="mt-3 flex flex-wrap gap-1.5 text-[11px] font-semibold">
              <span class="px-2 py-0.5 rounded-lg bg-gray-100 text-gray-700">{{ e.resumen.zonas }} zona(s)</span>
              <span class="px-2 py-0.5 rounded-lg bg-gray-100 text-gray-700">{{ e.resumen.butacas }} butacas</span>
              <span v-if="e.resumen.butacas_sin_zona > 0" class="px-2 py-0.5 rounded-lg bg-amber-100 text-amber-800">{{ e.resumen.butacas_sin_zona }} sin zona</span>
              <span v-else-if="e.resumen.butacas > 0" class="px-2 py-0.5 rounded-lg bg-emerald-100 text-emerald-800">Zonificado</span>
            </div>
          </div>
        </div>

        <div>
          <div class="px-4 py-2.5 border-t border-gray-100 flex flex-wrap items-center gap-1.5">
            <router-link :to="{ path: '/organizador/dashboard', query: { evento: e.id } }" class="px-2.5 py-1 text-[11px] font-semibold bg-indigo-50 text-indigo-700 hover:bg-indigo-100 rounded-lg">📊 Dashboard</router-link>
            <span class="flex-1"></span>
            <button v-if="e.estatus === 'borrador'" type="button" @click="abrirWizard(e, 3)" class="px-2.5 py-1 text-[11px] font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 rounded-lg cursor-pointer">🚀 Publicar</button>
            <button v-if="e.estatus === 'finalizado'" type="button" @click="cambiarEstatus(e, 'activo')" class="px-2.5 py-1 text-[11px] font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 rounded-lg cursor-pointer">▶ Reactivar</button>
            <button v-if="e.estatus === 'activo'" type="button" @click="cambiarEstatus(e, 'finalizado')" class="px-2.5 py-1 text-[11px] font-semibold bg-gray-100 text-gray-700 hover:bg-gray-200 rounded-lg cursor-pointer">⏹ Finalizar</button>
            <button v-if="e.estatus === 'activo'" type="button" @click="cambiarEstatus(e, 'borrador')" class="px-2.5 py-1 text-[11px] font-semibold bg-amber-50 text-amber-700 hover:bg-amber-100 rounded-lg cursor-pointer">📝 A borrador</button>
          </div>
          <div class="p-4 bg-gray-50 border-t border-gray-100 flex items-center justify-between gap-2">
            <button type="button" @click="abrirWizard(e, 2)" class="px-3 py-1.5 text-xs font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 rounded-lg transition-all cursor-pointer">💲 Zonas y tarifas</button>
            <div class="flex items-center gap-1">
              <button type="button" @click="abrirWizard(e, 1)" class="px-3 py-1.5 text-xs font-semibold text-indigo-600 hover:bg-indigo-50 rounded-lg transition-all cursor-pointer" aria-label="Editar datos del evento">✏️</button>
              <button type="button" @click="eliminar(e)" class="px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 rounded-lg transition-all cursor-pointer" aria-label="Eliminar evento">🗑️</button>
            </div>
          </div>
        </div>
      </article>
    </div>

    <EventoWizard v-if="wizard" :key="wizard.clave" :evento="wizard.evento" :recintos="recintos" :paso-inicial="wizard.paso"
      @cerrar="cerrarWizard" @cambiado="cargar" @exito="(m) => $emit('exito', m)" />
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { axios } from '../../composables/useAuth';
import EventoWizard from './EventoWizard.vue';

const props = defineProps({ recintos: { type: Array, required: true } });
const emit = defineEmits(['exito', 'error']);

const eventos = ref([]);
const cargando = ref(true);
const filtro = ref('');
const wizard = ref(null);

const filtrados = computed(() => {
  const q = filtro.value.trim().toLowerCase();
  return q ? eventos.value.filter((e) => e.titulo.toLowerCase().includes(q) || e.categoria.toLowerCase().includes(q)) : eventos.value;
});

const formatearFecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }) : '');
const mensaje = (e, d) => { const r = e.response?.data; return !r ? 'Error de conexión con el servidor.' : (r.errors ? Object.values(r.errors).flat()[0] : (r.message || d)); };

const cargar = async () => {
  try {
    eventos.value = (await axios.get('/api/organizador/eventos')).data;
  } catch (e) {
    emit('error', 'Error de conexión al cargar eventos.');
  } finally {
    cargando.value = false;
  }
};

const abrirWizard = (evento, paso) => {
  if (!evento && props.recintos.length === 0) {
    emit('error', 'Primero registra un recinto: el evento hereda su plano.');
    return;
  }
  wizard.value = { evento, paso, clave: `${evento?.id ?? 'nuevo'}-${Date.now()}` };
};
const cerrarWizard = () => { wizard.value = null; cargar(); };

const cambiarEstatus = async (e, estatus) => {
  try {
    const { data } = await axios.patch(`/api/organizador/eventos/${e.id}/estatus`, { estatus });
    emit('exito', data.message);
    await cargar();
  } catch (err) {
    emit('error', mensaje(err, 'No se pudo cambiar el estatus.'));
    // Si falta configuración comercial, se lleva al organizador a corregirla.
    if (err.response?.status === 422 && estatus === 'activo') abrirWizard(e, 3);
  }
};

const eliminar = async (e) => {
  if (!confirm(`¿Eliminar el evento «${e.titulo}»?`)) return;
  try {
    const { data } = await axios.delete(`/api/organizador/eventos/${e.id}`);
    emit('exito', data.message);
    await cargar();
  } catch (err) {
    emit('error', mensaje(err, 'Error al eliminar el evento.'));
  }
};

onMounted(cargar);
</script>
