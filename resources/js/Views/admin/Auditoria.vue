<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { Download } from 'lucide-vue-next';
import DataTable from '../../Components/ui/DataTable.vue';
import { useApi } from '../../composables/useApi';

const api = useApi();
const COLUMNAS = [
  { key: 'ocurrido_en', label: 'Fecha' },
  { key: 'nivel', label: 'Nivel' },
  { key: 'categoria_etiqueta', label: 'Categoría' },
  { key: 'accion', label: 'Acción' },
  { key: 'usuario', label: 'Usuario' },
  { key: 'ip', label: 'IP' },
];
const TONO = { INFO: 'badge-info', WARN: 'badge-warn', CRIT: 'badge-danger' };

const categorias = ref([]);
const eventos = ref([]);
const meta = ref(null);
const cargando = ref(true);
const error = ref('');
const f = reactive({ categoria: '', nivel: '', usuario_id: '', desde: '', hasta: '' });
const pagina = ref(1);

const params = () => Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''));
// La descarga es un enlace del navegador a la ruta real (la cookie de sesión viaja sola): mismos filtros que la tabla.
const urlCsv = computed(() => `/api/admin/auditoria/export?${new URLSearchParams(params()).toString()}`);
const rangoInvalido = computed(() => f.desde && f.hasta && f.hasta < f.desde);
const fecha = (iso) => new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'medium' });

const cargar = async () => {
  if (rangoInvalido.value) { error.value = 'La fecha final no puede ser anterior a la inicial.'; return; }
  cargando.value = true;
  error.value = '';
  try {
    const r = await api.get('/api/admin/auditoria', { params: { ...params(), page: pagina.value }, silencioso: true });
    eventos.value = r.data;
    meta.value = r.meta;
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
};
const filtrar = () => { pagina.value = 1; cargar(); };

onMounted(async () => {
  try { categorias.value = (await api.get('/api/catalogos', { silencioso: true })).categorias_auditoria ?? []; } catch { /* el filtro queda vacío */ }
  cargar();
});
</script>

<template>
  <div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-2xl font-black text-ink">Bitácora de auditoría</h1>
        <p class="text-sm text-ink-muted">Acciones sensibles registradas por la plataforma.</p>
      </div>
      <a :href="urlCsv" download data-testid="csv" class="btn-ghost px-4 py-2 text-sm"><Download class="size-4" aria-hidden="true" /> Descargar CSV</a>
    </header>

    <form class="card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6" role="search" @submit.prevent="filtrar">
      <div><label for="a-cat" class="mb-1 block text-xs font-semibold text-ink">Categoría</label>
        <select id="a-cat" v-model="f.categoria" class="field"><option value="">Todas</option><option v-for="c in categorias" :key="c.valor" :value="c.valor">{{ c.etiqueta }}</option></select></div>
      <div><label for="a-niv" class="mb-1 block text-xs font-semibold text-ink">Nivel</label>
        <select id="a-niv" v-model="f.nivel" class="field"><option value="">Todos</option><option value="INFO">Información</option><option value="WARN">Aviso</option><option value="CRIT">Crítico</option></select></div>
      <div><label for="a-usr" class="mb-1 block text-xs font-semibold text-ink">ID de usuario</label><input id="a-usr" v-model="f.usuario_id" type="number" min="1" class="field" /></div>
      <div><label for="a-des" class="mb-1 block text-xs font-semibold text-ink">Desde</label><input id="a-des" v-model="f.desde" type="date" class="field" /></div>
      <div><label for="a-has" class="mb-1 block text-xs font-semibold text-ink">Hasta</label><input id="a-has" v-model="f.hasta" type="date" class="field" /></div>
      <div class="flex items-end"><button type="submit" class="btn-primary w-full px-4 py-2 text-sm">Filtrar</button></div>
    </form>

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <DataTable titulo="Eventos de auditoría" :columnas="COLUMNAS" :filas="eventos" :cargando="cargando" :meta="meta" vacio-titulo="No hay eventos con esos filtros" @pagina="(p) => { pagina = p; cargar(); }">
      <template #celda-ocurrido_en="{ valor }"><span class="whitespace-nowrap tabular">{{ fecha(valor) }}</span></template>
      <template #celda-nivel="{ valor }"><span :class="TONO[valor]">{{ { INFO: 'Info', WARN: 'Aviso', CRIT: 'Crítico' }[valor] ?? valor }}</span></template>
      <template #celda-usuario="{ fila }">{{ fila.usuario?.correo ?? '—' }}</template>
    </DataTable>
  </div>
</template>
