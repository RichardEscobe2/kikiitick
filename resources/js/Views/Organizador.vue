<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <!-- Encabezado del panel -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 mb-6">
      <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-gray-900 flex items-center gap-2"><span aria-hidden="true">🎪</span> Panel de Organizador</h1>
          <p class="text-sm text-gray-500 mt-1">Recintos con su plano físico, eventos con sus zonas y tarifas, y tus taquillas.</p>
        </div>

        <div class="flex bg-gray-100 p-1 rounded-xl self-start md:self-auto" role="tablist" aria-label="Secciones del panel">
          <button v-for="t in tabs" :key="t.id" type="button" role="tab" :aria-selected="tabActual === t.id" @click="tabActual = t.id"
            :class="['px-4 py-2 text-sm font-semibold rounded-lg transition-all cursor-pointer', tabActual === t.id ? 'bg-white text-indigo-600 shadow-sm' : 'text-gray-600 hover:text-gray-900']">{{ t.etiqueta }}</button>
        </div>
      </div>
    </div>

    <!-- Mensajes globales -->
    <div v-if="mensajeExito" role="status" class="mb-6 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl flex justify-between items-center text-sm">
      <span>{{ mensajeExito }}</span>
      <button type="button" @click="mensajeExito = ''" class="font-bold text-emerald-800 cursor-pointer" aria-label="Cerrar mensaje">✕</button>
    </div>
    <div v-if="mensajeError" role="alert" class="mb-6 p-4 bg-rose-50 border border-rose-200 text-rose-700 rounded-xl flex justify-between items-center text-sm">
      <span>{{ mensajeError }}</span>
      <button type="button" @click="mensajeError = ''" class="font-bold text-rose-800 cursor-pointer" aria-label="Cerrar mensaje">✕</button>
    </div>

    <TabRecintos v-if="tabActual === 'recintos'" :recintos="recintos" :cargando="cargando"
      @cambiado="cargarRecintos" @exito="avisarExito" @error="avisarError" />
    <TabEventos v-else-if="tabActual === 'eventos'" :recintos="recintos" @exito="avisarExito" @error="avisarError" />
    <GestionTaquillas v-else-if="tabActual === 'taquillas'" />
  </div>
</template>

<script setup>
import { ref, onMounted, watch } from 'vue';
import { axios } from '../composables/useAuth';
import GestionTaquillas from './GestionTaquillas.vue';
import TabRecintos from '../Components/organizador/TabRecintos.vue';
import TabEventos from '../Components/organizador/TabEventos.vue';

// Contenedor delgado: la lógica de cada sección vive en su componente
// (recintos → TabRecintos / EditorLayoutRecinto, eventos → TabEventos / EventoWizard, taquillas → GestionTaquillas).
const tabs = [
  { id: 'recintos', etiqueta: '🏛️ Mis Recintos' },
  { id: 'eventos', etiqueta: '🎟️ Mis Eventos' },
  { id: 'taquillas', etiqueta: '🏧 Taquillas y Cajeros' },
];

// La ruta (/organizador/recintos | eventos | taquillas) decide la pestaña inicial y la sincroniza al navegar.
const props = defineProps({ tabInicial: { type: String, default: 'recintos' } });
const tabActual = ref(props.tabInicial);
watch(() => props.tabInicial, (t) => { tabActual.value = t; });
const recintos = ref([]);
const cargando = ref(true);
const mensajeExito = ref('');
const mensajeError = ref('');

const avisarExito = (m) => { mensajeError.value = ''; mensajeExito.value = m; };
const avisarError = (m) => { mensajeExito.value = ''; mensajeError.value = m; };

const cargarRecintos = async () => {
  try {
    recintos.value = (await axios.get('/api/organizador/teatros')).data;
  } catch {
    avisarError('Error de conexión al cargar recintos.');
  } finally {
    cargando.value = false;
  }
};

onMounted(cargarRecintos);
</script>
