<script setup>
import { computed } from 'vue';
import EmptyState from './EmptyState.vue';

const props = defineProps({
  /** [{ key, label, align?: 'left'|'right'|'center' }] */
  columnas: { type: Array, required: true },
  filas: { type: Array, default: () => [] },
  /** Nombre accesible de la tabla (se lee como <caption>, no se ve). */
  titulo: { type: String, required: true },
  cargando: { type: Boolean, default: false },
  claveFila: { type: String, default: 'id' },
  vacioTitulo: { type: String, default: 'Sin resultados' },
  vacioDescripcion: { type: String, default: '' },
  /** Metadatos de paginación del backend: { current_page, last_page, total, per_page } */
  meta: { type: Object, default: null },
  filaClicable: { type: Boolean, default: false },
});

const emit = defineEmits(['pagina', 'fila']);

const alinear = (a) => ({ right: 'text-right', center: 'text-center' }[a] ?? 'text-left');
const hayPaginas = computed(() => props.meta && props.meta.last_page > 1);
const irA = (p) => { if (p >= 1 && p <= props.meta.last_page) emit('pagina', p); };
</script>

<template>
  <div class="card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm" :aria-busy="cargando ? 'true' : undefined">
        <caption class="sr-only">{{ titulo }}</caption>
        <thead class="bg-surface-low text-xs font-bold text-ink-muted">
          <tr>
            <th v-for="c in columnas" :key="c.key" scope="col" class="px-4 py-3" :class="alinear(c.align)">{{ c.label }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line/50">
          <template v-if="cargando">
            <tr v-for="n in 5" :key="`s${n}`" aria-hidden="true">
              <td v-for="c in columnas" :key="c.key" class="px-4 py-3.5"><div class="h-4 animate-pulse rounded bg-surface-low" /></td>
            </tr>
          </template>

          <tr v-else-if="!filas.length">
            <td :colspan="columnas.length" data-testid="vacio">
              <EmptyState :titulo="vacioTitulo" :descripcion="vacioDescripcion" />
            </td>
          </tr>

          <template v-else>
            <tr
              v-for="fila in filas"
              :key="fila[claveFila]"
              :tabindex="filaClicable ? 0 : undefined"
              :class="filaClicable ? 'cursor-pointer hover:bg-surface-low focus-visible:bg-surface-low' : ''"
              @click="filaClicable && emit('fila', fila)"
              @keydown.enter="filaClicable && emit('fila', fila)"
            >
              <td v-for="c in columnas" :key="c.key" class="px-4 py-3.5 text-ink" :class="alinear(c.align)">
                <slot :name="`celda-${c.key}`" :fila="fila" :valor="fila[c.key]">{{ fila[c.key] }}</slot>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>

    <nav v-if="meta" aria-label="Paginación" class="flex items-center justify-between gap-3 border-t border-line/60 px-4 py-3 text-sm text-ink-muted">
      <p>Página {{ meta.current_page }} de {{ meta.last_page }} · {{ meta.total }} resultados</p>
      <div v-if="hayPaginas" class="flex gap-2">
        <button type="button" data-testid="anterior" class="btn-ghost px-3 py-1.5" :disabled="meta.current_page <= 1" @click="irA(meta.current_page - 1)">Anterior</button>
        <button type="button" data-testid="siguiente" class="btn-ghost px-3 py-1.5" :disabled="meta.current_page >= meta.last_page" @click="irA(meta.current_page + 1)">Siguiente</button>
      </div>
    </nav>
  </div>
</template>
