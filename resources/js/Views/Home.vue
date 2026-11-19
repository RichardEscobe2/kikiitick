<template>
  <div>
    <!-- ============================== HERO ============================== -->
    <section class="relative overflow-hidden bg-gradient-to-br from-slate-950 via-indigo-950 to-slate-900 text-white">
      <!-- Halos decorativos (evitan depender de una foto externa/subida): evocan el
           ambiente de luces de concierto del mockup sin un asset de imagen real. -->
      <div class="pointer-events-none absolute -top-24 -left-16 w-80 h-80 bg-fuchsia-600/30 rounded-full blur-3xl"></div>
      <div class="pointer-events-none absolute top-10 right-0 w-96 h-96 bg-indigo-500/30 rounded-full blur-3xl"></div>
      <div class="pointer-events-none absolute bottom-0 left-1/3 w-72 h-72 bg-sky-500/20 rounded-full blur-3xl"></div>

      <div class="relative max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 pt-14 pb-24 sm:pt-20 sm:pb-32 text-center">
        <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight leading-tight text-balance">
          Tu próximo momento inolvidable empieza aquí
        </h1>

        <!-- BUSCADOR FLOTANTE -->
        <div class="mt-8 sm:mt-10 max-w-3xl mx-auto bg-surface rounded-2xl sm:rounded-full shadow-2xl p-2 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-0 text-left">
          <div class="flex items-center flex-1 min-w-0 px-3 py-2 sm:py-2.5">
            <svg class="w-4 h-4 text-ink-muted shrink-0 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input
              v-model="busqueda"
              type="text"
              placeholder="Buscar artistas, eventos o recintos..."
              class="w-full bg-transparent border-none text-sm text-ink placeholder:text-ink-muted focus:outline-none focus:ring-0"
              @keyup.enter="irAResultados"
            />
          </div>

          <div class="hidden sm:block w-px h-6 bg-line"></div>

          <div class="relative flex items-center px-3 py-2 sm:py-2.5 shrink-0">
            <svg class="w-4 h-4 text-ink-muted shrink-0 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            </svg>
            <select
              v-model="fechaSeleccionada"
              class="bg-transparent border-none text-sm text-ink focus:outline-none focus:ring-0 cursor-pointer pr-6"
            >
              <option value="">Fecha</option>
              <option value="hoy">Hoy</option>
              <option value="semana">Esta semana</option>
              <option value="mes">Este mes</option>
            </select>
          </div>

          <div class="hidden sm:block w-px h-6 bg-line"></div>

          <div class="relative flex items-center px-3 py-2 sm:py-2.5 shrink-0">
            <svg class="w-4 h-4 text-ink-muted shrink-0 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
            <select
              v-model="recintoSeleccionado"
              class="bg-transparent border-none text-sm text-ink focus:outline-none focus:ring-0 cursor-pointer pr-6 max-w-[140px]"
            >
              <option value="">Ubicación</option>
              <option v-for="r in recintosDisponibles" :key="r" :value="r">{{ r }}</option>
            </select>
          </div>

          <button
            type="button"
            @click="irAResultados"
            class="w-full sm:w-auto px-6 py-2.5 bg-brand hover:bg-brand-strong text-white font-bold text-sm rounded-xl sm:rounded-full transition-all cursor-pointer shrink-0"
          >
            Buscar
          </button>
        </div>

        <!-- Chips rápidos de fecha -->
        <div class="mt-5 flex flex-wrap justify-center gap-2" role="group" aria-label="Filtro rápido por fecha">
          <button v-for="f in fechasRapidas" :key="f.v" type="button" @click="fechaSeleccionada = (fechaSeleccionada === f.v ? '' : f.v)"
            :aria-pressed="fechaSeleccionada === f.v"
            :class="['px-3.5 py-1.5 text-xs font-bold rounded-full border transition-all cursor-pointer',
              fechaSeleccionada === f.v ? 'bg-indigo-500 border-brand text-white' : 'border-white/25 text-white/90 hover:bg-surface/10']">
            {{ f.t }}
          </button>
        </div>

        <!-- PILLS DE CATEGORÍA -->
        <div v-if="categoriasDisponibles.length > 0" class="mt-6 flex flex-wrap justify-center gap-2">
          <button
            type="button"
            @click="categoriaSeleccionada = ''"
            :class="[
              'px-4 py-1.5 text-xs sm:text-sm font-semibold rounded-full transition-all cursor-pointer',
              categoriaSeleccionada === '' ? 'bg-surface text-brand-text' : 'bg-surface/10 text-white hover:bg-surface/20'
            ]"
          >
            Todas
          </button>
          <button
            v-for="cat in categoriasDisponibles"
            :key="cat.valor"
            type="button"
            :aria-pressed="categoriaSeleccionada === cat.valor"
            @click="categoriaSeleccionada = cat.valor"
            :class="[
              'px-4 py-1.5 text-xs sm:text-sm font-semibold rounded-full transition-all cursor-pointer',
              categoriaSeleccionada === cat.valor ? 'bg-surface text-brand-text' : 'bg-surface/10 text-white hover:bg-surface/20'
            ]"
          >
            {{ cat.etiqueta }}
          </button>
        </div>
      </div>
    </section>

    <!-- ============================== CONTENIDO ============================== -->
    <div ref="resultadosRef" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
      <div v-if="errorMsg" role="alert" class="mb-6 p-3 bg-danger-soft border-l-4 border-red-500 text-danger dark:text-rose-300 text-sm rounded-r-xl text-center">
        {{ errorMsg }}
      </div>

      <!-- Evento destacado: el más próximo con precio -->
      <router-link v-if="destacado && !cargando" :to="{ name: 'EventoLanding', params: { id: destacado.id } }"
        class="group relative block overflow-hidden rounded-3xl bg-night-0 text-white mb-12 shadow-lift focus-visible:outline-offset-4">
        <img :src="destacado.imagen_url" :alt="''" class="absolute inset-0 w-full h-full object-cover opacity-50 group-hover:scale-105 transition-transform duration-700" @error="e => e.target.style.display = 'none'" />
        <div class="absolute inset-0 bg-gradient-to-r from-night-0 via-night-0/70 to-transparent"></div>
        <div class="relative p-6 sm:p-10 lg:p-12 max-w-2xl">
          <span class="badge bg-surface/15 text-white backdrop-blur ring-1 ring-white/30 uppercase tracking-wider"><Star class="size-3.5" aria-hidden="true" /> Destacado · {{ etiquetaDe(destacado.categoria) }}</span>
          <h2 class="mt-3 text-3xl sm:text-4xl font-black tracking-tight leading-tight text-balance">{{ destacado.titulo }}</h2>
          <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-300"><span class="inline-flex items-center gap-1"><Calendar class="size-4" aria-hidden="true" />{{ new Date(destacado.fecha_hora).toLocaleString('es-MX', { dateStyle: 'long', timeStyle: 'short' }) }}</span><span class="inline-flex items-center gap-1"><MapPin class="size-4" aria-hidden="true" />{{ destacado.teatro_nombre }}</span></p>
          <div class="mt-5 flex items-center gap-4">
            <span class="btn-cta px-6 py-3 text-sm">Ver boletos</span>
            <span v-if="destacado.precio_desde" class="text-sm text-gray-300">Desde <strong class="text-white text-lg">${{ Number(destacado.precio_desde).toLocaleString('es-MX') }}</strong> MXN</span>
          </div>
        </div>
      </router-link>

      <section>
        <div class="flex items-end justify-between gap-3 mb-6">
          <div>
            <p class="eyebrow">Sugeridos para ti</p>
            <h2 class="text-2xl font-extrabold text-ink tracking-tight mt-0.5">Eventos Destacados</h2>
          </div>
          <button
            v-if="!mostrarTodos && eventosFiltrados.length > 4"
            type="button"
            @click="mostrarTodos = true"
            class="text-sm font-bold text-brand-text hover:underline shrink-0 flex items-center gap-1 cursor-pointer"
          >
            Ver todos
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
            </svg>
          </button>
        </div>

        <div v-if="cargando" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
          <div v-for="n in 4" :key="n" class="h-80 rounded-2xl bg-surface-low animate-pulse"></div>
        </div>

        <div
          v-else-if="eventosFiltrados.length > 0"
          class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6"
        >
          <EventCard
            v-for="evento in (mostrarTodos ? eventosFiltrados : eventosFiltrados.slice(0, 4))"
            :key="evento.id"
            :evento="evento"
          />
        </div>

        <div v-else class="text-center py-16 bg-surface rounded-2xl border border-dashed border-line">
          <p class="text-ink-muted text-base font-medium">No se encontraron eventos con esos filtros.</p>
          <button
            @click="limpiarFiltros"
            class="mt-3 px-4 py-2 bg-brand-soft text-brand-text font-semibold rounded-xl text-sm hover:bg-brand-soft transition-colors cursor-pointer"
          >
            Limpiar filtros
          </button>
        </div>
      </section>

      <!-- ============================== PRÓXIMOS EVENTOS ============================== -->
      <!-- Mismo dataset que "Destacados" (no hay un flag "destacado" real en eventos,
           ver migración) — para no repetir las mismas 4 tarjetas dos veces, esta
           sección muestra el resto del listado, ya ordenado por fecha_hora desde el
           backend, en un carrusel horizontal para variar del grid de arriba. -->
      <section v-if="eventosProximos.length > 0" class="mt-14">
        <div class="mb-6">
          <p class="eyebrow">No te los pierdas</p>
          <h2 class="text-2xl font-extrabold text-ink tracking-tight mt-0.5">Próximos Eventos</h2>
        </div>

        <div class="flex gap-6 overflow-x-auto snap-x snap-mandatory pb-2 -mx-4 px-4 sm:mx-0 sm:px-0">
          <div
            v-for="evento in eventosProximos"
            :key="evento.id"
            class="w-[85%] sm:w-[calc(50%-12px)] lg:w-[calc(25%-18px)] shrink-0 snap-start"
          >
            <EventCard :evento="evento" />
          </div>
        </div>
      </section>
    </div>

    <!-- ============================== POR QUÉ ELEGIR KIKIITICK ============================== -->
    <section class="bg-surface border-t border-line/50">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 sm:py-16">
        <div class="text-center max-w-2xl mx-auto mb-10">
          <h2 class="text-2xl sm:text-3xl font-extrabold text-ink tracking-tight">Por Qué Elegir KikiiTick</h2>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
          <!-- Compra Segura 100% -->
          <div class="text-center px-4">
            <div class="w-12 h-12 rounded-2xl bg-brand-soft text-brand-text flex items-center justify-center mx-auto mb-4">
              <ShieldCheck class="w-6 h-6" aria-hidden="true" />
            </div>
            <h3 class="text-base font-bold text-ink">Compra Segura 100%</h3>
            <p class="text-sm text-ink-muted mt-1.5 leading-relaxed">
              El pago se procesa directo en Mercado Pago — KikiiTick nunca recibe ni almacena los datos de tu tarjeta.
            </p>
          </div>

          <!-- Boletos Digitales Instantáneos -->
          <div class="text-center px-4">
            <div class="w-12 h-12 rounded-2xl bg-brand-soft text-brand-text flex items-center justify-center mx-auto mb-4">
              <Zap class="w-6 h-6" aria-hidden="true" />
            </div>
            <h3 class="text-base font-bold text-ink">Boletos Digitales Instantáneos</h3>
            <p class="text-sm text-ink-muted mt-1.5 leading-relaxed">
              Tu código QR de acceso queda listo apenas se confirma el pago — sin filas ni impresiones.
            </p>
          </div>

          <!-- Mapa de asientos -->
          <div class="text-center px-4">
            <div class="w-12 h-12 rounded-2xl bg-brand-soft text-brand-text flex items-center justify-center mx-auto mb-4">
              <Armchair class="w-6 h-6" aria-hidden="true" />
            </div>
            <h3 class="text-base font-bold text-ink">Elige tu asiento</h3>
            <p class="text-sm text-ink-muted mt-1.5 leading-relaxed">
              Ves en el mapa qué butacas están libres y las reservas por 5 minutos mientras pagas.
            </p>
          </div>
        </div>
      </div>
    </section>

    <!-- ============================== ORGANIZADORES ============================== -->
    <section class="bg-brand">
      <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-14 text-center">
        <h2 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight">¿Tienes un recinto o produces eventos?</h2>
        <p class="text-indigo-100 text-sm mt-3 max-w-xl mx-auto">
          Solicita acceso como organizador: recibes una cotización por recinto, vendes en línea y en taquilla y controlas el acceso con QR.
        </p>
        <router-link to="/solicitud/nueva" class="mt-6 inline-flex items-center justify-center rounded-xl bg-white px-6 py-3 text-sm font-bold text-brand-strong hover:bg-indigo-50">
          Solicitar acceso como organizador
        </router-link>
      </div>
    </section>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import { Armchair, Calendar, MapPin, ShieldCheck, Star, Zap } from 'lucide-vue-next';
import EventCard from '../Components/EventCard.vue';
import { useApi } from '../composables/useApi';

const api = useApi();
const eventos = ref([]);
const catalogo = ref([]); // categorías oficiales: GET /api/catalogos
const cargando = ref(true);
const errorMsg = ref('');

const route = useRoute();
const busqueda = ref(String(route.query.q || ''));
watch(() => route.query.q, (q) => { busqueda.value = String(q || ''); });
const categoriaSeleccionada = ref('');
const fechaSeleccionada = ref('');
const recintoSeleccionado = ref('');
const mostrarTodos = ref(false);

const fechasRapidas = [{ v: 'hoy', t: 'Hoy' }, { v: 'semana', t: 'Esta semana' }, { v: 'mes', t: 'Este mes' }];
const resultadosRef = ref(null);

const cargarEventos = async () => {
  cargando.value = true;
  try {
    eventos.value = (await api.get('/api/eventos', { silencioso: true })) || [];
  } catch (error) {
    errorMsg.value = 'No se pudieron cargar los eventos. Intenta recargar la página.';
  } finally {
    cargando.value = false;
  }
};

const cargarCatalogo = async () => {
  try {
    catalogo.value = (await api.get('/api/catalogos', { silencioso: true })).categorias ?? [];
  } catch {
    catalogo.value = []; // sin catálogo se usan las categorías que traen los propios eventos
  }
};

const etiquetaDe = (valor) => catalogo.value.find((c) => c.valor === valor)?.etiqueta ?? valor;

// Chips = categorías del catálogo oficial que tienen al menos un evento (en el orden del catálogo).
const categoriasDisponibles = computed(() => {
  const presentes = new Set(eventos.value.map((e) => e.categoria).filter(Boolean));
  const delCatalogo = catalogo.value.filter((c) => presentes.has(c.valor));
  const sinCatalogo = [...presentes].filter((v) => !catalogo.value.some((c) => c.valor === v)).map((v) => ({ valor: v, etiqueta: v }));

  return [...delCatalogo, ...sinCatalogo];
});

// "Ubicación" filtra por recinto (nombre del teatro): teatro_ubicacion es texto
// libre de dirección (ej. "Av Chimalhuacan s/n") y como filtro de navegación
// generaría demasiadas opciones poco útiles — el nombre del recinto es lo mismo
// que ya se muestra en cada tarjeta, así que es la granularidad más consistente.
const recintosDisponibles = computed(() => {
  const recintos = eventos.value.map(e => e.teatro_nombre).filter(Boolean);
  return [...new Set(recintos)];
});

const dentroDelRangoFecha = (fechaHoraStr) => {
  if (!fechaSeleccionada.value) return true;
  const fechaEvento = new Date(fechaHoraStr);
  const ahora = new Date();
  const limites = { hoy: 1, semana: 7, mes: 30 };
  const dias = limites[fechaSeleccionada.value] ?? Infinity;
  const limiteSuperior = new Date(ahora);
  limiteSuperior.setDate(limiteSuperior.getDate() + dias);
  return fechaEvento >= ahora && fechaEvento <= limiteSuperior;
};

const eventosFiltrados = computed(() => {
  return eventos.value.filter(evento => {
    const query = busqueda.value.toLowerCase().trim();
    const coincideTexto =
      !query ||
      evento.titulo?.toLowerCase().includes(query) ||
      evento.descripcion?.toLowerCase().includes(query) ||
      evento.teatro_nombre?.toLowerCase().includes(query);

    const coincideCategoria = !categoriaSeleccionada.value || evento.categoria === categoriaSeleccionada.value;
    const coincideRecinto = !recintoSeleccionado.value || evento.teatro_nombre === recintoSeleccionado.value;
    const coincideFecha = dentroDelRangoFecha(evento.fecha_hora);

    return coincideTexto && coincideCategoria && coincideRecinto && coincideFecha;
  });
});

// Complemento de "Destacados": el resto del listado filtrado, ya ordenado por
// fecha_hora desde el backend. Si "Ver todos" ya expandió Destacados a la
// lista completa, esta sección queda vacía a propósito (v-if en el template) —
// no tendría sentido repetir lo mismo dos veces.
const destacado = computed(() => eventosFiltrados.value.find(e => e.precio_desde && e.imagen_url) || null);
const eventosProximos = computed(() => (mostrarTodos.value ? [] : eventosFiltrados.value.slice(4)));

const limpiarFiltros = () => {
  busqueda.value = '';
  categoriaSeleccionada.value = '';
  fechaSeleccionada.value = '';
  recintoSeleccionado.value = '';
};

const irAResultados = () => {
  resultadosRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

onMounted(() => {
  cargarEventos();
  cargarCatalogo();
});
</script>
