<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EventoPasos from '../../../Components/organizador/EventoPasos.vue';
import FormField from '../../../Components/ui/FormField.vue';
import { useApi } from '../../../composables/useApi';

const route = useRoute();
const router = useRouter();
const api = useApi();

const editando = computed(() => !!route.params.id);
const TOPE = 7; // R-06
const f = reactive({ teatro_id: '', titulo: '', subtitulo: '', duracion_minutos: '', clasificacion: '', descripcion: '', categoria: '', fecha_hora: '', apertura_puertas_minutos: 60, max_boletos_por_orden: TOPE, imagen_url: '' });
const teatros = ref([]);
const categorias = ref([]);
const clasificaciones = ref([]);
const errores = ref({});
const error = ref('');
const enviando = ref(false);
const estatusActual = ref('borrador');

// Solo recintos con plano publicado pueden recibir eventos.
const teatrosDisponibles = computed(() => teatros.value.filter((t) => t.layout_activo));
const aLocal = (iso) => (iso ? new Date(new Date(iso).getTime() - new Date(iso).getTimezoneOffset() * 60000).toISOString().slice(0, 16) : '');

const validar = () => {
  const e = {};
  if (!f.teatro_id) e.teatro_id = ['Elige el recinto.'];
  if (!f.titulo.trim()) e.titulo = ['Escribe el título.'];
  if (!f.categoria) e.categoria = ['Elige la categoría.'];
  if (!f.fecha_hora) e.fecha_hora = ['Indica fecha y hora.'];
  else if (!editando.value && new Date(f.fecha_hora) <= new Date()) e.fecha_hora = ['La fecha y hora del evento debe ser posterior a la fecha actual.'];
  const max = Number(f.max_boletos_por_orden);
  if (!Number.isInteger(max) || max < 1 || max > TOPE) e.max_boletos_por_orden = [`Entre 1 y ${TOPE} boletos por orden.`];
  const ap = Number(f.apertura_puertas_minutos);
  if (!Number.isInteger(ap) || ap < 0 || ap > 720) e.apertura_puertas_minutos = ['Entre 0 y 720 minutos.'];
  return e;
};

const guardar = async () => {
  error.value = '';
  errores.value = validar();
  if (Object.keys(errores.value).length) return;
  enviando.value = true;
  try {
    const cuerpo = {
      teatro_id: Number(f.teatro_id), titulo: f.titulo.trim(), subtitulo: f.subtitulo.trim() || null, duracion_minutos: f.duracion_minutos === '' ? null : Number(f.duracion_minutos), clasificacion: f.clasificacion || null, descripcion: f.descripcion.trim() || null, categoria: f.categoria,
      fecha_hora: f.fecha_hora, apertura_puertas_minutos: Number(f.apertura_puertas_minutos), max_boletos_por_orden: Number(f.max_boletos_por_orden),
      imagen_url: f.imagen_url.trim() || null,
    };
    const r = editando.value
      ? await api.put(`/api/organizador/eventos/${route.params.id}`, { ...cuerpo, estatus: estatusActual.value }, { silencioso: true })
      : await api.post('/api/organizador/eventos', cuerpo, { silencioso: true });
    router.push({ name: 'EventoZonas', params: { id: r.evento.id } });
  } catch (e) {
    error.value = e.message;
    errores.value = e.errores ?? {};
  } finally {
    enviando.value = false;
  }
};

onMounted(async () => {
  const [t, c, e] = await Promise.allSettled([
    api.get('/api/organizador/teatros', { silencioso: true }),
    api.get('/api/catalogos', { silencioso: true }),
    editando.value ? api.get('/api/organizador/eventos', { silencioso: true }) : Promise.resolve([]),
  ]);
  teatros.value = t.status === 'fulfilled' ? t.value : [];
  categorias.value = c.status === 'fulfilled' ? c.value.categorias : [];
  clasificaciones.value = c.status === 'fulfilled' ? (c.value.clasificaciones ?? []) : [];
  if (c.status === 'fulfilled') TOPE_LIMITE.value = c.value.limites?.max_boletos_por_orden ?? TOPE;
  if (editando.value && e.status === 'fulfilled') {
    const ev = e.value.find((x) => String(x.id) === String(route.params.id));
    if (ev) {
      Object.assign(f, { teatro_id: ev.teatro_id, titulo: ev.titulo, subtitulo: ev.subtitulo ?? '', duracion_minutos: ev.duracion_minutos ?? '', clasificacion: ev.clasificacion ?? '', descripcion: ev.descripcion ?? '', categoria: ev.categoria, fecha_hora: aLocal(ev.fecha_hora), apertura_puertas_minutos: ev.apertura_puertas_minutos ?? 60, max_boletos_por_orden: ev.max_boletos_por_orden ?? TOPE, imagen_url: ev.imagen_url ?? '' });
      estatusActual.value = ev.estatus;
    } else error.value = 'No encontramos ese evento.';
  }
});
const TOPE_LIMITE = ref(TOPE);
</script>

<template>
  <form class="mx-auto w-full max-w-3xl space-y-5" novalidate @submit.prevent="guardar">
    <header><h1 class="text-2xl font-black text-ink">{{ editando ? 'Editar evento' : 'Nuevo evento' }}</h1></header>
    <EventoPasos actual="datos" />

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <section class="card grid gap-4 p-6 sm:grid-cols-2">
      <FormField v-slot="{ id, describedby, invalid }" label="Recinto" requerido :error="errores.teatro_id?.[0]" :ayuda="!teatrosDisponibles.length ? 'Necesitas un recinto con plano publicado.' : ''" class="sm:col-span-2">
        <select :id="id" v-model="f.teatro_id" class="field" :disabled="editando" :aria-invalid="invalid" :aria-describedby="describedby">
          <option value="">Elige un recinto</option>
          <option v-for="t in teatrosDisponibles" :key="t.id" :value="t.id">{{ t.nombre }}</option>
        </select>
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Título" requerido :error="errores.titulo?.[0]" class="sm:col-span-2">
        <input :id="id" v-model="f.titulo" class="field" maxlength="255" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Subtítulo" ayuda="Opcional. Una línea corta bajo el título (máx. 160 caracteres)." :error="errores.subtitulo?.[0]" class="sm:col-span-2">
        <input :id="id" v-model="f.subtitulo" class="field" maxlength="160" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Categoría" requerido :error="errores.categoria?.[0]">
        <select :id="id" v-model="f.categoria" class="field" :aria-invalid="invalid" :aria-describedby="describedby">
          <option value="">Elige una</option>
          <option v-for="c in categorias" :key="c.valor" :value="c.valor">{{ c.etiqueta }}</option>
        </select>
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Fecha y hora" requerido :error="errores.fecha_hora?.[0]">
        <input :id="id" v-model="f.fecha_hora" type="datetime-local" class="field" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Apertura de puertas (min antes)" :error="errores.apertura_puertas_minutos?.[0]">
        <input :id="id" v-model="f.apertura_puertas_minutos" type="number" min="0" max="720" class="field" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Duración (minutos)" ayuda="Opcional." :error="errores.duracion_minutos?.[0]">
        <input :id="id" v-model="f.duracion_minutos" type="number" min="1" max="1440" class="field" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Clasificación" ayuda="Opcional." :error="errores.clasificacion?.[0]">
        <select :id="id" v-model="f.clasificacion" class="field" :aria-invalid="invalid" :aria-describedby="describedby">
          <option value="">Sin clasificar</option>
          <option v-for="c in clasificaciones" :key="c" :value="c">{{ c }}</option>
        </select>
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Máximo de boletos por orden" :ayuda="`Hasta ${TOPE_LIMITE}.`" :error="errores.max_boletos_por_orden?.[0]">
        <input :id="id" v-model="f.max_boletos_por_orden" type="number" min="1" :max="TOPE_LIMITE" class="field" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby }" label="Descripción" ayuda="Opcional." class="sm:col-span-2">
        <textarea :id="id" v-model="f.descripcion" class="field min-h-24" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby }" label="URL de la imagen" ayuda="Opcional. Si la dejas vacía se usa una ilustración por defecto." class="sm:col-span-2">
        <input :id="id" v-model="f.imagen_url" type="url" class="field" maxlength="500" :aria-describedby="describedby" />
      </FormField>
    </section>

    <div class="flex justify-between">
      <router-link :to="{ name: 'OrganizadorEventos' }" class="btn-ghost px-4 py-2 text-sm">Cancelar</router-link>
      <button type="submit" data-testid="siguiente" class="btn-primary px-6 py-2 text-sm" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Guardar y configurar zonas' }}</button>
    </div>
  </form>
</template>
