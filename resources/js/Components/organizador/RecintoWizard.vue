<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/40 backdrop-blur-sm" role="dialog" aria-modal="true" :aria-label="esEdicion ? 'Editar recinto' : 'Nuevo recinto'">
    <div class="bg-white rounded-2xl w-full max-w-4xl max-h-[92vh] overflow-y-auto p-6 shadow-xl border border-gray-100">
      <div class="flex justify-between items-center mb-4">
        <h3 class="text-lg font-bold text-gray-900">{{ esEdicion ? '✏️ Editar datos del recinto' : '🏛️ Nuevo recinto' }}</h3>
        <button type="button" @click="$emit('cerrar')" class="text-gray-400 hover:text-gray-600 font-bold" aria-label="Cerrar">✕</button>
      </div>

      <form @submit.prevent="guardar" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Datos -->
        <div class="space-y-4">
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1" for="rw-nombre">Nombre del recinto *</label>
            <input id="rw-nombre" v-model="form.nombre" @input="soloLetras" type="text" required maxlength="255" placeholder="Ej. Teatro De La Ciudad"
              class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500/20" />
            <p class="text-[10px] text-gray-400 mt-0.5">Solo letras y espacios.</p>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1" for="rw-ubic">Ubicación / dirección *</label>
            <input id="rw-ubic" v-model="form.ubicacion" type="text" required maxlength="255" placeholder="Ej. Av. Juárez Sur #200, Texcoco"
              class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500/20" />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1" for="rw-aforo">Aforo máximo *</label>
            <input id="rw-aforo" v-model.number="form.capacidad_total" type="number" min="1" required
              class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500/20" />
          </div>

          <template v-if="!esEdicion">
            <fieldset>
              <legend class="block text-xs font-medium text-gray-700 mb-1">Tipo de escenario</legend>
              <div class="grid grid-cols-2 gap-2">
                <button v-for="t in tipos" :key="t.id" type="button" @click="form.tipo = t.id" :aria-pressed="form.tipo === t.id"
                  :class="['p-3 text-left rounded-xl border-2 transition-all cursor-pointer', form.tipo === t.id ? 'border-indigo-600 bg-indigo-50' : 'border-gray-200 hover:border-gray-300']">
                  <span class="block text-sm font-bold text-gray-900">{{ t.icono }} {{ t.titulo }}</span>
                  <span class="block text-[11px] text-gray-500 mt-0.5">{{ t.texto }}</span>
                </button>
              </div>
            </fieldset>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-medium text-gray-700 mb-1" for="rw-filas">Filas de asientos *</label>
                <input id="rw-filas" v-model.number="form.filas" type="number" :min="form.tipo === 'centro' ? 3 : 1" max="26" required
                  class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-700 mb-1" for="rw-por-fila">Asientos por fila *</label>
                <input id="rw-por-fila" v-model.number="form.porFila" type="number" :min="form.tipo === 'centro' ? 3 : 1" max="40" required
                  class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm" />
              </div>
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-700 mb-1" for="rw-pasillos">Columnas que son pasillo</label>
              <input id="rw-pasillos" v-model="form.pasillos" type="text" placeholder="Ej. 6, 12 (posiciones separadas por coma)"
                class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm" />
            </div>
          </template>
          <p v-else class="text-xs text-gray-500 bg-gray-50 border border-gray-100 rounded-xl p-3">
            La estructura física (escenario, asientos y pasillos) se edita en el <strong>plano del recinto</strong>.
          </p>
        </div>

        <!-- Vista previa -->
        <div v-if="!esEdicion" class="min-w-0">
          <div class="flex items-center justify-between mb-2">
            <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Vista previa del plano</h4>
            <span :class="['text-xs font-bold', excedeAforo ? 'text-rose-600' : 'text-indigo-600']">{{ asientosPrevia }} asientos / {{ form.capacidad_total || 0 }}</span>
          </div>
          <p v-if="errorPrevia" class="p-3 bg-amber-50 border border-amber-200 text-amber-800 text-xs rounded-xl">{{ errorPrevia }}</p>
          <div v-else-if="previa" class="max-h-[420px] overflow-auto">
            <LienzoCeldas :celdas="previa.celdas" :columnas="previa.columnas" solo-lectura :tam="1.1" etiqueta="Vista previa del plano"
              :clases="clasesCelda" :titulo="(c) => c.tipo" />
          </div>
          <p v-else class="text-xs text-gray-400">Generando vista previa…</p>
          <p class="text-[11px] text-gray-400 mt-2">El plano nace materializado: podrás ajustarlo celda por celda en el editor. Las zonas y precios se definen en cada evento.</p>
        </div>

        <div class="lg:col-span-2 space-y-3">
          <p v-if="excedeAforo && !esEdicion" role="alert" class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg text-xs font-medium">
            ⚠️ Los {{ asientosPrevia }} asientos generados superan el aforo máximo ({{ form.capacidad_total }}). Reduce filas o asientos por fila, o aumenta el aforo.
          </p>
          <p v-if="error" role="alert" class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg text-xs font-medium">{{ error }}</p>
          <div class="flex flex-wrap justify-end gap-2">
            <button type="button" @click="$emit('cerrar')" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-xl font-medium cursor-pointer">Cancelar</button>
            <button v-if="!esEdicion" type="submit" :disabled="!puedeGuardar" @click="abrirEditor = true"
              class="px-4 py-2 text-sm bg-white border border-indigo-300 text-indigo-700 hover:bg-indigo-50 font-semibold rounded-xl disabled:opacity-50 cursor-pointer">
              Crear y abrir el editor
            </button>
            <button type="submit" :disabled="!puedeGuardar" @click="abrirEditor = false"
              class="px-5 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
              {{ enviando ? 'Guardando…' : (esEdicion ? 'Guardar cambios' : 'Crear recinto') }}
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { axios } from '../../composables/useAuth';
import LienzoCeldas from '../LienzoCeldas.vue';

const props = defineProps({ recinto: { type: Object, default: null } });
const emit = defineEmits(['cerrar', 'guardado']);

const esEdicion = computed(() => !!props.recinto);
const tipos = [
  { id: 'frontal', icono: '🎭', titulo: 'Frontal', texto: 'Escenario arriba y asientos debajo, con pasillos opcionales.' },
  { id: 'centro', icono: '🏟️', titulo: 'Arena 360°', texto: 'Escenario en bloque central con asientos alrededor.' },
];

const form = ref({
  nombre: props.recinto?.nombre ?? '',
  ubicacion: props.recinto?.ubicacion ?? '',
  capacidad_total: props.recinto?.capacidad_total ?? 300,
  tipo: 'frontal', filas: 10, porFila: 16, pasillos: '',
});
const enviando = ref(false);
const error = ref('');
const previa = ref(null);
const errorPrevia = ref('');
const abrirEditor = ref(false);
let temporizador = null;
let secuencia = 0;

const soloLetras = () => { form.value.nombre = form.value.nombre.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s]/g, ''); };

const pasillosArr = () => form.value.pasillos.split(',').map((n) => parseInt(n.trim(), 10)).filter((n) => !isNaN(n) && n > 0);
const asientosPrevia = computed(() => previa.value ? previa.value.celdas.filter((c) => c.tipo === 'asiento').length : 0);
const excedeAforo = computed(() => !!previa.value && asientosPrevia.value > Number(form.value.capacidad_total || 0));
const puedeGuardar = computed(() => !enviando.value && !!form.value.nombre.trim() && !!form.value.ubicacion.trim() && Number(form.value.capacidad_total) > 0
  && (esEdicion.value || (!!previa.value && !excedeAforo.value && !errorPrevia.value)));

const clasesCelda = (c) => ({
  asiento: 'bg-indigo-500', escenario: 'bg-amber-500', pasillo: 'bg-gray-100 border border-dashed border-gray-300', vacio: 'bg-white border border-gray-100',
}[c.tipo]);

const pedirPrevia = async () => {
  const mia = ++secuencia;
  try {
    const { data } = await axios.post('/api/organizador/layouts/previsualizar', {
      tipo_escenario: form.value.tipo, filas: Number(form.value.filas), asientos_por_fila: Number(form.value.porFila), pasillos_slots: pasillosArr(),
    });
    if (mia !== secuencia) return; // llegó una respuesta más nueva
    previa.value = data;
    errorPrevia.value = '';
  } catch (e) {
    if (mia !== secuencia) return;
    previa.value = null;
    errorPrevia.value = e.response?.data?.message || 'No se pudo generar la vista previa.';
  }
};

watch(() => [form.value.tipo, form.value.filas, form.value.porFila, form.value.pasillos], () => {
  if (esEdicion.value) return;
  clearTimeout(temporizador);
  temporizador = setTimeout(pedirPrevia, 300);
});

const guardar = async () => {
  if (!puedeGuardar.value) return;
  enviando.value = true;
  error.value = '';
  try {
    let res;
    if (esEdicion.value) {
      // Solo datos generales: la estructura física se edita en el plano del recinto (layouts versionados).
      res = await axios.put(`/api/organizador/teatros/${props.recinto.id}`, {
        nombre: form.value.nombre.trim(), ubicacion: form.value.ubicacion.trim(), capacidad_total: form.value.capacidad_total,
      });
    } else {
      res = await axios.post('/api/organizador/teatros', {
        nombre: form.value.nombre.trim(), ubicacion: form.value.ubicacion.trim(), capacidad_total: form.value.capacidad_total,
        filas_totales: Number(form.value.filas), asientos_por_fila: Number(form.value.porFila), pasillos_slots: pasillosArr(),
        posicion_escenario: form.value.tipo === 'centro' ? 'centro' : 'arriba',
      });
    }
    emit('guardado', { mensaje: res.data.message, teatro: res.data.teatro, abrirEditor: abrirEditor.value && !esEdicion.value });
  } catch (e) {
    const d = e.response?.data;
    error.value = d ? (d.errors ? Object.values(d.errors).flat()[0] : d.message) : 'Error de conexión con el servidor.';
  } finally {
    enviando.value = false;
  }
};

onMounted(() => { if (!esEdicion.value) pedirPrevia(); });
onBeforeUnmount(() => clearTimeout(temporizador));
</script>
