<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/40 backdrop-blur-sm" role="dialog" aria-modal="true" aria-label="Asistente del evento">
    <div class="bg-white rounded-2xl w-full max-w-6xl max-h-[94vh] flex flex-col shadow-xl border border-gray-100">
      <!-- Encabezado + pasos -->
      <div class="p-5 border-b border-gray-100">
        <div class="flex items-start justify-between gap-4">
          <div class="min-w-0">
            <h3 class="text-lg font-bold text-gray-900 truncate">🎟️ {{ tituloEvento || 'Nuevo evento' }}</h3>
            <p class="text-xs text-gray-500">Datos del evento → zonas y tarifas sobre el plano → publicación.</p>
          </div>
          <button type="button" @click="cerrar" class="text-gray-400 hover:text-gray-600 font-bold" aria-label="Cerrar asistente">✕</button>
        </div>
        <ol class="mt-4 grid grid-cols-3 gap-2" aria-label="Pasos">
          <li v-for="p in pasos" :key="p.n">
            <button type="button" @click="irAPaso(p.n)" :disabled="p.n > 1 && !eventoId" :aria-current="paso === p.n ? 'step' : undefined"
              :class="['w-full text-left px-3 py-2 rounded-xl border-2 text-xs transition-all disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer',
                paso === p.n ? 'border-indigo-600 bg-indigo-50' : 'border-gray-200 hover:bg-gray-50']">
              <span class="font-black text-indigo-600">{{ p.n }}</span>
              <span class="font-bold text-gray-900 ml-1">{{ p.titulo }}</span>
              <span class="block text-[10px] text-gray-500">{{ p.texto }}</span>
            </button>
          </li>
        </ol>
      </div>

      <div class="flex-1 overflow-y-auto p-5">
        <p v-if="error" role="alert" class="mb-4 p-3 bg-rose-50 border border-rose-200 text-rose-700 rounded-xl text-sm">{{ error }}</p>

        <!-- Paso 1: datos -->
        <form v-if="paso === 1" @submit.prevent="guardarDatos" class="max-w-2xl mx-auto space-y-4" id="form-evento">
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1" for="ev-recinto">Recinto *</label>
            <select id="ev-recinto" v-model="form.teatro_id" required :disabled="!!eventoId" class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm disabled:bg-gray-50">
              <option value="" disabled>Selecciona un recinto…</option>
              <option v-for="r in recintos" :key="r.id" :value="r.id">{{ r.nombre }} · {{ r.butacas }} butacas (aforo {{ r.capacidad_total }})</option>
            </select>
            <p class="text-[11px] text-gray-400 mt-1">
              {{ eventoId ? 'El recinto y su plano quedan fijados al crear el evento.' : 'El evento hereda el plano activo del recinto y lo fija: editar el recinto después no lo altera.' }}
            </p>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1" for="ev-titulo">Título *</label>
            <input id="ev-titulo" v-model="form.titulo" type="text" required maxlength="255" placeholder="Ej. Concierto Sinfónico 2026" class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm" />
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-medium text-gray-700 mb-1" for="ev-cat">Categoría *</label>
              <select id="ev-cat" v-model="form.categoria" required class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm">
                <option v-for="c in categorias" :key="c.v" :value="c.v">{{ c.t }}</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-700 mb-1" for="ev-fecha">Fecha y hora *</label>
              <input id="ev-fecha" v-model="form.fecha_hora" type="datetime-local" required class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1" for="ev-img">Imagen / banner</label>
            <input id="ev-img" type="file" accept="image/*" @change="alElegirImagen"
              class="block w-full text-xs text-gray-500 border border-gray-300 rounded-xl cursor-pointer bg-gray-50 p-2 file:mr-4 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700" />
            <div v-if="imagenPreview" class="mt-2 rounded-xl overflow-hidden border border-gray-200 h-32"><img :src="imagenPreview" class="w-full h-full object-cover" alt="Vista previa" /></div>
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1" for="ev-desc">Descripción</label>
            <textarea id="ev-desc" v-model="form.descripcion" rows="3" placeholder="Detalles sobre el evento…" class="w-full px-3.5 py-2 border border-gray-300 rounded-xl text-sm"></textarea>
          </div>
        </form>

        <!-- Paso 2: zonas y tarifas -->
        <ConfiguradorZonasEvento v-else-if="paso === 2 && eventoId" ref="configurador" :evento-id="eventoId" />

        <!-- Paso 3: publicación -->
        <div v-else-if="paso === 3 && eventoId" class="max-w-2xl mx-auto space-y-4">
          <p v-if="cargandoResumen" class="text-sm text-gray-500 text-center py-8">Revisando el evento…</p>
          <template v-else-if="resumen">
            <div v-if="estatus === 'activo'" class="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-sm text-emerald-800">
              ✅ <strong>Este evento ya está publicado</strong> y a la venta.
              <router-link :to="`/evento/${eventoId}`" class="underline font-semibold ml-1" @click="$emit('cerrar')">Ver página pública →</router-link>
            </div>

            <h4 class="text-sm font-bold text-gray-900">Lista de verificación</h4>
            <ul class="space-y-2" aria-label="Verificación de publicación">
              <li v-for="item in checklist" :key="item.texto" :class="['flex items-start gap-2 p-3 rounded-xl border text-sm', item.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-amber-50 border-amber-200 text-amber-900']">
                <span aria-hidden="true">{{ item.ok ? '✅' : '⏳' }}</span><span>{{ item.texto }}</span>
              </li>
            </ul>
            <p v-if="!resumen.publicacion.errores.length && estatus !== 'activo'" class="text-xs text-gray-500">
              Al publicar, el evento aparece en el catálogo y sus butacas salen a la venta con las tarifas configuradas.
            </p>
          </template>
        </div>
      </div>

      <!-- Pie -->
      <div class="flex flex-wrap items-center justify-between gap-2 p-4 border-t border-gray-100">
        <button type="button" @click="atras" :disabled="paso === 1" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-xl font-medium disabled:opacity-30 cursor-pointer">← Atrás</button>
        <div class="flex gap-2">
          <button type="button" @click="cerrar" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-xl font-medium cursor-pointer">Cerrar</button>
          <button v-if="paso === 1" type="submit" form="form-evento" :disabled="enviando"
            class="px-5 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl disabled:opacity-50 cursor-pointer">
            {{ enviando ? 'Guardando…' : (eventoId ? 'Guardar y continuar →' : 'Crear y continuar →') }}
          </button>
          <button v-else-if="paso === 2" type="button" @click="irAPaso(3)" class="px-5 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl cursor-pointer">Revisar y publicar →</button>
          <button v-else-if="paso === 3 && estatus !== 'activo'" type="button" @click="publicar" :disabled="publicando || !resumen || resumen.publicacion.errores.length > 0"
            class="px-5 py-2 text-sm bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-xl disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
            {{ publicando ? 'Publicando…' : '🚀 Publicar evento' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { axios } from '../../composables/useAuth';
import ConfiguradorZonasEvento from './ConfiguradorZonasEvento.vue';

const props = defineProps({
  evento: { type: Object, default: null },                 // null = evento nuevo
  recintos: { type: Array, required: true },
  pasoInicial: { type: Number, default: 1 },
});
const emit = defineEmits(['cerrar', 'cambiado', 'exito']);

const categorias = [
  { v: 'Concierto', t: 'Concierto' }, { v: 'Teatro', t: 'Teatro' }, { v: 'Conferencia', t: 'Conferencia' },
  { v: 'Deportes', t: 'Deportes' }, { v: 'StandUp', t: 'Stand Up' }, { v: 'Otro', t: 'Otro' },
];
const pasos = [
  { n: 1, titulo: 'Datos', texto: 'Recinto, fecha e imagen' },
  { n: 2, titulo: 'Zonas y tarifas', texto: 'Pinta zonas sobre el plano' },
  { n: 3, titulo: 'Publicar', texto: 'Verificación y salida a la venta' },
];

const paso = ref(props.pasoInicial);
const eventoId = ref(props.evento?.id ?? null);
const tituloEvento = ref(props.evento?.titulo ?? '');
const estatus = ref(props.evento?.estatus ?? 'borrador');
const enviando = ref(false);
const publicando = ref(false);
const error = ref('');
const huboCambios = ref(false);

const aLocal = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  const p = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
};

const form = ref({
  teatro_id: props.evento?.teatro_id ?? props.recintos[0]?.id ?? '',
  titulo: props.evento?.titulo ?? '',
  categoria: props.evento?.categoria ?? 'Concierto',
  fecha_hora: aLocal(props.evento?.fecha_hora),
  descripcion: props.evento?.descripcion ?? '',
  imagen_url: props.evento?.imagen_url ?? '',
});
const archivoImagen = ref(null);
const imagenPreview = ref(props.evento?.imagen_url ?? null);

const alElegirImagen = (e) => {
  const f = e.target.files[0];
  if (f) { archivoImagen.value = f; imagenPreview.value = URL.createObjectURL(f); }
};

const mensaje = (e, defecto) => {
  const d = e.response?.data;
  if (!d) return 'Error de conexión con el servidor.';
  return d.errors ? Object.values(d.errors).flat()[0] : (d.message || defecto);
};

// ───────── Paso 1 ─────────
const guardarDatos = async () => {
  enviando.value = true; error.value = '';
  const fd = new FormData();
  fd.append('teatro_id', form.value.teatro_id);
  fd.append('titulo', form.value.titulo);
  fd.append('categoria', form.value.categoria);
  fd.append('fecha_hora', form.value.fecha_hora);
  fd.append('descripcion', form.value.descripcion || '');
  if (eventoId.value) { fd.append('_method', 'PUT'); fd.append('estatus', estatus.value); }
  if (archivoImagen.value) fd.append('imagen', archivoImagen.value);
  else if (form.value.imagen_url) fd.append('imagen_url', form.value.imagen_url);

  try {
    const url = eventoId.value ? `/api/organizador/eventos/${eventoId.value}` : '/api/organizador/eventos';
    const { data } = await axios.post(url, fd);
    eventoId.value = data.evento.id;
    tituloEvento.value = data.evento.titulo;
    estatus.value = data.evento.estatus;
    huboCambios.value = true;
    emit('cambiado');
    paso.value = 2;
  } catch (e) {
    error.value = mensaje(e, 'No se pudo guardar el evento.');
  } finally {
    enviando.value = false;
  }
};

// ───────── Paso 3 ─────────
const resumen = ref(null);
const cargandoResumen = ref(false);

const cargarResumen = async () => {
  cargandoResumen.value = true; error.value = '';
  try {
    const { data } = await axios.get(`/api/organizador/eventos/${eventoId.value}/configuracion`);
    resumen.value = data;
    estatus.value = data.evento.estatus;
  } catch (e) {
    error.value = mensaje(e, 'No se pudo revisar el evento.');
  } finally {
    cargandoResumen.value = false;
  }
};

const checklist = computed(() => {
  if (!resumen.value) return [];
  const d = resumen.value.publicacion.detalle;
  const zonas = resumen.value.zonas;
  return [
    { ok: !!resumen.value.layout, texto: resumen.value.layout ? `Plano fijado: versión ${resumen.value.layout.version} (${d.butacas} butacas)` : 'El evento no tiene plano asignado.' },
    { ok: zonas.length > 0, texto: zonas.length ? `${zonas.length} zona(s) creada(s): ${zonas.map((z) => `${z.nombre} $${z.precio_base}`).join(' · ')}` : 'Crea al menos una zona con tarifa.' },
    { ok: d.asientos_sin_zona === 0 && d.butacas > 0, texto: d.asientos_sin_zona === 0 ? 'Todas las butacas tienen zona asignada.' : `${d.asientos_sin_zona} butaca(s) sin zona asignada.` },
    { ok: d.zonas_sin_precio.length === 0, texto: d.zonas_sin_precio.length ? `Zonas sin tarifa mayor a 0: ${d.zonas_sin_precio.join(', ')}.` : 'Todas las zonas con butacas tienen tarifa mayor a 0.' },
  ];
});

const publicar = async () => {
  publicando.value = true; error.value = '';
  try {
    const { data } = await axios.post(`/api/organizador/eventos/${eventoId.value}/publicar`);
    estatus.value = data.evento.estatus;
    huboCambios.value = true;
    emit('cambiado');
    emit('exito', 'Evento publicado: ya está a la venta.');
    await cargarResumen();
  } catch (e) {
    error.value = mensaje(e, 'No se pudo publicar el evento.');
    await cargarResumen();
  } finally {
    publicando.value = false;
  }
};

// ───────── Navegación ─────────
const irAPaso = async (n) => {
  if (n > 1 && !eventoId.value) return;
  error.value = '';
  paso.value = n;
  if (n === 3) await cargarResumen();
};
const atras = () => { if (paso.value > 1) irAPaso(paso.value - 1); };
const cerrar = () => { if (huboCambios.value) emit('cambiado'); emit('cerrar'); };

onMounted(() => { if (paso.value === 3 && eventoId.value) cargarResumen(); });
</script>
