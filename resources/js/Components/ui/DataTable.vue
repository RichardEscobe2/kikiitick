<script setup>
import { computed } from 'vue';
import EmptyState from './EmptyState.vue';
import { useEsMovil } from '../../composables/useDispositivo';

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
// En móvil no hay tabla: cada fila es una tarjeta (la primera columna la titula).
const esMovil = useEsMovil();

const alinear = (a) => ({ right: 'text-right', center: 'text-center' }[a] ?? 'text-left');
const hayPaginas = computed(() => props.meta && props.meta.last_page > 1);
const irA = (p) => { if (p >= 1 && p <= props.meta.last_page) emit('pagina', p); };
</script>

<template>
  <div class="card overflow-hidden">
    <div v-if="esMovil" :aria-busy="cargando ? 'true' : undefined">
      <h3 class="sr-only">{{ titulo }}</h3>
      <template v-if="cargando">
        <div v-for="n in 4" :key="`m${n}`" class="border-b border-line/50 p-4" aria-hidden="true"><div class="mb-2 h-4 w-2/3 animate-pulse rounded bg-surface-low" /><div class="h-4 w-1/2 animate-pulse rounded bg-surface-low" /></div>
      </template>
      <div v-else-if="!filas.length" data-testid="vacio">
        <EmptyState :titulo="vacioTitulo" :descripcion="vacioDescripcion"><template v-if="$slots['vacio-acciones']" #acciones><slot name="vacio-acciones" /></template></EmptyState>
      </div>
      <ul v-else-if="$slots['fila-movil']" class="divide-y divide-line/50">
        <li v-for="fila in filas" :key="fila[claveFila]" data-testid="tarjeta-fila"><slot name="fila-movil" :fila="fila" /></li>
      </ul>
      <ul v-else class="divide-y divide-line/50">
        <li
          v-for="fila in filas"
          :key="fila[claveFila]"
          data-testid="tarjeta-fila"
          class="tarjeta-movil p-4"
          :class="filaClicable ? 'cursor-pointer active:bg-surface-low' : ''"
          :role="filaClicable ? 'button' : undefined"
          :tabindex="filaClicable ? 0 : undefined"
          @click="filaClicable && emit('fila', fila)"
          @keydown.enter="filaClicable && emit('fila', fila)"
        >
          <div class="break-words text-sm font-bold text-ink">
            <slot :name="`celda-${columnas[0].key}`" :fila="fila" :valor="fila[columnas[0].key]">{{ fila[columnas[0].key] }}</slot>
          </div>
          <dl class="mt-2 space-y-1.5">
            <div v-for="c in columnas.slice(1)" :key="c.key" class="flex items-center justify-between gap-3 text-sm">
              <dt class="shrink-0 text-xs font-semibold text-ink-muted">{{ c.label }}</dt>
              <dd class="min-w-0 break-words text-right text-ink">
                <slot :name="`celda-${c.key}`" :fila="fila" :valor="fila[c.key]">{{ fila[c.key] }}</slot>
              </dd>
            </div>
          </dl>
        </li>
      </ul>
    </div>

    <div v-else class="overflow-x-auto">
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

    <nav v-if="meta" aria-label="Paginación" class="flex flex-wrap items-center justify-between gap-3 border-t border-line/60 px-4 py-3 text-sm text-ink-muted">
      <p>Página {{ meta.current_page }} de {{ meta.last_page }} · {{ meta.total }} resultados</p>
      <div v-if="hayPaginas" class="flex gap-2">
        <button type="button" data-testid="anterior" class="btn-ghost min-h-11 px-3 py-1.5 escritorio:min-h-0" :disabled="meta.current_page <= 1" @click="irA(meta.current_page - 1)">Anterior</button>
        <button type="button" data-testid="siguiente" class="btn-ghost min-h-11 px-3 py-1.5 escritorio:min-h-0" :disabled="meta.current_page >= meta.last_page" @click="irA(meta.current_page + 1)">Siguiente</button>
      </div>
    </nav>
  </div>
</template>
