<script setup>
import MoneyText from '../ui/MoneyText.vue';

/**
 * Desglose de una orden con los valores CONGELADOS en la venta: una línea por zona y precio, subtotal,
 * cargo por servicio (monto fijo por boleto, no un porcentaje) y total. Sin IVA ni seguros que el sistema no calcula.
 */
defineProps({
  /** [{ zona_nombre, cantidad, precio_unitario, comision_unitaria }] */
  lineas: { type: Array, default: () => [] },
  neto: { type: [Number, String], required: true },
  comisiones: { type: [Number, String], required: true },
  total: { type: [Number, String], required: true },
  /** «Total pagado» (orden pagada) o «Total a pagar». */
  etiquetaTotal: { type: String, default: 'Total a pagar' },
});
</script>

<template>
  <div data-testid="desglose">
    <ul v-if="lineas.length" class="divide-y divide-line/50 text-sm">
      <li v-for="l in lineas" :key="`${l.zona_nombre}-${l.precio_unitario}`" class="flex items-center justify-between gap-3 py-2.5" data-testid="linea">
        <span class="min-w-0 truncate text-ink">{{ l.cantidad }} × {{ l.zona_nombre }} <span class="text-ink-muted">· <MoneyText :valor="l.precio_unitario" :mostrar-moneda="false" /> c/u</span></span>
        <MoneyText :valor="l.cantidad * l.precio_unitario" :mostrar-moneda="false" class="font-bold text-ink" />
      </li>
    </ul>
    <dl class="space-y-1.5 border-t border-line/50 pt-3 text-sm">
      <div class="flex justify-between text-ink-muted"><dt>Subtotal boletos</dt><dd data-testid="monto-neto"><MoneyText :valor="neto" :mostrar-moneda="false" /></dd></div>
      <div class="flex justify-between text-ink-muted"><dt>Cargo por servicio</dt><dd data-testid="comisiones"><MoneyText :valor="comisiones" :mostrar-moneda="false" /></dd></div>
      <div class="flex justify-between border-t border-line pt-2 text-base font-black text-ink"><dt>{{ etiquetaTotal }}</dt><dd data-testid="monto-total" class="text-brand-text"><MoneyText :valor="total" /></dd></div>
    </dl>
  </div>
</template>
