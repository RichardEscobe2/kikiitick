<script setup>
import StepperHorizontal from '../ui/StepperHorizontal.vue';

defineProps({ actual: { type: String, required: true } });
const PASOS = [{ clave: 'datos', label: 'Datos del evento' }, { clave: 'zonas', label: 'Zonas y tarifas' }, { clave: 'publicacion', label: 'Publicación' }];
</script>

<template>
  <nav aria-label="Pasos del evento" class="mb-6"><StepperHorizontal :pasos="PASOS" :actual="actual" /></nav>
</template>
