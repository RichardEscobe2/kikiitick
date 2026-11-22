<script setup>
import { Banknote, CreditCard, Receipt, Ticket } from 'lucide-vue-next';
import BentoGrid from '../ui/BentoGrid.vue';
import BentoKpiCard from '../ui/BentoKpiCard.vue';
import { formatMxn } from '../../utils/format';

/** Cuatro indicadores de la jornada: el significado va en la etiqueta y el icono, no solo en el color. */
defineProps({ resumen: { type: Object, required: true } });
</script>

<template>
  <BentoGrid data-testid="resumen-caja">
    <BentoKpiCard etiqueta="Total recaudado" :valor="formatMxn(resumen.total)" :ayuda="`${resumen.ordenes} ${resumen.ordenes === 1 ? 'orden' : 'órdenes'}`" :icono="Receipt" tono="brand" />
    <BentoKpiCard etiqueta="Efectivo" :valor="formatMxn(resumen.efectivo)" ayuda="Lo que debe haber en caja" :icono="Banknote" tono="ok" />
    <BentoKpiCard etiqueta="Terminal bancaria" :valor="formatMxn(resumen.tarjeta)" ayuda="Cobros con tarjeta física" :icono="CreditCard" />
    <BentoKpiCard etiqueta="Boletos emitidos" :valor="resumen.boletos" :icono="Ticket" />
  </BentoGrid>
</template>
