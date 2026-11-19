<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../Components/ui/DataTable.vue';
import SlaCountdown from '../../Components/ui/SlaCountdown.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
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
onMounted(cargar);
</script>

<template>
  <div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-2xl font-black text-ink">Solicitudes de organizador</h1>
        <p class="text-sm text-ink-muted">Cotiza, revisa expedientes y aprueba recintos.</p>
      </div>
      <div>
        <label for="f-estatus" class="mb-1 block text-xs font-semibold text-ink">Estatus</label>
        <select id="f-estatus" v-model="filtro" class="field w-52">
          <option v-for="[v, l] in ESTATUS" :key="v" :value="v">{{ l }}</option>
        </select>
      </div>
    </header>

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <DataTable titulo="Solicitudes de organizador" :columnas="COLUMNAS" :filas="filas" :cargando="cargando" fila-clicable
      vacio-titulo="No hay solicitudes con ese estatus" @fila="(f) => router.push({ name: 'AdminSolicitud', params: { id: f.id } })">
      <template #celda-estatus="{ fila }"><StatusBadge dominio="solicitud" :valor="fila.estatus" /></template>
      <template #celda-sla="{ fila }">
        <SlaCountdown v-if="fila.sla && !fila.sla.vencido" :hasta="fila.sla.vence_en" formato="largo" />
        <span v-else-if="fila.sla?.vencido" class="text-xs font-semibold text-amber-700 dark:text-amber-300">Vencido</span>
        <span v-else class="text-ink-muted">—</span>
      </template>
    </DataTable>
  </div>
</template>
