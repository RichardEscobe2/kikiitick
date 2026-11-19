<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Trash2 } from 'lucide-vue-next';
import EventoPasos from '../../../Components/organizador/EventoPasos.vue';
import FormField from '../../../Components/ui/FormField.vue';
import MoneyText from '../../../Components/ui/MoneyText.vue';
import { useApi } from '../../../composables/useApi';

const route = useRoute();
const api = useApi();
const base = `/api/organizador/eventos/${route.params.id}`;

const NIVELES = [['0x', 'Cercanía máxima (0x)'], ['1x', '1x'], ['2x', '2x'], ['3x', '3x'], ['4x', 'Lejana (4x)']];
const cfg = ref(null);
const cargando = ref(true);
const error = ref('');
const aviso = ref('');
const trabajando = ref(false);
const nueva = reactive({ nombre: '', nivel_proximidad: '2x', color: '#4f46e5', precio_base: '', comision_unitaria: '' });
const errores = ref({});
const filasPorZona = reactive({}); // zona id -> [rótulos]

// Filas (A, B, C…) con su número de butacas, tomadas del plano que fijó el evento.
const filas = computed(() => {
  const m = new Map();
  for (const c of cfg.value?.celdas ?? []) if (c.tipo === 'asiento') m.set(c.rotulo_fila, (m.get(c.rotulo_fila) ?? 0) + 1);
  return [...m].map(([rotulo, butacas]) => ({ rotulo, butacas }));
});
const sinZona = computed(() => (cfg.value?.celdas ?? []).filter((c) => c.tipo === 'asiento' && !c.zona_evento_id).length);

const cargar = async () => {
  cfg.value = await api.get(`${base}/configuracion`, { silencioso: true });
  for (const z of cfg.value.zonas) {
    filasPorZona[z.id] = [...new Set(cfg.value.celdas.filter((c) => c.tipo === 'asiento' && c.zona_evento_id === z.id).map((c) => c.rotulo_fila))];
  }
};
const accion = async (fn) => {
  error.value = '';
  aviso.value = '';
  errores.value = {};
  trabajando.value = true;
  try { await fn(); await cargar(); } catch (e) { error.value = e.message; errores.value = e.errores ?? {}; } finally { trabajando.value = false; }
};

const crearZona = () => accion(async () => {
  if (!nueva.nombre.trim() || !(Number(nueva.precio_base) > 0)) throw Object.assign(new Error('Indica el nombre y una tarifa mayor a 0.'), {});
  await api.post(`${base}/zonas`, {
    nombre: nueva.nombre.trim(), nivel_proximidad: nueva.nivel_proximidad, color: nueva.color, precio_base: Number(nueva.precio_base),
    comision_unitaria: nueva.comision_unitaria === '' ? undefined : Number(nueva.comision_unitaria),
  }, { silencioso: true });
  Object.assign(nueva, { nombre: '', precio_base: '', comision_unitaria: '' });
  aviso.value = 'Zona creada.';
});
const quitarZona = (z) => accion(() => api.del(`/api/organizador/zonas-evento/${z.id}`, { silencioso: true }));
const alternarFila = (zonaId, rotulo) => {
  const a = filasPorZona[zonaId];
  const marcar = !a.includes(rotulo);
  filasPorZona[zonaId] = marcar ? [...a, rotulo] : a.filter((x) => x !== rotulo);
  // Una fila pertenece a una sola zona: al marcarla aquí se libera de las demás.
  if (marcar) for (const z of cfg.value.zonas) if (z.id !== zonaId) filasPorZona[z.id] = filasPorZona[z.id].filter((x) => x !== rotulo);
};
const guardarAsignacion = () => accion(async () => {
  await api.put(`${base}/zonas/asignacion`, { asignaciones: cfg.value.zonas.map((z) => ({ zona_evento_id: z.id, filas: filasPorZona[z.id] })) }, { silencioso: true });
  aviso.value = 'Asignación guardada.';
});

onMounted(async () => {
  try { await cargar(); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
});
</script>

<template>
  <div class="mx-auto w-full max-w-4xl space-y-5">
    <header><h1 class="text-2xl font-black text-ink">Zonas y tarifas</h1><p v-if="cfg" class="text-sm text-ink-muted">{{ cfg.evento.titulo }}</p></header>
    <EventoPasos actual="zonas" />

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>
    <p v-if="aviso" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ aviso }}</p>
    <p v-if="cargando" role="status" class="py-10 text-center text-sm text-ink-muted">Cargando configuración…</p>

    <template v-else-if="cfg">
      <form class="card grid gap-4 p-6 sm:grid-cols-6" novalidate aria-label="Nueva zona" @submit.prevent="crearZona">
        <h2 class="text-sm font-bold text-ink sm:col-span-6">Nueva zona</h2>
        <FormField v-slot="{ id }" label="Nombre" requerido class="sm:col-span-2" :error="errores.nombre?.[0]"><input :id="id" v-model="nueva.nombre" class="field" maxlength="100" /></FormField>
        <FormField v-slot="{ id }" label="Cercanía" class="sm:col-span-2"><select :id="id" v-model="nueva.nivel_proximidad" class="field"><option v-for="[v, l] in NIVELES" :key="v" :value="v">{{ l }}</option></select></FormField>
        <FormField v-slot="{ id }" label="Color" class="sm:col-span-2"><input :id="id" v-model="nueva.color" type="color" class="field h-10 p-1" /></FormField>
        <FormField v-slot="{ id }" label="Tarifa por boleto (MXN)" requerido class="sm:col-span-3" :error="errores.precio_base?.[0]"><input :id="id" v-model="nueva.precio_base" type="number" min="0" step="0.01" class="field" /></FormField>
        <FormField v-slot="{ id }" label="Cargo por servicio (MXN)" ayuda="Opcional." class="sm:col-span-3"><input :id="id" v-model="nueva.comision_unitaria" type="number" min="0" step="0.01" class="field" /></FormField>
        <div class="sm:col-span-6"><button type="submit" data-testid="crear-zona" class="btn-primary px-4 py-2 text-sm" :disabled="trabajando">Agregar zona</button></div>
      </form>

      <section class="card space-y-4 p-6" aria-labelledby="t-asig">
        <h2 id="t-asig" class="text-sm font-bold text-ink">Asignar filas a zonas</h2>
        <p v-if="!cfg.zonas.length" class="text-sm text-ink-muted">Crea al menos una zona para asignar filas.</p>
        <div v-for="z in cfg.zonas" :key="z.id" data-testid="zona" class="rounded-xl border border-line p-4">
          <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <p class="flex items-center gap-2 text-sm font-semibold text-ink"><span class="size-3 rounded-full" :style="{ background: z.color }" aria-hidden="true" /> {{ z.nombre }} · <MoneyText :valor="z.precio_base" /> · {{ z.asientos }} butacas</p>
            <button type="button" class="btn-ghost px-2 py-1 text-xs" :aria-label="`Eliminar zona ${z.nombre}`" :disabled="trabajando" @click="quitarZona(z)"><Trash2 class="size-4" aria-hidden="true" /></button>
          </div>
          <div class="flex flex-wrap gap-2" role="group" :aria-label="`Filas de ${z.nombre}`">
            <label v-for="fila in filas" :key="fila.rotulo" class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-semibold" :class="filasPorZona[z.id]?.includes(fila.rotulo) ? 'border-brand bg-brand-soft text-brand-text' : 'border-line text-ink-muted'">
              <input type="checkbox" class="sr-only" :checked="filasPorZona[z.id]?.includes(fila.rotulo)" @change="alternarFila(z.id, fila.rotulo)" /> Fila {{ fila.rotulo }} ({{ fila.butacas }})
            </label>
          </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
          <p data-testid="sin-zona" class="text-sm text-ink-muted">{{ sinZona }} butacas sin zona</p>
          <button type="button" data-testid="guardar-asignacion" class="btn-ghost px-4 py-2 text-sm" :disabled="trabajando || !cfg.zonas.length" @click="guardarAsignacion">Guardar asignación</button>
        </div>
      </section>

      <div class="flex justify-between">
        <router-link :to="{ name: 'EventoEditar', params: { id: route.params.id } }" class="btn-ghost px-4 py-2 text-sm">Volver a datos</router-link>
        <router-link :to="{ name: 'EventoPublicacion', params: { id: route.params.id } }" class="btn-primary px-6 py-2 text-sm">Continuar a publicación</router-link>
      </div>
    </template>
  </div>
</template>
