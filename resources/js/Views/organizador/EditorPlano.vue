<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Copy, Lock, Save, Send } from 'lucide-vue-next';
import PlanoCanvas from '../../Components/PlanoCanvas.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useApi } from '../../composables/useApi';
import { contarCeldas } from '../../utils/plano';

const route = useRoute();
const api = useApi();
const base = `/api/organizador/teatros/${route.params.id}/layouts`;

const HERRAMIENTAS = [['asiento', 'Asiento'], ['pasillo', 'Pasillo'], ['escenario', 'Escenario'], ['vacio', 'Vacío']];

const versiones = ref([]);
const seleccionada = ref(null);
const layout = ref(null);
const celdas = ref([]);
const herramienta = ref('asiento');
const sucio = ref(false);
const cargando = ref(true);
const trabajando = ref(false);
const error = ref('');
const aviso = ref('');

// Bloqueo automático: un plano con eventos o ya archivado no se edita; se clona a una versión nueva.
const editable = computed(() => !!layout.value?.editable);
const motivoBloqueo = computed(() => (layout.value?.estado === 'archivado' ? 'Esta versión está archivada.' : 'Este plano tiene eventos activos y está congelado.'));
const totales = computed(() => contarCeldas(celdas.value));

const cargarVersion = async (id) => {
  const r = await api.get(`/api/organizador/layouts/${id}`, { silencioso: true });
  layout.value = r.layout;
  celdas.value = r.celdas.map((c) => ({ fila: c.fila, columna: c.columna, tipo: c.tipo }));
  seleccionada.value = id;
  sucio.value = false;
};
const cargarLista = async (elegir) => {
  versiones.value = (await api.get(base, { silencioso: true })).layouts;
  const destino = elegir ?? (versiones.value.find((v) => v.activo) ?? versiones.value.at(-1))?.id;
  if (destino) await cargarVersion(destino);
};
const accion = async (fn) => {
  error.value = '';
  aviso.value = '';
  trabajando.value = true;
  try { await fn(); } catch (e) { error.value = e.errores?.celdas?.[0] ?? e.message; } finally { trabajando.value = false; }
};

const pintar = (i) => { if (editable.value) { celdas.value[i].tipo = herramienta.value; sucio.value = true; } };
const guardar = () => accion(async () => {
  const r = await api.put(`/api/organizador/layouts/${layout.value.id}`, { filas: layout.value.filas, columnas: layout.value.columnas, tipo_escenario: layout.value.tipo_escenario, celdas: celdas.value }, { silencioso: true });
  aviso.value = r.message;
  sucio.value = false;
  await cargarLista(layout.value.id);
});
const publicar = () => accion(async () => {
  const r = await api.post(`/api/organizador/layouts/${layout.value.id}/publicar`, {}, { silencioso: true });
  aviso.value = r.message;
  await cargarLista(layout.value.id);
});
const clonar = () => accion(async () => {
  const r = await api.post(`/api/organizador/layouts/${layout.value.id}/clonar`, {}, { silencioso: true });
  aviso.value = r.message;
  await cargarLista(r.layout.id);
});
const cambiar = (e) => accion(() => cargarVersion(Number(e.target.value)));

onMounted(async () => {
  try { await cargarLista(); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
});
</script>

<template>
  <div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="titulo-pagina text-2xl font-black text-ink">Plano del recinto</h1>
        <p class="titulo-pagina text-sm text-ink-muted">Las versiones publicadas con eventos no se editan: se clonan.</p>
      </div>
      <div v-if="versiones.length">
        <label for="ver" class="mb-1 block text-xs font-semibold text-ink">Versión</label>
        <select id="ver" :value="seleccionada" class="field w-56" @change="cambiar">
          <option v-for="v in versiones" :key="v.id" :value="v.id">v{{ v.version }} · {{ v.estado }}{{ v.activo ? ' (activa)' : '' }}{{ v.eventos_count ? ` · ${v.eventos_count} evento(s)` : '' }}</option>
        </select>
      </div>
    </header>

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>
    <p v-if="aviso" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ aviso }}</p>
    <Esqueleto v-if="cargando" tipo="mapa" texto="Cargando plano…" class="py-10 text-center text-sm text-ink-muted" />
    <p v-else-if="!layout" class="card p-8 text-center text-sm text-ink-muted">Este recinto aún no tiene un plano.</p>

    <template v-else>
      <p v-if="!editable" data-testid="bloqueado" class="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"><Lock class="size-4 shrink-0" aria-hidden="true" /> {{ motivoBloqueo }} Clona la versión para hacer cambios.</p>

      <section class="card space-y-4 p-6">
        <div class="flex flex-wrap items-center gap-2">
          <StatusBadge dominio="layout" :valor="layout.estado" />
          <span class="text-xs text-ink-muted" data-testid="conteo">{{ totales.asiento }} asientos · {{ layout.filas }} filas × {{ layout.columnas }} columnas</span>
          <div v-if="editable" class="ml-auto flex flex-wrap gap-2" role="radiogroup" aria-label="Herramienta de dibujo">
            <button v-for="[id, et] in HERRAMIENTAS" :key="id" type="button" role="radio" :aria-checked="herramienta === id" :class="['rounded-lg border-2 px-3 py-1.5 text-xs font-bold', herramienta === id ? 'border-brand bg-brand-soft text-brand-text' : 'border-line text-ink-muted']" @click="herramienta = id">{{ et }}</button>
          </div>
        </div>
        <PlanoCanvas :celdas="celdas" :columnas="layout.columnas" :solo-lectura="!editable" etiqueta="Plano editable del recinto" @pintar="pintar" />
      </section>

      <div class="flex flex-wrap justify-end gap-3">
        <button type="button" data-testid="clonar" class="btn-ghost px-4 py-2 text-sm" :disabled="trabajando" @click="clonar"><Copy class="size-4" aria-hidden="true" /> Clonar versión</button>
        <button v-if="editable" type="button" data-testid="guardar" class="btn-primary px-4 py-2 text-sm" :disabled="trabajando || !sucio" @click="guardar"><Save class="size-4" aria-hidden="true" /> Guardar cambios</button>
        <button v-if="editable && layout.estado === 'borrador'" type="button" data-testid="publicar" class="btn-cta px-4 py-2 text-sm" :disabled="trabajando || sucio" @click="publicar"><Send class="size-4" aria-hidden="true" /> Publicar versión</button>
      </div>
    </template>
  </div>
</template>
