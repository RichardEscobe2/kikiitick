<script setup>
import LienzoCeldas from './LienzoCeldas.vue';

/** Plano de un recinto con los colores del sistema. Lectura o edición (emite `pintar(indice)` y `fin`). */
defineProps({
  celdas: { type: Array, required: true },
  columnas: { type: Number, required: true },
  soloLectura: { type: Boolean, default: false },
  etiqueta: { type: String, default: 'Plano del recinto' },
  tam: { type: Number, default: 1.5 },
});
const emit = defineEmits(['pintar', 'fin']);

const ESTILO = {
  asiento: 'bg-brand text-white',
  pasillo: 'bg-surface text-ink-muted border border-dashed border-line',
  escenario: 'bg-night-1 text-white',
  vacio: 'bg-transparent',
};
const TEXTO = { escenario: 'E' };
const NOMBRE = { asiento: 'Asiento', pasillo: 'Pasillo', escenario: 'Escenario', vacio: 'Vacío' };
</script>

<template>
  <LienzoCeldas
    :celdas="celdas" :columnas="columnas" :solo-lectura="soloLectura" :tam="tam" :etiqueta="etiqueta"
    :clases="(c) => ESTILO[c.tipo]" :texto="(c) => TEXTO[c.tipo] ?? ''" :titulo="(c) => NOMBRE[c.tipo]"
    @pintar="(i) => emit('pintar', i)" @fin="emit('fin')"
  />
</template>
