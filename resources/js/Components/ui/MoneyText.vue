<script setup>
import { computed } from 'vue';
import { formatMxn } from '../../utils/format';

const props = defineProps({
  valor: { type: [Number, String], default: null },
  moneda: { type: String, default: 'MXN' },
  mostrarMoneda: { type: Boolean, default: true },
  sinCentavos: { type: Boolean, default: false },
});

const texto = computed(() => formatMxn(props.valor, { sinCentavos: props.sinCentavos }));
const completo = computed(() => (props.mostrarMoneda && texto.value !== '—' ? `${texto.value} ${props.moneda}` : texto.value));
</script>

<template>
  <span class="tabular">{{ completo }}</span>
</template>
