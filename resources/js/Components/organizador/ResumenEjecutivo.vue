<script setup>
import { computed } from 'vue';
import { TrendingDown } from 'lucide-vue-next';
import { formatMxn } from '../../utils/format';
import BarraProgreso from '../ui/BarraProgreso.vue';
import MoneyText from '../ui/MoneyText.vue';

/** Resumen compacto del panel en móvil: ingreso neto protagonista, métricas en 2 columnas y pérdidas en una tarjeta. */
const props = defineProps({
  /** Respuesta de GET /api/organizador/dashboard. */
  datos: { type: Object, required: true },
});

const fin = computed(() => props.datos.financieros);
const per = computed(() => props.datos.perdidas);
const ocu = computed(() => props.datos.ocupacion);
const canales = computed(() => [
  { id: 'online', titulo: 'Ventas en línea', ...fin.value.canales.online, nota: '' },
  { id: 'taquilla', titulo: 'Taquilla POS', ...fin.value.canales.taquilla, nota: 'sin comisión' },
]);
// Con importes de millones las columnas angostas partirían la cifra: se reduce la letra y los datos de apoyo van en filas.
const largo = (v) => formatMxn(v).length > 11;
const enFilas = computed(() => [fin.value.ingresos_brutos, fin.value.comisiones_plataforma].some(largo));
const cifra = (v) => (largo(v) ? 'text-[15px]' : 'text-lg');
const apoyo = computed(() => [
  { etiqueta: 'Bruto', valor: fin.value.ingresos_brutos, dinero: true },
  { etiqueta: 'Comisiones', valor: fin.value.comisiones_plataforma, dinero: true },
  { etiqueta: 'Boletos vendidos', valor: fin.value.boletos, dinero: false },
]);
const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;
</script>

<template>
  <div class="space-y-3" data-testid="resumen-ejecutivo">
    <section class="card overflow-hidden" aria-labelledby="t-neto" data-testid="hero-neto">
      <div class="p-4">
        <h2 id="t-neto" class="text-xs font-bold uppercase tracking-wide text-ink-muted">Ingreso neto</h2>
        <p class="mt-1 whitespace-nowrap font-bold tracking-tight text-ink" :class="largo(fin.ingreso_neto) ? 'text-2xl' : 'text-3xl'"><MoneyText :valor="fin.ingreso_neto" /></p>
        <p class="text-xs text-ink-muted">Sin comisiones de la plataforma</p>
      </div>
      <dl class="grid border-t border-line/60" :class="enFilas ? 'grid-cols-1 divide-y divide-line/60' : 'grid-cols-3 divide-x divide-line/60 text-center'">
        <div v-for="a in apoyo" :key="a.etiqueta" class="min-w-0" :class="enFilas ? 'flex items-center justify-between gap-3 px-4 py-2' : 'px-1 py-3'">
          <dt class="text-[11px] font-semibold text-ink-muted">{{ a.etiqueta }}</dt>
          <dd class="whitespace-nowrap text-[13px] font-bold text-ink"><MoneyText v-if="a.dinero" :valor="a.valor" :mostrar-moneda="false" /><template v-else>{{ a.valor }}</template></dd>
        </div>
      </dl>
    </section>

    <div class="grid grid-cols-2 gap-3" data-testid="metricas">
      <article class="card min-w-0 p-3">
        <h3 class="text-xs font-semibold text-ink-muted">Ticket promedio</h3>
        <p class="mt-1 whitespace-nowrap font-bold text-ink" :class="cifra(fin.ticket_promedio)"><MoneyText :valor="fin.ticket_promedio" :mostrar-moneda="false" /></p>
        <p class="text-[11px] text-ink-muted">{{ plural(fin.ordenes, 'orden', 'órdenes') }}</p>
      </article>
      <article class="card min-w-0 p-3">
        <h3 class="text-xs font-semibold text-ink-muted">Ocupación global</h3>
        <p class="mt-1 text-lg font-bold text-ink">{{ Number(ocu.tasa_global ?? 0).toFixed(1) }} %</p>
        <BarraProgreso :valor="ocu.tasa_global" etiqueta="Ocupación global" class="my-1" />
        <p class="truncate text-[11px] text-ink-muted">{{ ocu.vendidos }} de {{ ocu.capacidad_publicada }} butacas</p>
      </article>
      <article v-for="c in canales" :key="c.id" class="card min-w-0 p-3" :data-testid="`canal-${c.id}`">
        <h3 class="text-xs font-semibold text-ink-muted">{{ c.titulo }}</h3>
        <p class="mt-1 whitespace-nowrap font-bold text-ink" :class="cifra(c.total)"><MoneyText :valor="c.total" :mostrar-moneda="false" /></p>
        <p class="text-[11px] text-ink-muted">{{ plural(c.boletos, 'boleto', 'boletos') }} · {{ plural(c.ordenes, 'orden', 'órdenes') }}<template v-if="c.nota"> · {{ c.nota }}</template></p>
      </article>
    </div>

    <section class="card overflow-hidden" aria-labelledby="t-perd" data-testid="perdidas">
      <h2 id="t-perd" class="flex items-center gap-2 px-4 pt-3 text-sm font-bold text-ink"><TrendingDown class="size-4" aria-hidden="true" /> Pérdidas y oportunidad</h2>
      <dl class="mt-2 grid grid-cols-2 divide-x divide-line/60 border-y border-line/60">
        <div class="min-w-0 px-4 py-2.5"><dt class="text-[11px] font-semibold text-ink-muted">Canceladas</dt><dd class="break-words text-sm font-bold text-ink"><MoneyText :valor="per.ventas_canceladas.monto" :mostrar-moneda="false" /></dd><dd class="text-[11px] text-ink-muted">{{ plural(per.ventas_canceladas.ordenes, 'orden', 'órdenes') }}</dd></div>
        <div class="min-w-0 px-4 py-2.5"><dt class="text-[11px] font-semibold text-ink-muted">Pagos fallidos</dt><dd class="break-words text-sm font-bold text-ink"><MoneyText :valor="per.ventas_fallidas.monto" :mostrar-moneda="false" /></dd><dd class="text-[11px] text-ink-muted">{{ plural(per.ventas_fallidas.ordenes, 'orden', 'órdenes') }}</dd></div>
      </dl>
      <div class="space-y-0.5 px-4 py-2.5 text-xs text-ink-muted">
        <p>Reservas expiradas: {{ per.reservas_expiradas.total }} · Aforo no vendido: {{ plural(per.aforo_no_vendido.boletos, 'boleto', 'boletos') }} (<MoneyText :valor="per.aforo_no_vendido.monto_potencial" :mostrar-moneda="false" />)</p>
        <p>Costo de oportunidad total: <MoneyText :valor="per.costo_oportunidad_total" class="font-bold text-ink" /></p>
      </div>
    </section>
  </div>
</template>
