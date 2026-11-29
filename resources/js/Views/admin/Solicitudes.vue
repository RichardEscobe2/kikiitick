<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../Components/ui/DataTable.vue';
import SlaCountdown from '../../Components/ui/SlaCountdown.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import BarraFiltros from '../../Components/movil/BarraFiltros.vue';
import CambiosExpediente from '../../Components/admin/CambiosExpediente.vue';
import FilaCompacta from '../../Components/movil/FilaCompacta.vue';
import { useEsMovil } from '../../composables/useDispositivo';
import { coincide } from '../../utils/busqueda';
import { useApi } from '../../composables/useApi';

const router = useRouter();
const api = useApi();

const ESTATUS = [
  ['', 'Todas'], ['pendiente_cotizacion', 'En revisión'], ['cotizada', 'Cotizadas'], ['en_espera_pago', 'En espera de pago'], ['aprobada', 'Aprobadas'], ['rechazada', 'Rechazadas'],
];
const COLUMNAS = [
  { key: 'solicitante', label: 'Solicitante' },
  { key: 'razon_social', label: 'Razón social' },
  { key: 'tipo', label: 'Tipo' },
  { key: 'recintos', label: 'Recintos', align: 'right' },
  { key: 'estatus', label: 'Estatus' },
  { key: 'sla', label: 'Respuesta' },
];

const filtro = ref('');
const solicitudes = ref([]);
const cargando = ref(true);
const error = ref('');

const filas = computed(() => solicitudes.value.map((s) => ({
  ...s,
  solicitante: s.solicitante?.nombre ?? '—',
  tipo: s.tipo_solicitud === 'ampliacion_recintos' ? 'Ampliación' : 'Alta',
  recintos: s.recintos?.length ?? 0,
})));

const cargar = async () => {
  cargando.value = true;
  error.value = '';
  try {
    solicitudes.value = await api.get('/api/admin/solicitudes-organizador', { params: filtro.value ? { estatus: filtro.value } : {}, silencioso: true });
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
};
watch(filtro, cargar);

// Móvil: el estatus lo filtra el servidor; el texto, al instante sobre la bandeja cargada.
const esMovil = useEsMovil();
const texto = ref('');
const orden = ref('');
const grupos = [
  { id: 'estatus', etiqueta: 'Estado', opciones: ESTATUS.map(([valor, etiqueta]) => ({ valor, etiqueta })) },
  { id: 'orden', etiqueta: 'Ordenar por', opciones: [{ valor: '', etiqueta: 'Recientes' }, { valor: 'nombre', etiqueta: 'Razón social A–Z' }, { valor: 'recintos', etiqueta: 'Más recintos' }] },
];
const visibles = computed(() => {
  if (!esMovil.value) return filas.value;
  const lista = filas.value.filter((f) => coincide(texto.value, f.solicitante, f.razon_social, f.tipo));
  if (orden.value === 'nombre') return [...lista].sort((a, b) => String(a.razon_social).localeCompare(String(b.razon_social), 'es'));

  return orden.value === 'recintos' ? [...lista].sort((a, b) => b.recintos - a.recintos) : lista;
});
const elegirFiltro = (id, v) => { if (id === 'estatus') filtro.value = v; else orden.value = v; };
const limpiarFiltros = () => { texto.value = ''; filtro.value = ''; orden.value = ''; };
onMounted(cargar);
</script>

<template>
  <div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="titulo-pagina text-2xl font-black text-ink">Solicitudes de organizador</h1>
        <p class="titulo-pagina text-sm text-ink-muted">Cotiza, revisa expedientes y aprueba recintos.</p>
      </div>
      <div v-if="!esMovil">
        <label for="f-estatus" class="mb-1 block text-xs font-semibold text-ink">Estatus</label>
        <select id="f-estatus" v-model="filtro" class="field w-52">
          <option v-for="[v, l] in ESTATUS" :key="v" :value="v">{{ l }}</option>
        </select>
      </div>
    </header>

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <BarraFiltros v-if="esMovil" v-model:busqueda="texto" etiqueta="Solicitante o razón social" :grupos="grupos" :valores="{ estatus: filtro, orden }" :total="cargando ? null : visibles.length" :unidad="['solicitud', 'solicitudes']" @cambiar="elegirFiltro" @limpiar="limpiarFiltros" />
    <CambiosExpediente />

    <DataTable titulo="Solicitudes de organizador" :columnas="COLUMNAS" :filas="visibles" :cargando="cargando" fila-clicable
      vacio-titulo="No hay solicitudes con ese estatus" @fila="(f) => router.push({ name: 'AdminSolicitud', params: { id: f.id } })">
      <template #fila-movil="{ fila }">
        <FilaCompacta :titulo="fila.razon_social || fila.solicitante" :subtitulo="`${fila.solicitante} · ${fila.tipo} · ${fila.recintos} ${fila.recintos === 1 ? 'recinto' : 'recintos'}`" pulsable @abrir="router.push({ name: 'AdminSolicitud', params: { id: fila.id } })">
          <template #insignias>
            <StatusBadge dominio="solicitud" :valor="fila.estatus" />
            <SlaCountdown v-if="fila.sla && !fila.sla.vencido" :hasta="fila.sla.vence_en" formato="largo" />
            <span v-else-if="fila.sla?.vencido" class="badge-warn">Respuesta vencida</span>
          </template>
        </FilaCompacta>
      </template>
      <template #vacio-acciones><button type="button" class="btn-primary min-h-11 px-5 text-sm" @click="limpiarFiltros">Ver todas</button></template>
      <template #celda-estatus="{ fila }"><StatusBadge dominio="solicitud" :valor="fila.estatus" /></template>
      <template #celda-sla="{ fila }">
        <SlaCountdown v-if="fila.sla && !fila.sla.vencido" :hasta="fila.sla.vence_en" formato="largo" />
        <span v-else-if="fila.sla?.vencido" class="text-xs font-semibold text-amber-700 dark:text-amber-300">Vencido</span>
        <span v-else class="text-ink-muted">—</span>
      </template>
    </DataTable>
  </div>
</template>
