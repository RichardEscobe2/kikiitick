<script setup>
import { computed, ref } from 'vue';
import { Banknote, CreditCard, ReceiptText } from 'lucide-vue-next';
import MoneyText from '../ui/MoneyText.vue';
import EmptyState from '../ui/EmptyState.vue';
import BarraFiltros from '../movil/BarraFiltros.vue';
import FilaCompacta from '../movil/FilaCompacta.vue';
import { useEsMovil } from '../../composables/useDispositivo';
import { coincide } from '../../utils/busqueda';

/** Lista cronológica de las ventas del día del cajero: hora, evento, boletos, método y total. Sin acciones. */
const props = defineProps({ ventas: { type: Array, required: true } });

const esMovil = useEsMovil();
const texto = ref('');
const metodo = ref('');
const grupos = [{ id: 'metodo', etiqueta: 'Método de pago', opciones: [{ valor: '', etiqueta: 'Todos' }, { valor: 'efectivo', etiqueta: 'Efectivo' }, { valor: 'terminal', etiqueta: 'Terminal' }] }];
const visibles = computed(() => props.ventas.filter((v) => coincide(texto.value, v.evento, v.folio)
  && (!metodo.value || (metodo.value === 'efectivo') === (v.metodo_pago === 'efectivo'))));
const limpiar = () => { texto.value = ''; metodo.value = ''; };
</script>

<template>
  <div v-if="esMovil" class="-mx-1 space-y-3" data-testid="ventas-del-dia">
    <BarraFiltros v-model:busqueda="texto" etiqueta="Evento o folio" :grupos="grupos" :valores="{ metodo }" :total="visibles.length" :unidad="['venta', 'ventas']" @cambiar="(_, v) => (metodo = v)" @limpiar="limpiar" />
    <ul v-if="visibles.length" class="-mx-4 divide-y divide-line/50" aria-label="Ventas de hoy">
      <li v-for="v in visibles" :key="v.folio" data-testid="venta-dia">
        <FilaCompacta :titulo="v.evento" :subtitulo="`${v.hora} · ${v.folio} · ${v.boletos} ${v.boletos === 1 ? 'boleto' : 'boletos'}`" :icono="v.metodo_pago === 'efectivo' ? Banknote : CreditCard" :tono="v.metodo_pago === 'efectivo' ? 'ok' : 'brand'">
          <template #valor><MoneyText :valor="v.total" :mostrar-moneda="false" /></template>
        </FilaCompacta>
      </li>
    </ul>
    <EmptyState v-else titulo="Ninguna venta coincide" descripcion="Prueba con otro folio o método de pago." :icono="ReceiptText">
      <template #acciones><button type="button" class="btn-primary min-h-11 px-5 text-sm" @click="limpiar">Limpiar filtros</button></template>
    </EmptyState>
  </div>
  <ul v-else class="divide-y divide-line/50" aria-label="Ventas de hoy" data-testid="ventas-del-dia">
    <li v-for="v in ventas" :key="v.folio" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 text-sm" data-testid="venta-dia">
      <div class="min-w-0">
        <p class="break-words font-semibold text-ink">{{ v.evento }}</p>
        <p class="text-xs text-ink-muted"><span class="tabular">{{ v.hora }}</span> · {{ v.folio }} · {{ v.boletos }} {{ v.boletos === 1 ? 'boleto' : 'boletos' }}</p>
      </div>
      <div class="flex items-center gap-3">
        <span class="inline-flex items-center gap-1 text-xs text-ink-muted"><component :is="v.metodo_pago === 'efectivo' ? Banknote : CreditCard" class="size-4" aria-hidden="true" /> {{ v.metodo_pago === 'efectivo' ? 'Efectivo' : 'Terminal' }}</span>
        <MoneyText :valor="v.total" class="font-bold text-ink" />
      </div>
    </li>
  </ul>
</template>
