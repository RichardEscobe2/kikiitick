<script setup>
import { precargarEnReposo } from '../utils/precarga';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { ArrowRight, Armchair, ChevronUp, ShieldCheck, Zap } from 'lucide-vue-next';
import EventCard from '../Components/EventCard.vue';
import BannerOrganizador from '../Components/home/BannerOrganizador.vue';
import CategoriaPills from '../Components/home/CategoriaPills.vue';
import HomeHero from '../Components/home/HomeHero.vue';
import ProximoItem from '../Components/home/ProximoItem.vue';
import { useApi } from '../composables/useApi';
import { useCatalogoEventos } from '../composables/useCatalogoEventos';
import { useEsMovil } from '../composables/useDispositivo';
import { useUbicacion } from '../composables/useUbicacion';

// Móvil: la ciudad es la de la cabecera (recordada); escritorio conserva su filtro propio.
const esMovil = useEsMovil();
const ubicacion = useUbicacion();
const ciudadEscritorio = ref('');
const ciudadElegida = computed({
  get: () => (esMovil.value ? ubicacion.ciudad.value : ciudadEscritorio.value),
  set: (v) => { if (esMovil.value) ubicacion.elegir(v); else ciudadEscritorio.value = v; },
});

const {
  eventos, cargando, error, cargar, etiquetaDe, busqueda, categoria, fecha, ciudad, mostrarTodos, hayMas, alternarCartelera,
  categoriasDisponibles, ciudadesDisponibles, filtrados, destacado, destacados, proximos, limpiarFiltros,
} = useCatalogoEventos(useApi(), { ciudad: ciudadElegida });

watch(eventos, (lista) => ubicacion.publicarEventos(lista), { immediate: true });

// Móvil: con filtros u orden se muestra una sola lista completa de resultados. La ciudad es contexto: filtra la portada sin cambiarla.
const orden = ref('');
const buscando = computed(() => esMovil.value && Boolean(busqueda.value || fecha.value || categoria.value || orden.value));
const resultados = computed(() => {
  const lista = [...filtrados.value];
  if (orden.value === 'precio') return lista.sort((a, b) => Number(a.precio_desde || Infinity) - Number(b.precio_desde || Infinity));

  return lista.sort((a, b) => new Date(a.fecha_hora) - new Date(b.fecha_hora));
});
const limpiarTodo = () => { limpiarFiltros(); orden.value = ''; };

const resultadosRef = ref(null);
const tituloRef = ref(null);
const sinMovimiento = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const irAResultados = () => resultadosRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });

// Al contraer la página se acorta: se devuelve al usuario al inicio de la sección para que no quede perdido más abajo.
const alternar = async () => {
  const contrayendo = mostrarTodos.value;
  alternarCartelera();
  if (!contrayendo) return;
  await nextTick();
  tituloRef.value?.scrollIntoView?.({ behavior: sinMovimiento() ? 'auto' : 'smooth', block: 'nearest' });
};

precargarEnReposo('evento');
onMounted(cargar);
</script>

<template>
  <div>
    <HomeHero
      v-model:busqueda="busqueda"
      v-model:fecha="fecha"
      v-model:ciudad="ciudad"
      :ciudades="ciudadesDisponibles"
      :destacado="cargando ? null : destacado"
      :etiqueta-de="etiquetaDe"
      v-model:categoria="categoria"
      v-model:orden="orden"
      :categorias="categoriasDisponibles"
      :total="cargando ? null : filtrados.length"
      @limpiar="limpiarTodo"
      @buscar="irAResultados"
    />

    <div ref="resultadosRef" class="mx-auto max-w-7xl px-4 py-5 sm:px-6 sm:py-12 lg:px-8 escritorio:py-12">
      <p v-if="error" role="alert" class="mb-6 rounded-r-xl border-l-4 border-red-500 bg-danger-soft p-3 text-center text-sm text-danger dark:text-rose-300">{{ error }}</p>

      <CategoriaPills v-if="categoriasDisponibles.length && !esMovil" v-model="categoria" :categorias="categoriasDisponibles" />

      <section v-if="buscando" aria-label="Resultados" data-testid="resultados-movil" class="space-y-3">
        <p class="text-sm font-semibold text-ink-muted" role="status">{{ resultados.length }} {{ resultados.length === 1 ? 'evento' : 'eventos' }}</p>
        <EventCard v-for="e in resultados" :key="e.id" :evento="e" />
        <div v-if="!resultados.length" class="card p-8 text-center">
          <p class="text-sm font-medium text-ink-muted">No se encontraron eventos con esos filtros.</p>
          <button type="button" class="btn-primary mt-3 min-h-11 px-5 text-sm" @click="limpiarTodo">Limpiar filtros</button>
        </div>
      </section>

      <!-- Eventos destacados -->
      <section v-if="!buscando" class="mt-2 escritorio:mt-10" aria-labelledby="titulo-destacados">
        <div class="mb-6 flex items-end justify-between gap-3">
          <h2 id="titulo-destacados" ref="tituloRef" class="scroll-mt-20 text-2xl font-extrabold tracking-tight text-ink">Eventos destacados</h2>
          <button
            v-if="hayMas"
            type="button"
            data-testid="alternar-cartelera"
            class="flex shrink-0 cursor-pointer items-center gap-1 text-sm font-bold text-brand-text hover:underline"
            :aria-expanded="mostrarTodos"
            aria-controls="rejilla-destacados"
            @click="alternar"
          >
            {{ mostrarTodos ? 'Ver menos' : 'Ver toda la cartelera' }}
            <component :is="mostrarTodos ? ChevronUp : ArrowRight" class="size-4" aria-hidden="true" />
          </button>
        </div>

        <div v-if="cargando" class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3" data-testid="esqueleto-cartelera" role="status">
          <span class="sr-only">Cargando la cartelera…</span>
          <div v-for="n in 3" :key="n" class="overflow-hidden rounded-2xl bg-surface shadow-card" aria-hidden="true">
            <div class="brillo h-44 bg-surface-low" />
            <div class="space-y-3 p-4"><div class="brillo h-4 w-3/4 rounded bg-surface-low" /><div class="brillo h-3 w-1/2 rounded bg-surface-low" /><div class="brillo h-8 w-1/3 rounded-xl bg-surface-low" /></div>
          </div>
        </div>
        <div v-else-if="destacados.length" id="rejilla-destacados" class="aparece grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
          <EventCard v-for="e in destacados" :key="e.id" :evento="e" />
        </div>
        <div v-else-if="!destacado" class="rounded-2xl border border-dashed border-line bg-surface py-16 text-center">
          <p class="text-base font-medium text-ink-muted">No se encontraron eventos con esos filtros.</p>
          <button type="button" class="mt-3 cursor-pointer rounded-xl bg-brand-soft px-4 py-2 text-sm font-semibold text-brand-text transition-colors hover:bg-brand-soft/70" @click="limpiarFiltros">
            Limpiar filtros
          </button>
        </div>
      </section>

      <!-- Próximos eventos -->
      <section v-if="proximos.length && !buscando" class="mt-8 escritorio:mt-14" aria-labelledby="titulo-proximos">
        <h2 id="titulo-proximos" class="mb-6 text-2xl font-extrabold tracking-tight text-ink">Próximos eventos</h2>
        <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
          <ProximoItem v-for="e in proximos" :key="e.id" :evento="e" />
        </div>
      </section>
    </div>

    <!-- Por qué elegir KikiiTick: solo lo que el producto hace hoy -->
    <section class="hidden border-t border-line/50 bg-surface escritorio:block" aria-labelledby="titulo-porque">
      <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 sm:py-16 lg:px-8">
        <h2 id="titulo-porque" class="mx-auto mb-10 max-w-2xl text-center text-2xl font-extrabold tracking-tight text-ink sm:text-3xl">¿Por qué elegir KikiiTick?</h2>
        <div class="grid grid-cols-1 gap-6 sm:grid-cols-3">
          <div class="px-4 text-center">
            <div class="mx-auto mb-4 flex size-12 items-center justify-center rounded-2xl bg-brand-soft text-brand-text"><ShieldCheck class="size-6" aria-hidden="true" /></div>
            <h3 class="text-base font-bold text-ink">Pago seguro</h3>
            <p class="mt-1.5 text-sm leading-relaxed text-ink-muted">El pago se procesa en Mercado Pago, con tarjeta o en efectivo en OXXO. KikiiTick nunca recibe ni guarda los datos de tu tarjeta.</p>
          </div>
          <div class="px-4 text-center">
            <div class="mx-auto mb-4 flex size-12 items-center justify-center rounded-2xl bg-brand-soft text-brand-text"><Zap class="size-6" aria-hidden="true" /></div>
            <h3 class="text-base font-bold text-ink">Boleto digital con QR</h3>
            <p class="mt-1.5 text-sm leading-relaxed text-ink-muted">Tu código QR queda listo en cuanto se confirma el pago. Lo encuentras siempre en «Mis boletos», sin filas ni impresiones.</p>
          </div>
          <div class="px-4 text-center">
            <div class="mx-auto mb-4 flex size-12 items-center justify-center rounded-2xl bg-brand-soft text-brand-text"><Armchair class="size-6" aria-hidden="true" /></div>
            <h3 class="text-base font-bold text-ink">Elige tu butaca</h3>
            <p class="mt-1.5 text-sm leading-relaxed text-ink-muted">Ves en el mapa del recinto qué asientos están libres y los apartamos por unos minutos mientras pagas.</p>
          </div>
        </div>
      </div>
    </section>

    <BannerOrganizador />
  </div>
</template>
