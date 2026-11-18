<template>
  <div>
    <div class="flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-4 mb-6">
      <div class="relative flex-1 max-w-md">
        <label for="buscar-recinto" class="sr-only">Buscar recinto</label>
        <input id="buscar-recinto" v-model="filtro" type="text" placeholder="Buscar recinto por nombre o ubicación..."
          class="w-full pl-10 pr-4 py-2.5 bg-white border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all" />
        <span class="absolute left-3.5 top-3 text-gray-400 text-sm" aria-hidden="true">🔍</span>
      </div>
      <button type="button" @click="abrirWizard()" class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl shadow-sm transition-all flex items-center justify-center gap-2 cursor-pointer">
        <span aria-hidden="true">➕</span> Nuevo Recinto
      </button>
    </div>

    <div v-if="cargando" class="text-center py-16 text-gray-500 text-sm">Cargando tus recintos...</div>

    <div v-else-if="filtrados.length === 0" class="bg-white rounded-2xl border border-dashed border-gray-300 p-12 text-center">
      <div class="text-4xl mb-3" aria-hidden="true">🏛️</div>
      <h3 class="text-base font-semibold text-gray-800">No se encontraron recintos</h3>
      <p class="text-sm text-gray-500 mt-1 max-w-sm mx-auto">Registra tu primer recinto: el asistente genera su plano y luego podrás crear eventos.</p>
      <button type="button" @click="abrirWizard()" class="mt-4 px-4 py-2 bg-indigo-50 text-indigo-600 text-sm font-medium rounded-xl hover:bg-indigo-100 transition-all cursor-pointer">Registrar Recinto</button>
    </div>

    <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-6">
      <article v-for="r in filtrados" :key="r.id" class="bg-white rounded-2xl border border-gray-100 shadow-sm hover:shadow-md transition-all p-6 flex flex-col justify-between">
        <div>
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <h2 class="text-lg font-bold text-gray-900 truncate">{{ r.nombre }}</h2>
              <span class="inline-block mt-1 px-2 py-0.5 bg-indigo-50 text-indigo-700 text-[10px] font-bold rounded uppercase">
                {{ r.layout_activo?.tipo_escenario === 'centro' ? '🏟️ Arena 360°' : '🎭 Frontal' }}
              </span>
            </div>
            <span class="px-2.5 py-1 bg-indigo-50 text-indigo-700 text-xs font-semibold rounded-lg shrink-0">👥 Aforo: {{ Number(r.capacidad_total).toLocaleString() }}</span>
          </div>
          <p class="text-xs text-gray-500 mt-2">📍 {{ r.ubicacion }}</p>

          <dl class="mt-4 grid grid-cols-3 gap-2 text-center text-xs">
            <div class="p-2 bg-gray-50 rounded-xl"><dt class="text-gray-500">Plano</dt><dd class="font-bold text-gray-900">{{ r.layout_activo ? 'v' + r.layout_activo.version : '—' }}</dd></div>
            <div class="p-2 bg-gray-50 rounded-xl"><dt class="text-gray-500">Butacas</dt><dd class="font-bold text-gray-900">{{ r.butacas }}</dd></div>
            <div class="p-2 bg-gray-50 rounded-xl"><dt class="text-gray-500">Eventos</dt><dd class="font-bold text-gray-900">{{ r.eventos_count }}</dd></div>
          </dl>
          <p v-if="r.layout_activo" class="text-[11px] text-gray-400 mt-2">
            Cuadrícula {{ r.layout_activo.filas }} × {{ r.layout_activo.columnas }}
          </p>
        </div>

        <div class="mt-6 pt-4 border-t border-gray-100 flex items-center justify-between gap-2">
          <button type="button" @click="editor = r" class="px-3 py-1.5 bg-indigo-50 text-indigo-600 hover:bg-indigo-100 text-xs font-semibold rounded-lg transition-all cursor-pointer">🧱 Editar plano</button>
          <div class="flex items-center gap-1">
            <button type="button" @click="abrirWizard(r)" class="px-3 py-1.5 text-gray-600 hover:bg-gray-100 text-xs font-medium rounded-lg transition-all cursor-pointer">✏️ Datos</button>
            <button type="button" @click="eliminar(r)" :disabled="r.eventos_count > 0" :title="r.eventos_count > 0 ? 'Tiene eventos asociados: no se puede eliminar' : 'Eliminar recinto'"
              class="px-3 py-1.5 text-rose-600 hover:bg-rose-50 text-xs font-medium rounded-lg transition-all disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer" aria-label="Eliminar recinto">🗑️</button>
          </div>
        </div>
      </article>
    </div>

    <RecintoWizard v-if="wizardVisible" :recinto="recintoEnEdicion" @cerrar="wizardVisible = false" @guardado="alGuardar" />
    <EditorLayoutRecinto v-if="editor" :recinto="editor" @cerrar="editor = null" @cambiado="$emit('cambiado')" />
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { axios } from '../../composables/useAuth';
import RecintoWizard from './RecintoWizard.vue';
import EditorLayoutRecinto from '../EditorLayoutRecinto.vue';

const props = defineProps({ recintos: { type: Array, required: true }, cargando: { type: Boolean, default: false } });
const emit = defineEmits(['cambiado', 'exito', 'error']);

const filtro = ref('');
const wizardVisible = ref(false);
const recintoEnEdicion = ref(null);
const editor = ref(null);

const filtrados = computed(() => {
  const q = filtro.value.trim().toLowerCase();
  return q ? props.recintos.filter((r) => r.nombre.toLowerCase().includes(q) || r.ubicacion.toLowerCase().includes(q)) : props.recintos;
});

const abrirWizard = (recinto = null) => { recintoEnEdicion.value = recinto; wizardVisible.value = true; };

const alGuardar = ({ mensaje, teatro, abrirEditor }) => {
  wizardVisible.value = false;
  emit('exito', mensaje);
  emit('cambiado');
  if (abrirEditor && teatro) editor.value = { id: teatro.id, nombre: teatro.nombre, capacidad_total: teatro.capacidad_total, layout_activo_id: teatro.layout_activo_id };
};

const eliminar = async (r) => {
  if (!confirm(`¿Eliminar el recinto «${r.nombre}»? Esta acción no se puede deshacer.`)) return;
  try {
    const res = await axios.delete(`/api/organizador/teatros/${r.id}`);
    emit('exito', res.data.message);
    emit('cambiado');
  } catch (e) {
    emit('error', e.response?.data?.message || 'Error al eliminar el recinto.');
  }
};
</script>
