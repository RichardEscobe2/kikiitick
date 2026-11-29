<script setup>
import { computed, ref } from 'vue';
import { SlidersHorizontal } from 'lucide-vue-next';
import Buscador from './Buscador.vue';
import ModalBase from '../ui/ModalBase.vue';

/**
 * Única barra de búsqueda y filtros en móvil: buscador + botón «Filtros» con contador. Los grupos se eligen en una hoja
 * inferior y se aplican al tocarlos. `grupos`: [{ id, etiqueta, opciones: [{ valor, etiqueta }], neutro?: '' }].
 */
const props = defineProps({
  busqueda: { type: String, default: null },
  etiqueta: { type: String, default: 'Buscar' },
  grupos: { type: Array, default: () => [] },
  valores: { type: Object, default: () => ({}) },
  /** Resultados con los filtros actuales; null si aún no se conoce. */
  total: { type: Number, default: null },
  /** [singular, plural] */
  unidad: { type: Array, default: () => ['resultado', 'resultados'] },
  /** Filtros activos que viven en la ranura (fechas, campos libres). */
  extra: { type: Number, default: 0 },
});
const emit = defineEmits(['update:busqueda', 'cambiar', 'limpiar']);

const abierta = ref(false);
const neutro = (g) => g.neutro ?? '';
const activos = computed(() => props.extra + props.grupos.filter((g) => (props.valores[g.id] ?? neutro(g)) !== neutro(g)).length);
const resumen = computed(() => (props.total === null ? 'Ver resultados' : `Ver ${props.total} ${props.unidad[props.total === 1 ? 0 : 1]}`));
</script>

<template>
  <div data-testid="barra-filtros" class="flex items-center gap-2">
    <Buscador v-if="busqueda !== null" class="min-w-0 flex-1" :model-value="busqueda" :etiqueta="etiqueta" @update:model-value="(v) => emit('update:busqueda', v)" />
    <button
      type="button" data-testid="abrir-filtros" aria-haspopup="dialog" :aria-expanded="abierta" :aria-label="activos ? `Filtros, ${activos} activos` : 'Filtros'"
      class="relative flex h-12 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-2xl border px-3.5"
      :class="[activos ? 'border-brand bg-brand-soft text-brand-text' : 'border-line/60 bg-surface text-ink', busqueda === null ? 'font-semibold' : '']"
      @click="abierta = true"
    >
      <SlidersHorizontal class="size-5" aria-hidden="true" />
      <span v-if="busqueda === null" class="text-sm">Filtros</span>
      <span v-if="activos" data-testid="filtros-activos" class="absolute -right-1.5 -top-1.5 flex size-5 items-center justify-center rounded-full bg-brand text-[11px] font-bold text-white">{{ activos }}</span>
    </button>

    <slot name="acciones" />

    <ModalBase v-model="abierta" titulo="Filtros" tamano="sm">
      <div class="space-y-5">
        <fieldset v-for="g in grupos" :key="g.id" :data-grupo="g.id">
          <legend class="mb-2 text-xs font-bold uppercase tracking-wide text-ink-muted">{{ g.etiqueta }}</legend>
          <div class="flex flex-wrap gap-2" role="radiogroup" :aria-label="g.etiqueta">
            <button
              v-for="o in g.opciones" :key="o.valor" type="button" role="radio" :data-opcion="o.valor" :aria-checked="(valores[g.id] ?? neutro(g)) === o.valor"
              class="min-h-11 max-w-full cursor-pointer truncate rounded-full px-4 text-sm font-semibold"
              :class="(valores[g.id] ?? neutro(g)) === o.valor ? 'bg-brand text-white' : 'bg-surface-low text-ink'"
              @click="emit('cambiar', g.id, o.valor)"
            >{{ o.etiqueta }}</button>
          </div>
        </fieldset>
        <slot />
      </div>
      <template #footer>
        <button type="button" data-testid="limpiar-filtros" class="btn-ghost min-h-12 flex-1 text-sm" :disabled="!activos" @click="emit('limpiar')">Limpiar todo</button>
        <button type="button" data-testid="ver-resultados" class="btn-primary min-h-12 flex-[2] text-sm" @click="abierta = false">{{ resumen }}</button>
      </template>
    </ModalBase>
  </div>
</template>
