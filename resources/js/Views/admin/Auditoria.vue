<script setup>
import { ZONA } from '../../utils/zona';
import { computed, onMounted, reactive, ref } from 'vue';
import { Download, Info, OctagonAlert, TriangleAlert } from 'lucide-vue-next';
import DataTable from '../../Components/ui/DataTable.vue';
import ModalBase from '../../Components/ui/ModalBase.vue';
import BarraFiltros from '../../Components/movil/BarraFiltros.vue';
import FilaCompacta from '../../Components/movil/FilaCompacta.vue';
import { useEsMovil } from '../../composables/useDispositivo';
import { coincide } from '../../utils/busqueda';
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
const fecha = (iso) => new Date(iso).toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'short', timeStyle: 'medium' });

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

// Móvil: nivel y categoría en píldoras (servidor), usuario y fechas en la hoja «Filtros» y texto sobre la página cargada.
const esMovil = useEsMovil();
const texto = ref('');
const detalle = ref(null);
const grupos = computed(() => [
  { id: 'nivel', etiqueta: 'Nivel', opciones: [{ valor: '', etiqueta: 'Todos' }, { valor: 'INFO', etiqueta: 'Información' }, { valor: 'WARN', etiqueta: 'Avisos' }, { valor: 'CRIT', etiqueta: 'Críticos' }] },
  { id: 'categoria', etiqueta: 'Categoría', opciones: [{ valor: '', etiqueta: 'Todas' }, ...categorias.value.map((c) => ({ valor: c.valor, etiqueta: c.etiqueta }))] },
]);
const extras = computed(() => [f.usuario_id, f.desde, f.hasta].filter((v) => v !== '').length);
const visibles = computed(() => (esMovil.value ? eventos.value.filter((e) => coincide(texto.value, e.accion, e.categoria_etiqueta, e.usuario?.correo, e.ip)) : eventos.value));
const NIVEL = { INFO: { icono: Info, tono: 'brand' }, WARN: { icono: TriangleAlert, tono: 'warn' }, CRIT: { icono: OctagonAlert, tono: 'danger' } };
const elegirChip = (campo, valor) => { f[campo] = valor; filtrar(); };
const limpiarFiltros = () => { texto.value = ''; Object.assign(f, { categoria: '', nivel: '', usuario_id: '', desde: '', hasta: '' }); filtrar(); };

onMounted(async () => {
  try { categorias.value = (await api.get('/api/catalogos', { silencioso: true })).categorias_auditoria ?? []; } catch { /* el filtro queda vacío */ }
  cargar();
});
</script>

<template>
  <div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="titulo-pagina text-2xl font-black text-ink">Bitácora de auditoría</h1>
        <p class="titulo-pagina text-sm text-ink-muted">Acciones sensibles registradas por la plataforma.</p>
      </div>
      <a :href="urlCsv" download data-testid="csv" class="btn-ghost px-4 py-2 text-sm"><Download class="size-4" aria-hidden="true" /> Descargar CSV</a>
    </header>

    <BarraFiltros v-if="esMovil" v-model:busqueda="texto" etiqueta="Buscar en esta página" :grupos="grupos" :valores="f" :extra="extras" :total="cargando ? null : (meta?.total ?? visibles.length)" :unidad="['evento', 'eventos']" @cambiar="elegirChip" @limpiar="limpiarFiltros">
      <div class="grid grid-cols-2 gap-3">
        <div class="col-span-2"><label for="m-usr" class="mb-1 block text-xs font-bold uppercase text-ink-muted">ID de usuario</label><input id="m-usr" v-model="f.usuario_id" type="number" inputmode="numeric" min="1" class="field" @change="filtrar" /></div>
        <div class="min-w-0"><label for="m-des" class="mb-1 block text-xs font-bold uppercase text-ink-muted">Desde</label><input id="m-des" v-model="f.desde" type="date" class="field min-w-0" @change="filtrar" /></div>
        <div class="min-w-0"><label for="m-has" class="mb-1 block text-xs font-bold uppercase text-ink-muted">Hasta</label><input id="m-has" v-model="f.hasta" type="date" class="field min-w-0" @change="filtrar" /></div>
      </div>
    </BarraFiltros>

    <form v-else class="card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6" role="search" @submit.prevent="filtrar">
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

    <DataTable titulo="Eventos de auditoría" :columnas="COLUMNAS" :filas="visibles" :cargando="cargando" :meta="meta" vacio-titulo="No hay eventos con esos filtros" @pagina="(p) => { pagina = p; cargar(); }">
      <template #fila-movil="{ fila }">
        <FilaCompacta :titulo="fila.accion" :subtitulo="`${fila.usuario?.correo ?? 'Sistema'} · ${fecha(fila.ocurrido_en)}`" :icono="(NIVEL[fila.nivel] ?? NIVEL.INFO).icono" :tono="(NIVEL[fila.nivel] ?? NIVEL.INFO).tono" pulsable @abrir="detalle = fila">
          <template #insignias><span class="badge-neutral">{{ fila.categoria_etiqueta }}</span></template>
        </FilaCompacta>
      </template>
      <template #vacio-acciones><button type="button" class="btn-primary min-h-11 px-5 text-sm" @click="limpiarFiltros">Limpiar filtros</button></template>
      <template #celda-ocurrido_en="{ valor }"><span class="whitespace-nowrap tabular">{{ fecha(valor) }}</span></template>
      <template #celda-nivel="{ valor }"><span :class="TONO[valor]">{{ { INFO: 'Info', WARN: 'Aviso', CRIT: 'Crítico' }[valor] ?? valor }}</span></template>
      <template #celda-usuario="{ fila }">{{ fila.usuario?.correo ?? '—' }}</template>
    </DataTable>

    <ModalBase v-if="esMovil" :model-value="!!detalle" titulo="Detalle del evento" tamano="sm" @update:model-value="(v) => { if (!v) detalle = null; }">
      <div v-if="detalle" class="space-y-3">
        <p class="text-base font-bold text-ink">{{ detalle.accion }}</p>
        <p class="flex flex-wrap gap-1.5"><span :class="TONO[detalle.nivel]">{{ { INFO: 'Info', WARN: 'Aviso', CRIT: 'Crítico' }[detalle.nivel] ?? detalle.nivel }}</span><span class="badge-neutral">{{ detalle.categoria_etiqueta }}</span></p>
        <ul class="space-y-1 text-sm text-ink-muted">
          <li>{{ fecha(detalle.ocurrido_en) }}</li>
          <li class="break-all">{{ detalle.usuario?.correo ?? 'Sin usuario' }}</li>
          <li v-if="detalle.ip">IP {{ detalle.ip }}</li>
        </ul>
      </div>
    </ModalBase>
  </div>
</template>
