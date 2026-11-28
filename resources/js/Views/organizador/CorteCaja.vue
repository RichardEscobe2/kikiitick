<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { onMounted, ref, watch } from 'vue';
import { TriangleAlert, Wallet } from 'lucide-vue-next';
import HistorialCortes from '../../Components/organizador/HistorialCortes.vue';
import TablaCorte from '../../Components/organizador/TablaCorte.vue';
import ConfirmModal from '../../Components/ui/ConfirmModal.vue';
import EmptyState from '../../Components/ui/EmptyState.vue';
import MoneyText from '../../Components/ui/MoneyText.vue';
import { useApi } from '../../composables/useApi';
import { hoyISO, useCorteCaja } from '../../composables/useCorteCaja';
import { formatMxn } from '../../utils/format';

/** Corte de caja del organizador (RF-31 / RN-29). El efectivo de taquilla es del recinto: esta vista no existe para el administrador. */
const c = useCorteCaja(useApi());
const { fecha, dia, historial, cargando, error, aviso, cerrando, contados, notas, erroresCierre } = c;
const porCerrar = ref(null);   // { taquilla, cajero }

watch(fecha, () => { for (const k of Object.keys(contados)) delete contados[k]; c.cargar(); });
const pedirCierre = (taquilla, cajero) => { porCerrar.value = { taquilla, cajero }; };
const confirmarCierre = async () => { const { taquilla, cajero } = porCerrar.value; porCerrar.value = null; await c.cerrar(taquilla, cajero); };
const resumenCierre = () => {
  if (!porCerrar.value) return '';
  const { taquilla, cajero } = porCerrar.value;
  const d = c.diferencia(taquilla, cajero);

  return `Efectivo esperado ${formatMxn(cajero.efectivo)}, contado ${formatMxn(contados[c.clave(taquilla.taquilla_id, cajero.vendedor_id)] ?? 0)}${d ? ` (${d > 0 ? 'sobrante' : 'faltante'} de ${formatMxn(Math.abs(d))})` : ' (caja cuadrada)'}. Un corte cerrado no se puede editar ni borrar.`;
};

onMounted(c.cargar);
</script>

<template>
  <div class="min-w-0 space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="flex items-center gap-2 text-2xl font-black text-ink"><Wallet class="size-6 text-brand-text" aria-hidden="true" /> Corte de caja</h1><p class="text-sm text-ink-muted">Cuenta el efectivo de cada caja, compáralo con el sistema y cierra el corte del día.</p></div>
      <div class="min-w-0"><label for="corte-fecha" class="mb-1 block text-xs font-semibold text-ink">Día</label><input id="corte-fecha" v-model="fecha" type="date" class="field min-w-0" :max="hoyISO()" data-testid="corte-fecha" /></div>
    </header>

    <p v-if="aviso" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ aviso }}</p>
    <Esqueleto v-if="cargando" tipo="detalle" texto="Consolidando las cajas…" class="py-10 text-center text-sm text-ink-muted" />
    <div v-else-if="error" class="card p-8 text-center"><TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" /><p role="alert" class="mb-3 text-sm text-ink-muted">{{ error }}</p><button type="button" class="btn-primary px-4 py-2 text-sm" @click="c.cargar">Reintentar</button></div>

    <template v-else-if="dia">
      <div v-if="c.sinVentas.value" class="card" data-testid="sin-ventas"><EmptyState titulo="Sin ventas de taquilla ese día" descripcion="Cuando tus cajeros vendan en taquilla, aquí verás cada caja para contar el efectivo." /></div>
      <template v-else>
        <dl class="card grid grid-cols-2 gap-3 p-5 text-sm sm:grid-cols-4" data-testid="totales-dia">
          <div class="min-w-0"><dt class="text-xs text-ink-muted">Total del día</dt><dd class="font-black text-ink"><MoneyText :valor="dia.totales.total" /></dd></div>
          <div class="min-w-0"><dt class="text-xs text-ink-muted">Efectivo esperado</dt><dd class="font-black text-ink"><MoneyText :valor="dia.totales.efectivo" /></dd></div>
          <div class="min-w-0"><dt class="text-xs text-ink-muted">Terminal bancaria</dt><dd class="font-black text-ink"><MoneyText :valor="dia.totales.tarjeta" /></dd></div>
          <div class="min-w-0"><dt class="text-xs text-ink-muted">Boletos</dt><dd class="font-black text-ink">{{ dia.totales.boletos }}</dd></div>
        </dl>
        <TablaCorte v-for="t in dia.taquillas" :key="t.taquilla_id" :taquilla="t" :contados="contados" :notas="notas" :errores="erroresCierre" :diferencia="c.diferencia" :trabajando="cerrando" @cerrar="pedirCierre" />
      </template>

      <HistorialCortes :cortes="historial.data" :total="historial.total" />
    </template>

    <ConfirmModal :model-value="!!porCerrar" :titulo="`¿Cerrar el corte de ${porCerrar?.cajero.nombre ?? ''}?`" :mensaje="resumenCierre()" confirmar="Cerrar corte" :cargando="cerrando" @update:model-value="(v) => { if (!v) porCerrar = null; }" @confirm="confirmarCierre" />
  </div>
</template>
