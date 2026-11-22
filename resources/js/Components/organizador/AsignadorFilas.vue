<script setup>
/**
 * Asignación de filas con la zona ACTIVA como pincel: cada fila muestra el color y el nombre corto de su zona (o
 * «Sin zona» con borde punteado). Un clic pinta la fila con la zona activa (si tenía otra, la reasigna).
 */
const props = defineProps({
  filas: { type: Array, required: true },
  zonas: { type: Array, required: true },
  zonaActiva: { type: Object, default: null },
  trabajando: { type: Boolean, default: false },
});
const emit = defineEmits(['asignar', 'quitar', 'asignarPendientes']);

const zonaDe = (f) => props.zonas.find((z) => z.id === f.zonaId) ?? null;
const pendientes = () => props.filas.filter((f) => f.pendientes > 0).length;
const abreviar = (n) => (n.length > 10 ? `${n.slice(0, 9)}…` : n);
</script>

<template>
  <div class="space-y-3" data-testid="asignador">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <p class="text-sm text-ink-muted"><template v-if="zonaActiva">Haz clic en una fila para asignarla a <strong class="text-ink">{{ zonaActiva.nombre }}</strong>.</template><template v-else>Elige una zona para empezar a asignar filas.</template></p>
      <button type="button" data-testid="asignar-pendientes" class="btn-ghost px-3 py-1.5 text-xs" :disabled="trabajando || !zonaActiva || !pendientes()" @click="emit('asignarPendientes', zonaActiva)">Asignar todas las pendientes a esta zona</button>
    </div>
    <ul class="flex flex-wrap gap-2" aria-label="Filas del recinto">
      <li v-for="f in filas" :key="f.rotulo" data-testid="fila">
        <button type="button" :disabled="trabajando || !zonaActiva" :aria-label="`Fila ${f.rotulo}, ${f.butacas} butacas, ${zonaDe(f) ? zonaDe(f).nombre : f.mixta ? 'varias zonas' : 'sin zona'}`"
          :class="['flex min-w-24 flex-col items-start rounded-lg border-2 px-2.5 py-1.5 text-left text-xs font-semibold', zonaDe(f) ? 'border-solid text-ink' : 'border-dashed border-line text-ink-muted', !zonaActiva ? 'cursor-not-allowed opacity-70' : 'hover:border-brand']"
          :style="zonaDe(f) ? { borderColor: zonaDe(f).color } : {}" @click="emit('asignar', f.rotulo)">
          <span>Fila {{ f.rotulo }} <span class="font-normal text-ink-muted">({{ f.butacas }})</span></span>
          <span class="inline-flex items-center gap-1" data-testid="zona-de-fila"><span v-if="zonaDe(f)" class="size-2.5 rounded-full" :style="{ background: zonaDe(f).color }" aria-hidden="true" />{{ zonaDe(f) ? abreviar(zonaDe(f).nombre) : f.mixta ? 'Varias zonas' : 'Sin zona' }}</span>
        </button>
        <button v-if="f.zonaId || f.mixta" type="button" class="mt-0.5 block text-[11px] font-semibold text-ink-muted underline" :disabled="trabajando" :aria-label="`Quitar la zona de la fila ${f.rotulo}`" @click="emit('quitar', f.rotulo)">Quitar zona</button>
      </li>
    </ul>
  </div>
</template>
