<script setup>
import { computed } from 'vue';
import { Building2, Calendar, MapPin, Search, Ticket } from 'lucide-vue-next';
import { formatFechaHora, formatMxn } from '../../utils/format';
import BarraFiltros from '../movil/BarraFiltros.vue';
import { useEsMovil } from '../../composables/useDispositivo';

/**
 * Hero oscuro de dos columnas: a la izquierda el mensaje y el buscador (texto, fecha y ciudad); a la derecha
 * la tarjeta del evento destacado con «Comprar boletos» (verde de pago) y «Ver detalles».
 */
const props = defineProps({
  busqueda: { type: String, default: '' },
  fecha: { type: String, default: '' },
  ciudad: { type: String, default: '' },
  /** Ciudades con eventos activos. */
  ciudades: { type: Array, default: () => [] },
  destacado: { type: Object, default: null },
  /** Traduce el valor de la categoría a su etiqueta. */
  etiquetaDe: { type: Function, default: (v) => v },
  /** Solo móvil: categoría, categorías con eventos, orden y total para la hoja de filtros. */
  categoria: { type: String, default: '' },
  categorias: { type: Array, default: () => [] },
  orden: { type: String, default: '' },
  total: { type: Number, default: null },
});
const emit = defineEmits(['update:busqueda', 'update:fecha', 'update:ciudad', 'update:categoria', 'update:orden', 'limpiar', 'buscar']);

const esMovil = useEsMovil();
const grupos = computed(() => [
  { id: 'fecha', etiqueta: 'Fecha', opciones: [{ valor: '', etiqueta: 'Cualquiera' }, { valor: 'hoy', etiqueta: 'Hoy' }, { valor: 'semana', etiqueta: 'Esta semana' }, { valor: 'mes', etiqueta: 'Este mes' }] },
  { id: 'ciudad', etiqueta: 'Ciudad', opciones: [{ valor: '', etiqueta: 'Todas' }, ...props.ciudades.map((c) => ({ valor: c, etiqueta: c }))] },
  { id: 'categoria', etiqueta: 'Categoría', opciones: [{ valor: '', etiqueta: 'Todas' }, ...props.categorias] },
  { id: 'orden', etiqueta: 'Ordenar por', opciones: [{ valor: '', etiqueta: 'Destacados' }, { valor: 'fecha', etiqueta: 'Fecha más próxima' }, { valor: 'precio', etiqueta: 'Precio más bajo' }] },
]);

const lugar = computed(() => [props.destacado?.teatro_nombre, props.destacado?.teatro_ciudad].filter(Boolean).join(', '));
</script>

<template>
  <!-- Móvil: portada limpia con búsqueda inmediata y píldoras; los resultados aparecen justo debajo. -->
  <section v-if="esMovil" class="space-y-3 px-4 pt-4" aria-labelledby="titulo-home" data-testid="portada-movil">
    <h1 id="titulo-home" class="text-2xl font-black leading-tight tracking-tight text-ink">¿Qué quieres vivir hoy?</h1>
    <BarraFiltros :busqueda="busqueda" etiqueta="Artistas, eventos o recintos" :grupos="grupos" :valores="{ fecha, ciudad, categoria, orden }" :total="total" :unidad="['evento', 'eventos']"
      @update:busqueda="(v) => emit('update:busqueda', v)" @cambiar="(id, v) => emit(`update:${id}`, v)" @limpiar="emit('limpiar')" />
    <router-link v-if="destacado && !busqueda && !fecha && !ciudad && !categoria && !orden" :to="{ name: 'EventoLanding', params: { id: destacado.id } }" data-testid="evento-destacado" class="relative block overflow-hidden rounded-3xl bg-night-1 text-white shadow-lift">
      <img :src="destacado.imagen_url" alt="" class="aspect-[16/10] w-full object-cover" @error="$event.target.style.display = 'none'" />
      <div class="absolute inset-0 bg-gradient-to-t from-night-0 via-night-0/50 to-transparent" aria-hidden="true"></div>
      <div class="absolute inset-x-0 bottom-0 p-4">
        <span class="badge bg-white/15 text-white ring-1 ring-white/30 backdrop-blur">Destacado · {{ etiquetaDe(destacado.categoria) }}</span>
        <h2 class="mt-2 line-clamp-2 text-xl font-black leading-tight">{{ destacado.titulo }}</h2>
        <p class="truncate text-xs text-indigo-100">{{ formatFechaHora(destacado.fecha_hora) }}<template v-if="lugar"> · {{ lugar }}</template></p>
        <div class="mt-3 flex items-center justify-between gap-3">
          <span class="btn-cta min-h-11 px-4 text-sm"><Ticket class="size-4" aria-hidden="true" /> Comprar boletos</span>
          <span v-if="destacado.precio_desde" class="text-xs text-indigo-100">Desde <strong class="text-base text-white">{{ formatMxn(destacado.precio_desde, { sinCentavos: true }) }}</strong></span>
        </div>
      </div>
    </router-link>
  </section>

  <section v-else class="relative overflow-hidden bg-night-0 text-white" aria-labelledby="titulo-home">
    <div class="mx-auto grid max-w-7xl items-center gap-10 px-4 py-12 sm:px-6 lg:grid-cols-[1.05fr_0.95fr] lg:gap-14 lg:px-8 lg:py-16">
      <!-- Mensaje y buscador -->
      <div>
        <p class="text-sm font-semibold text-indigo-200">Eventos en vivo en México</p>
        <h1 id="titulo-home" class="mt-3 text-4xl font-black leading-[1.05] tracking-tight text-balance sm:text-5xl">
          Tu próxima noche inolvidable empieza aquí
        </h1>
        <p class="mt-4 max-w-xl text-base leading-relaxed text-indigo-100/90">
          Conciertos, teatro, deportes y más. Elige tu butaca en el mapa del recinto y recibe tu boleto con código QR al confirmar el pago.
        </p>

        <form role="search" class="mt-8 rounded-2xl bg-surface p-2 text-ink shadow-2xl" @submit.prevent="emit('buscar')">
          <div class="grid gap-2 sm:grid-cols-[1fr_auto_auto]">
            <label class="flex items-center gap-2 rounded-xl px-3 py-2.5">
              <Search class="size-4 shrink-0 text-ink-muted" aria-hidden="true" />
              <span class="sr-only">Buscar eventos, artistas o recintos</span>
              <input
                :value="busqueda"
                type="text"
                placeholder="Buscar artistas, eventos o recintos"
                class="w-full min-w-0 border-none bg-transparent text-sm text-ink placeholder:text-ink-muted focus:outline-none"
                @input="emit('update:busqueda', $event.target.value)"
              />
            </label>
            <label class="flex items-center gap-2 rounded-xl px-3 py-2.5 sm:border-l sm:border-line">
              <Calendar class="size-4 shrink-0 text-ink-muted" aria-hidden="true" />
              <span class="sr-only">Fecha</span>
              <select :value="fecha" class="min-h-11 w-full cursor-pointer border-none bg-transparent pr-6 text-sm text-ink focus:outline-none escritorio:min-h-0" @change="emit('update:fecha', $event.target.value)">
                <option value="">Cualquier fecha</option>
                <option value="hoy">Hoy</option>
                <option value="semana">Esta semana</option>
                <option value="mes">Este mes</option>
              </select>
            </label>
            <label v-if="ciudades.length" class="flex items-center gap-2 rounded-xl px-3 py-2.5 sm:border-l sm:border-line">
              <MapPin class="size-4 shrink-0 text-ink-muted" aria-hidden="true" />
              <span class="sr-only">Ciudad</span>
              <select :value="ciudad" class="min-h-11 w-full max-w-[11rem] cursor-pointer border-none bg-transparent pr-6 text-sm text-ink focus:outline-none escritorio:min-h-0" @change="emit('update:ciudad', $event.target.value)">
                <option value="">Todas las ciudades</option>
                <option v-for="c in ciudades" :key="c" :value="c">{{ c }}</option>
              </select>
            </label>
          </div>
          <button type="submit" class="btn-primary mt-2 w-full px-6 py-3 text-sm">Buscar eventos</button>
        </form>
      </div>

      <!-- Evento destacado -->
      <router-link
        v-if="destacado"
        :to="{ name: 'EventoLanding', params: { id: destacado.id } }"
        data-testid="evento-destacado"
        class="group relative block overflow-hidden rounded-3xl bg-night-1 shadow-lift ring-1 ring-white/10 focus-visible:outline-offset-4"
      >
        <img :src="destacado.imagen_url" alt="" class="aspect-[4/3] w-full object-cover transition-transform duration-700 group-hover:scale-105" @error="$event.target.style.display = 'none'" />
        <div class="absolute inset-0 bg-gradient-to-t from-night-0 via-night-0/60 to-transparent" aria-hidden="true"></div>
        <div class="absolute inset-x-0 bottom-0 p-5 sm:p-6">
          <span class="badge bg-white/15 text-white ring-1 ring-white/30 backdrop-blur">Evento destacado · {{ etiquetaDe(destacado.categoria) }}</span>
          <h2 class="mt-3 text-2xl font-black leading-tight tracking-tight text-balance sm:text-3xl">{{ destacado.titulo }}</h2>
          <p v-if="destacado.subtitulo" class="mt-1 text-sm text-indigo-100/90">{{ destacado.subtitulo }}</p>
          <ul class="mt-3 space-y-1 text-sm text-indigo-100">
            <li v-if="lugar" class="flex items-center gap-2"><Building2 class="size-4 shrink-0" aria-hidden="true" />{{ lugar }}</li>
            <li class="flex items-center gap-2"><Calendar class="size-4 shrink-0" aria-hidden="true" />{{ formatFechaHora(destacado.fecha_hora) }}</li>
          </ul>
          <div class="mt-4 flex flex-wrap items-center gap-3">
            <span class="btn-cta px-5 py-2.5 text-sm"><Ticket class="size-4" aria-hidden="true" /> Comprar boletos</span>
            <span class="rounded-xl px-4 py-2.5 text-sm font-semibold text-white ring-1 ring-white/40">Ver detalles</span>
            <span v-if="destacado.precio_desde" class="ml-auto text-sm text-indigo-100">Desde <strong class="text-lg text-white">{{ formatMxn(destacado.precio_desde, { sinCentavos: true }) }}</strong></span>
          </div>
        </div>
      </router-link>
    </div>
  </section>
</template>
