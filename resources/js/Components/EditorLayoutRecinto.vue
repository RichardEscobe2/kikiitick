<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/40 backdrop-blur-sm" role="dialog" aria-modal="true" aria-label="Editor del plano del recinto">
    <div class="bg-white rounded-2xl w-full max-w-7xl max-h-[94vh] flex flex-col shadow-xl border border-gray-100">
      <!-- Encabezado -->
      <div class="flex items-start justify-between gap-4 p-5 border-b border-gray-100">
        <div class="min-w-0">
          <h3 class="text-lg font-bold text-gray-900 truncate">🧱 Plano del recinto · {{ recinto.nombre }}</h3>
          <p class="text-xs text-gray-500">
            Solo la estructura física: escenario, asientos, pasillos y espacios. Las zonas y los precios se configuran en cada evento.
          </p>
        </div>
        <button type="button" @click="cerrar" class="text-gray-400 hover:text-gray-600 font-bold" aria-label="Cerrar editor">✕</button>
      </div>

      <div v-if="cargando" class="flex-1 flex items-center justify-center py-24 text-sm text-gray-500">Cargando plano…</div>

      <div v-else class="flex-1 overflow-y-auto p-5 grid grid-cols-1 lg:grid-cols-[300px_1fr] gap-6">
        <!-- Panel lateral -->
        <aside class="space-y-5 min-w-0">
          <!-- Versiones -->
          <section aria-label="Versiones del plano">
            <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Versiones</h4>
            <ul class="space-y-1.5">
              <li v-for="v in versiones" :key="v.id">
                <button
                  type="button"
                  @click="seleccionarVersion(v.id)"
                  :class="['w-full text-left px-3 py-2 rounded-lg border text-xs flex items-center justify-between gap-2 cursor-pointer',
                    v.id === layoutId ? 'border-indigo-600 bg-indigo-50' : 'border-gray-200 hover:bg-gray-50']"
                >
                  <span class="font-bold text-gray-900">v{{ v.version }}</span>
                  <span class="flex items-center gap-1 flex-wrap justify-end">
                    <span v-if="v.activo" class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[10px] font-bold">ACTIVA</span>
                    <span :class="['px-1.5 py-0.5 rounded text-[10px] font-bold uppercase', badgeEstado(v.estado)]">{{ v.estado }}</span>
                    <span v-if="v.eventos_count" class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 text-[10px] font-bold">{{ v.eventos_count }} ev.</span>
                  </span>
                </button>
              </li>
            </ul>
          </section>

          <!-- Pinceles -->
          <section aria-label="Pinceles">
            <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Pincel</h4>
            <div class="grid grid-cols-2 gap-2">
              <button
                v-for="p in pinceles"
                :key="p.id"
                type="button"
                :disabled="!editable"
                @click="pincel = p.id"
                :aria-pressed="pincel === p.id"
                :class="['px-3 py-2 text-xs font-semibold rounded-lg border transition-all disabled:opacity-40 cursor-pointer',
                  pincel === p.id ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50']"
              >{{ p.etiqueta }}</button>
            </div>
          </section>

          <!-- Lienzo -->
          <section aria-label="Dimensiones">
            <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Lienzo</h4>
            <div class="grid grid-cols-2 gap-2">
              <label class="text-[11px] text-gray-600">Filas (1-40)
                <input v-model.number="filas" @change="redimensionar" :disabled="!editable" type="number" min="1" max="40" class="mt-1 w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs font-mono disabled:bg-gray-50" />
              </label>
              <label class="text-[11px] text-gray-600">Columnas (1-40)
                <input v-model.number="columnas" @change="redimensionar" :disabled="!editable" type="number" min="1" max="40" class="mt-1 w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs font-mono disabled:bg-gray-50" />
              </label>
            </div>
            <label class="block mt-2 text-[11px] text-gray-600">Vista del escenario
              <select v-model="tipoEscenario" :disabled="!editable" @change="sucio = true" class="mt-1 w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs disabled:bg-gray-50">
                <option value="frontal">Teatro frontal</option>
                <option value="centro">Arena 360° (escenario al centro)</option>
              </select>
            </label>
          </section>

          <!-- Asistente -->
          <section aria-label="Asistente de generación" class="p-3 bg-indigo-50/60 border border-indigo-100 rounded-xl space-y-2">
            <h4 class="text-xs font-bold text-indigo-900 uppercase tracking-wider">✨ Asistente</h4>
            <select v-model="asistente.tipo" class="w-full px-2.5 py-1.5 bg-white border border-gray-300 rounded-lg text-xs">
              <option value="frontal">Frontal (escenario arriba)</option>
              <option value="centro">Arena 360° (bloque central)</option>
            </select>
            <div class="grid grid-cols-2 gap-2">
              <label class="text-[11px] text-gray-600">Filas
                <input v-model.number="asistente.filas" type="number" min="1" max="26" class="mt-1 w-full px-2 py-1.5 bg-white border border-gray-300 rounded-lg text-xs font-mono" />
              </label>
              <label class="text-[11px] text-gray-600">Asientos por fila
                <input v-model.number="asistente.porFila" type="number" min="1" max="40" class="mt-1 w-full px-2 py-1.5 bg-white border border-gray-300 rounded-lg text-xs font-mono" />
              </label>
            </div>
            <label class="block text-[11px] text-gray-600">Columnas de pasillo (posiciones)
              <input v-model="asistente.pasillos" type="text" placeholder="Ej. 6, 12" class="mt-1 w-full px-2 py-1.5 bg-white border border-gray-300 rounded-lg text-xs" />
            </label>
            <button type="button" @click="regenerarLienzo" :disabled="!editable || generando" class="w-full px-3 py-1.5 bg-white border border-indigo-300 text-indigo-700 text-xs font-semibold rounded-lg hover:bg-indigo-50 disabled:opacity-40 cursor-pointer">
              Regenerar este lienzo
            </button>
            <button type="button" @click="nuevaVersionGenerada" :disabled="generando" class="w-full px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg disabled:opacity-50 cursor-pointer">
              ➕ Crear versión nueva con estos datos
            </button>
          </section>
        </aside>

        <!-- Lienzo -->
        <section class="min-w-0 space-y-3" aria-label="Plano">
          <div v-if="layout && !editable" class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
            <span>
              🔒 Esta versión (v{{ layout.version }}) {{ layout.estado === 'archivado' ? 'está archivada' : 'ya la usan eventos' }} y no se modifica en sitio, para no alterar su inventario ni su histórico.
            </span>
            <button type="button" @click="clonar" :disabled="generando" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-semibold rounded-lg disabled:opacity-50 cursor-pointer">Crear nueva versión desde esta</button>
          </div>
          <div v-else-if="layout && layout.estado === 'borrador'" class="p-3 bg-sky-50 border border-sky-200 rounded-xl text-xs text-sky-900">
            📝 Versión en <strong>borrador</strong>: edítala y publícala para que sea el plano activo de tus próximos eventos.
          </div>

          <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <span :class="['font-bold', excedeAforo ? 'text-rose-600' : 'text-indigo-600']">
              {{ totalAsientos }} asientos / {{ recinto.capacidad_total }} de aforo
            </span>
            <span class="text-gray-500">Arrastra sobre las celdas para pintar. Código = letra de fila + número consecutivo.</span>
          </div>

          <LienzoCeldas
            :celdas="celdas"
            :columnas="columnas"
            :solo-lectura="!editable"
            etiqueta="Plano del recinto"
            :estilo="estiloCelda"
            :clases="clasesCelda"
            :texto="textoCelda"
            :titulo="tituloCelda"
            @inicio="pintando = true"
            @pintar="pintar"
            @fin="pintando = false"
          />

          <ul v-if="editable && problemas.length" class="space-y-1">
            <li v-for="p in problemas" :key="p" class="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-1.5">⚠️ {{ p }}</li>
          </ul>
          <p v-if="error" role="alert" class="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-2 font-medium">{{ error }}</p>
          <p v-if="aviso" role="status" class="text-xs text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2 font-medium">{{ aviso }}</p>
        </section>
      </div>

      <div class="flex flex-wrap justify-end gap-2 p-4 border-t border-gray-100">
        <button type="button" @click="cerrar" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-xl font-medium cursor-pointer">Cerrar</button>
        <button v-if="editable" type="button" @click="guardar" :disabled="guardando || !sucio || problemas.length > 0"
          class="px-5 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
          {{ guardando ? 'Guardando…' : (sucio ? 'Guardar plano' : 'Sin cambios') }}
        </button>
        <button v-if="layout && layout.estado === 'borrador'" type="button" @click="publicar" :disabled="guardando || problemas.length > 0"
          class="px-5 py-2 text-sm bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl disabled:opacity-50 cursor-pointer">
          🚀 Publicar como versión activa
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { axios } from '../composables/useAuth';
import LienzoCeldas from './LienzoCeldas.vue';

const props = defineProps({
  recinto: { type: Object, required: true },        // { id, nombre, capacidad_total, layout_activo_id }
  layoutInicialId: { type: Number, default: null },
});
const emit = defineEmits(['cerrar', 'cambiado']);

const pinceles = [
  { id: 'asiento', etiqueta: 'Asiento' },
  { id: 'pasillo', etiqueta: 'Pasillo' },
  { id: 'escenario', etiqueta: 'Escenario' },
  { id: 'vacio', etiqueta: 'Espacio vacío' },
];

const cargando = ref(true);
const guardando = ref(false);
const generando = ref(false);
const error = ref('');
const aviso = ref('');
const sucio = ref(false);
const pintando = ref(false);

const versiones = ref([]);
const layoutId = ref(null);
const layout = ref(null);
const celdas = ref([]);
const filas = ref(10);
const columnas = ref(12);
const tipoEscenario = ref('frontal');
const pincel = ref('asiento');
const asistente = ref({ tipo: 'frontal', filas: 10, porFila: 16, pasillos: '' });

const editable = computed(() => !!layout.value && layout.value.editable);
const letras = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

const badgeEstado = (e) => ({
  publicado: 'bg-indigo-100 text-indigo-700',
  borrador: 'bg-sky-100 text-sky-700',
  archivado: 'bg-gray-200 text-gray-600',
}[e] || 'bg-gray-100 text-gray-600');

const mensaje = (err, defecto) => {
  const d = err.response?.data;
  if (!d) return 'Error de conexión con el servidor.';
  return d.errors ? Object.values(d.errors).flat()[0] : (d.message || defecto);
};

// ───────── Carga ─────────
const construirCeldas = (lista, nf, nc) => {
  const mapa = {};
  lista.forEach((c) => { mapa[`${c.fila}-${c.columna}`] = c.tipo; });
  const out = [];
  for (let f = 0; f < nf; f++) for (let c = 0; c < nc; c++) out.push({ fila: f, columna: c, tipo: mapa[`${f}-${c}`] || 'vacio' });
  return out;
};

const cargarVersiones = async () => {
  const { data } = await axios.get(`/api/organizador/teatros/${props.recinto.id}/layouts`);
  versiones.value = data.layouts;
};

const cargarLayout = async (id) => {
  const { data } = await axios.get(`/api/organizador/layouts/${id}`);
  layoutId.value = id;
  layout.value = data.layout;
  filas.value = data.layout.filas;
  columnas.value = data.layout.columnas;
  tipoEscenario.value = data.layout.tipo_escenario;
  celdas.value = construirCeldas(data.celdas, data.layout.filas, data.layout.columnas);
  asistente.value.tipo = data.layout.tipo_escenario;
  sucio.value = false;
};

const iniciar = async () => {
  cargando.value = true;
  error.value = '';
  try {
    await cargarVersiones();
    const inicial = props.layoutInicialId
      || versiones.value.find((v) => v.activo)?.id
      || versiones.value[versiones.value.length - 1]?.id;
    if (inicial) await cargarLayout(inicial);
  } catch (e) {
    error.value = mensaje(e, 'No se pudo cargar el plano del recinto.');
  } finally {
    cargando.value = false;
  }
};

const confirmarDescarte = () => !sucio.value || confirm('Tienes cambios sin guardar en el plano. ¿Descartarlos?');

const seleccionarVersion = async (id) => {
  if (id === layoutId.value || !confirmarDescarte()) return;
  error.value = ''; aviso.value = '';
  try { await cargarLayout(id); } catch (e) { error.value = mensaje(e, 'No se pudo cargar esa versión.'); }
};

// ───────── Edición ─────────
const pintar = (i) => {
  if (!editable.value) return;
  const c = celdas.value[i];
  if (c && c.tipo !== pincel.value) { c.tipo = pincel.value; sucio.value = true; }
};

const redimensionar = () => {
  filas.value = Math.min(40, Math.max(1, Number(filas.value) || 1));
  columnas.value = Math.min(40, Math.max(1, Number(columnas.value) || 1));
  const previas = {};
  celdas.value.forEach((c) => { previas[`${c.fila}-${c.columna}`] = c.tipo; });
  const out = [];
  for (let f = 0; f < filas.value; f++) for (let c = 0; c < columnas.value; c++) out.push({ fila: f, columna: c, tipo: previas[`${f}-${c}`] || 'vacio' });
  celdas.value = out;
  sucio.value = true;
};

const parametrosAsistente = () => ({
  tipo_escenario: asistente.value.tipo,
  filas: Number(asistente.value.filas),
  asientos_por_fila: Number(asistente.value.porFila),
  pasillos_slots: asistente.value.pasillos.split(',').map((n) => parseInt(n.trim(), 10)).filter((n) => !isNaN(n) && n > 0),
});

const regenerarLienzo = async () => {
  if (!editable.value) return;
  if (sucio.value && !confirm('Se reemplazará el dibujo actual del lienzo. ¿Continuar?')) return;
  generando.value = true; error.value = ''; aviso.value = '';
  try {
    const { data } = await axios.post('/api/organizador/layouts/previsualizar', parametrosAsistente());
    filas.value = data.filas;
    columnas.value = data.columnas;
    tipoEscenario.value = data.tipo_escenario;
    celdas.value = construirCeldas(data.celdas, data.filas, data.columnas);
    sucio.value = true;
    aviso.value = 'Lienzo regenerado. Revísalo y pulsa «Guardar plano».';
  } catch (e) {
    error.value = mensaje(e, 'No se pudo generar el plano.');
  } finally {
    generando.value = false;
  }
};

const crearVersion = async (cuerpo, exito) => {
  if (!confirmarDescarte()) return;
  generando.value = true; error.value = ''; aviso.value = '';
  try {
    const { data } = await axios.post(`/api/organizador/teatros/${props.recinto.id}/layouts`, cuerpo);
    await cargarVersiones();
    await cargarLayout(data.layout.id);
    aviso.value = exito;
    emit('cambiado');
  } catch (e) {
    error.value = mensaje(e, 'No se pudo crear la versión.');
  } finally {
    generando.value = false;
  }
};

const clonar = () => crearVersion({ modo: 'clonar', layout_origen_id: layoutId.value }, 'Nueva versión creada en borrador a partir de la anterior.');
const nuevaVersionGenerada = () => crearVersion({ modo: 'generar', ...parametrosAsistente() }, 'Nueva versión generada en borrador.');

// ───────── Guardar / publicar ─────────
const cuerpoGuardado = () => ({
  filas: filas.value, columnas: columnas.value, tipo_escenario: tipoEscenario.value,
  celdas: celdas.value.map((c) => ({ fila: c.fila, columna: c.columna, tipo: c.tipo })),
});

const guardar = async () => {
  if (problemas.value.length) return false;
  guardando.value = true; error.value = ''; aviso.value = '';
  try {
    await axios.put(`/api/organizador/layouts/${layoutId.value}`, cuerpoGuardado());
    await cargarLayout(layoutId.value);
    await cargarVersiones();
    aviso.value = 'Plano guardado.';
    emit('cambiado');
    return true;
  } catch (e) {
    error.value = mensaje(e, 'No se pudo guardar el plano.');
    return false;
  } finally {
    guardando.value = false;
  }
};

const publicar = async () => {
  if (sucio.value && !(await guardar())) return;
  guardando.value = true; error.value = ''; aviso.value = '';
  try {
    await axios.post(`/api/organizador/layouts/${layoutId.value}/publicar`);
    await cargarLayout(layoutId.value);
    await cargarVersiones();
    aviso.value = 'Versión publicada: ahora es el plano activo del recinto.';
    emit('cambiado');
  } catch (e) {
    error.value = mensaje(e, 'No se pudo publicar la versión.');
  } finally {
    guardando.value = false;
  }
};

const cerrar = () => { if (confirmarDescarte()) emit('cerrar'); };

// ───────── Presentación y validación (espejo de LayoutRecintoService) ─────────
const codigos = computed(() => {
  const m = {};
  let letra = 0;
  for (let f = 0; f < filas.value; f++) {
    let n = 1;
    let rotulo = null;
    for (let c = 0; c < columnas.value; c++) {
      const celda = celdas.value[f * columnas.value + c];
      if (celda?.tipo === 'asiento') {
        if (rotulo === null) rotulo = letras[letra++] ?? '?';
        m[`${f}-${c}`] = `${rotulo}${n++}`;
      }
    }
  }
  return m;
});

const estiloCelda = () => ({});
const textoCelda = (c) => c.tipo === 'asiento' ? (codigos.value[`${c.fila}-${c.columna}`] || '') : c.tipo === 'escenario' ? 'ESC' : c.tipo === 'pasillo' ? '·' : '';
const tituloCelda = (c) => `Fila ${c.fila + 1}, columna ${c.columna + 1}: ${c.tipo}`;
const clasesCelda = (c) => ({
  asiento: 'bg-indigo-500 text-white',
  escenario: 'bg-amber-500 text-gray-950',
  pasillo: 'bg-gray-100 border border-dashed border-gray-300 text-gray-400',
  vacio: 'bg-white border border-gray-200',
}[c.tipo]);

const totalAsientos = computed(() => celdas.value.filter((c) => c.tipo === 'asiento').length);
const excedeAforo = computed(() => totalAsientos.value > Number(props.recinto.capacidad_total || 0));
const problemas = computed(() => {
  const l = [];
  if (!celdas.value.some((c) => c.tipo === 'escenario')) l.push('Pinta al menos una celda de escenario.');
  if (totalAsientos.value < 1) l.push('Pinta al menos un asiento.');
  if (excedeAforo.value) l.push(`Los ${totalAsientos.value} asientos superan el aforo máximo del recinto (${props.recinto.capacidad_total}).`);
  if (Object.keys(codigos.value).length && Object.values(codigos.value).some((v) => v.endsWith('?') || v.startsWith('?'))) l.push('Hay más de 26 filas con asientos (límite A–Z).');
  return l;
});

onMounted(iniciar);
</script>
