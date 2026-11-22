<script setup>
import MoneyText from '../ui/MoneyText.vue';

/** Cortes ya cerrados (inmutables), del más reciente al más antiguo. */
defineProps({ cortes: { type: Array, required: true }, total: { type: Number, default: 0 } });
const fecha = (f) => new Date(`${f}T12:00:00`).toLocaleDateString('es-MX', { day: 'numeric', month: 'short', year: 'numeric' });
const textoDif = (d) => (d === 0 ? 'Cuadrada' : d > 0 ? 'Sobrante' : 'Faltante');
</script>

<template>
  <section class="card p-5" aria-labelledby="t-historial" data-testid="historial-cortes">
    <h2 id="t-historial" class="mb-3 text-sm font-bold text-ink">Historial de cortes <span class="font-normal text-ink-muted">({{ total }})</span></h2>
    <p v-if="!cortes.length" class="text-sm text-ink-muted">Todavía no has cerrado ningún corte.</p>
    <div v-else class="overflow-x-auto">
      <table class="w-full min-w-[34rem] text-left text-sm">
        <caption class="sr-only">Cortes de caja cerrados</caption>
        <thead class="text-xs text-ink-muted"><tr><th scope="col" class="py-2 pr-3">Fecha</th><th scope="col" class="pr-3">Caja y cajero</th><th scope="col" class="pr-3 text-right">Esperado</th><th scope="col" class="pr-3 text-right">Contado</th><th scope="col" class="text-right">Diferencia</th></tr></thead>
        <tbody class="divide-y divide-line/50">
          <tr v-for="c in cortes" :key="c.id" data-testid="corte-historial">
            <td class="py-2 pr-3 tabular">{{ fecha(c.fecha) }}</td>
            <td class="pr-3"><span class="font-semibold text-ink">{{ c.cajero }}</span> <span class="text-ink-muted">· {{ c.taquilla }}</span></td>
            <td class="pr-3 text-right"><MoneyText :valor="c.efectivo_sistema" /></td>
            <td class="pr-3 text-right"><MoneyText :valor="c.efectivo_contado" /></td>
            <td class="text-right font-semibold"><MoneyText :valor="c.diferencia" /> <span class="text-xs font-normal text-ink-muted">{{ textoDif(c.diferencia) }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
