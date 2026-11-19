<script setup>
import { computed } from 'vue';
import { estadoDe } from './statusMap';

const props = defineProps({
  dominio: { type: String, required: true },
  valor: { type: [String, Number], default: null },
});

const estado = computed(() => estadoDe(props.dominio, props.valor));
</script>

<template>
  <span :class="`badge-${estado.tono}`">{{ estado.label }}</span>
</template>
