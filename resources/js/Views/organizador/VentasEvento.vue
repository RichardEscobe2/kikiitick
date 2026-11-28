<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Download, Ticket, TriangleAlert } from 'lucide-vue-next';
import FilaCompacta from '../../Components/movil/FilaCompacta.vue';
import BentoGrid from '../../Components/ui/BentoGrid.vue';
import BentoKpiCard from '../../Components/ui/BentoKpiCard.vue';
import DataTable from '../../Components/ui/DataTable.vue';
import MoneyText from '../../Components/ui/MoneyText.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useApi } from '../../composables/useApi';
import { formatMxn } from '../../utils/format';

const route = useRoute();
const api = useApi();
const d = ref(null);
const cargando = ref(true);
const error = ref('');
const COLUMNAS = [
  { key: 'zona', label: 'Zona' }, { key: 'precio_base', label: 'Tarifa', align: 'right' }, { key: 'capacidad', label: 'Capacidad', align: 'right' },
  { key: 'vendidos', label: 'Vendidos', align: 'right' }, { key: 'reservados', label: 'Reservados', align: 'right' }, { key: 'recaudado', label: 'Recaudado', align: 'right' },
];

onMounted(async () => {
  try {
    d.value = await api.get(`/api/organizador/eventos/${route.params.id}/dashboard`, { silencioso: true });
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
});
</script>

<template>
  <div class="space-y-6">
    <Esqueleto v-if="cargando" tipo="detalle" texto="Cargando ventas…" class="py-16 text-center text-sm text-ink-muted" />
    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <p role="alert" class="text-sm text-ink-muted">{{ error }}</p>
    </div>
    <template v-else>
      <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 class="text-2xl font-black text-ink">Ventas · {{ d.evento.titulo }}</h1>
          <p class="text-sm text-ink-muted"><StatusBadge dominio="evento" :valor="d.evento.estatus" /></p>
        </div>
        <a :href="`/api/organizador/eventos/${route.params.id}/dashboard/export`" download data-testid="csv" class="btn-ghost px-4 py-2 text-sm"><Download class="size-4" aria-hidden="true" /> Descargar CSV</a>
      </header>

      <BentoGrid>
        <BentoKpiCard etiqueta="Ingresos brutos" :valor="formatMxn(d.ingresos.brutos)" tono="brand" />
        <BentoKpiCard etiqueta="Ingreso neto" :valor="formatMxn(d.ingresos.neto)" tono="ok" />
        <BentoKpiCard etiqueta="Comisiones" :valor="formatMxn(d.ingresos.comisiones)" />
        <BentoKpiCard etiqueta="Boletos validados en puerta" :valor="d.accesos.validados" :ayuda="`${d.accesos.pendientes} pendientes`" />
      </BentoGrid>

      <section class="grid gap-4 sm:grid-cols-2" aria-label="Canales">
        <article class="card p-5" data-testid="canal-online"><p class="text-sm font-bold text-ink">Web</p><p class="text-xs text-ink-muted">{{ d.canales.online.boletos }} boletos · {{ d.canales.online.ordenes }} órdenes</p><p class="mt-1 text-xl font-black text-ink"><MoneyText :valor="d.canales.online.total" /></p></article>
        <article class="card p-5" data-testid="canal-taquilla"><p class="text-sm font-bold text-ink">Taquilla (POS) · 0 % de comisión</p><p class="text-xs text-ink-muted">{{ d.canales.taquilla.boletos }} boletos · {{ d.canales.taquilla.ordenes }} órdenes</p><p class="mt-1 text-xl font-black text-ink"><MoneyText :valor="d.canales.taquilla.total" /></p></article>
      </section>

      <DataTable titulo="Ventas por zona" :columnas="COLUMNAS" :filas="d.por_zona" clave-fila="zona" vacio-titulo="Este evento aún no tiene zonas">
        <template #fila-movil="{ fila }">
          <FilaCompacta :titulo="fila.zona" :subtitulo="`${fila.vendidos} de ${fila.capacidad} vendidos · ${fila.reservados} reservados · ${formatMxn(fila.precio_base)}`" :icono="Ticket"><template #valor><MoneyText :valor="fila.recaudado" :mostrar-moneda="false" /></template></FilaCompacta>
        </template>
        <template #celda-precio_base="{ valor }"><MoneyText :valor="valor" :mostrar-moneda="false" /></template>
        <template #celda-recaudado="{ valor }"><MoneyText :valor="valor" :mostrar-moneda="false" /></template>
      </DataTable>
    </template>
  </div>
</template>
