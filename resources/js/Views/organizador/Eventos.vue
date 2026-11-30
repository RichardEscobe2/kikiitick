<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { LayoutGrid, List, MapPin, Plus, Search } from 'lucide-vue-next';
import EventoCard from '../../Components/organizador/EventoCard.vue';
import ConfirmModal from '../../Components/ui/ConfirmModal.vue';
import EmptyState from '../../Components/ui/EmptyState.vue';
import { useApi } from '../../composables/useApi';
import { ESTATUS_FILTRO, useFiltroEventos } from '../../composables/useFiltroEventos';
import { useToast } from '../../composables/useToast';
import BarraFiltros from '../../Components/movil/BarraFiltros.vue';
import { useEsMovil } from '../../composables/useDispositivo';

const api = useApi();
const esMovil = useEsMovil();
const VISTAS = [{ valor: 'lista', etiqueta: 'Vista de filas', icono: List }, { valor: 'cuadricula', etiqueta: 'Vista de cuadrícula', icono: LayoutGrid }];
const gruposFiltro = [{ id: 'estatus', etiqueta: 'Estado', opciones: ESTATUS_FILTRO.map(([valor, etiqueta]) => ({ valor, etiqueta })) }];
const toast = useToast();
const route = useRoute();
const router = useRouter();
const eventos = ref([]);
const cargando = ref(true);
const error = ref('');
const aEliminar = ref(null);
const aFinalizar = ref(null);
const aCancelar = ref(null);
const errorCancelar = ref('');
const trabajando = ref(false);
// Búsqueda y estatus viven en la URL (se conservan al volver de editar); la vista, en localStorage.
const { q, estatus, vista, filtrados, grupos, hayFiltros, limpiar } = useFiltroEventos(eventos, { query: route.query, reemplazar: (query) => router.replace({ query }) });

const cargar = async () => {
  try { eventos.value = await api.get('/api/organizador/eventos', { silencioso: true }); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
};
const ejecutar = async (fn, ok) => {
  trabajando.value = true;
  try { await fn(); toast.exito(ok); await cargar(); } catch (e) { toast.error(e.message); } finally { trabajando.value = false; aEliminar.value = null; aFinalizar.value = null; }
};
const eliminar = () => ejecutar(() => api.del(`/api/organizador/eventos/${aEliminar.value.id}`, { silencioso: true }), 'Evento eliminado.');
const finalizar = () => ejecutar(() => api.patch(`/api/organizador/eventos/${aFinalizar.value.id}/estatus`, { estatus: 'finalizado' }, { silencioso: true }), 'Evento finalizado.');

// Cancelar es irreversible: pide el motivo (llega a los compradores) y muestra qué se devolvió.
const cancelarEvento = async (motivo) => {
  trabajando.value = true;
  errorCancelar.value = '';
  try {
    const { resumen } = await api.post(`/api/organizador/eventos/${aCancelar.value.id}/cancelar`, { motivo }, { silencioso: true });
    const mostrador = resumen.reembolsos_mostrador ? ` ${resumen.reembolsos_mostrador} venta(s) de taquilla se devuelven en mostrador.` : '';
    toast.exito(`Evento cancelado: ${resumen.ordenes_reembolso} orden(es) en línea por reembolsar.${mostrador}`);
    aCancelar.value = null;
    await cargar();
  } catch (e) {
    errorCancelar.value = e.errores?.motivo?.[0] || e.message;
  } finally {
    trabajando.value = false;
  }
};

onMounted(cargar);
</script>

<template>
  <div class="space-y-3 escritorio:space-y-6">
    <!-- En móvil el título y «Nuevo» viven en la barra superior. -->
    <h1 v-if="esMovil" class="sr-only">Eventos</h1>
    <header v-else class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="text-2xl font-black text-ink">Eventos</h1><p class="text-sm text-ink-muted">Crea, configura y publica tus eventos.</p></div>
      <router-link :to="{ name: 'EventoNuevo' }" class="btn-primary px-4 py-2 text-sm"><Plus class="size-4" aria-hidden="true" /> Nuevo evento</router-link>
    </header>

    <p v-if="error" role="alert" class="text-sm text-danger dark:text-rose-300">{{ error }}</p>
    <Esqueleto v-if="cargando" texto="Cargando eventos…" class="py-10 text-center text-sm text-ink-muted" />
    <div v-else-if="!eventos.length && !error" class="card"><EmptyState titulo="Aún no tienes eventos" descripcion="Crea tu primer evento sobre uno de tus recintos." /></div>

    <template v-else-if="eventos.length">
      <div v-if="esMovil" data-testid="barra-eventos">
        <BarraFiltros v-model:busqueda="q" etiqueta="Buscar" :grupos="gruposFiltro" :valores="{ estatus }" :total="filtrados.length" :unidad="['evento', 'eventos']" @cambiar="(_, v) => (estatus = v)" @limpiar="limpiar">
          <template #acciones>
            <div class="flex shrink-0 rounded-2xl border border-line/60 bg-surface" role="radiogroup" aria-label="Vista">
              <button v-for="o in VISTAS" :key="o.valor" type="button" role="radio" :aria-checked="vista === o.valor" :aria-label="o.etiqueta" :data-testid="`vista-${o.valor}`" class="flex h-[46px] w-11 cursor-pointer items-center justify-center rounded-2xl" :class="vista === o.valor ? 'bg-brand text-white' : 'text-ink-muted'" @click="vista = o.valor"><component :is="o.icono" class="size-5" aria-hidden="true" /></button>
            </div>
          </template>
        </BarraFiltros>
      </div>
      <div v-else class="flex flex-wrap items-end gap-3" role="search" data-testid="barra-eventos">
        <div class="relative min-w-0 flex-1 basis-56">
          <label for="ev-q" class="sr-only">Buscar por título o recinto</label>
          <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-muted" aria-hidden="true" />
          <input id="ev-q" v-model="q" type="search" class="field pl-9" placeholder="Buscar por título o recinto" maxlength="80" data-testid="buscar-eventos" />
        </div>
        <div class="inline-flex rounded-xl border border-line p-1" role="group" aria-label="Filtrar por estatus">
          <button v-for="[v, etiqueta] in ESTATUS_FILTRO" :key="v" type="button" :aria-pressed="estatus === v" :data-testid="`estatus-${v || 'todos'}`" :class="['min-h-11 rounded-lg px-3 py-1.5 text-xs font-semibold escritorio:min-h-0', estatus === v ? 'bg-brand text-white' : 'text-ink-muted hover:text-ink']" @click="estatus = v">{{ etiqueta }}</button>
        </div>
        <div class="inline-flex rounded-xl border border-line p-1" role="radiogroup" aria-label="Vista">
          <button type="button" role="radio" :aria-checked="vista === 'lista'" aria-label="Vista de lista" data-testid="vista-lista" :class="['flex min-h-11 min-w-11 items-center justify-center rounded-lg px-2.5 py-1.5 escritorio:min-h-0 escritorio:min-w-0', vista === 'lista' ? 'bg-brand text-white' : 'text-ink-muted hover:text-ink']" @click="vista = 'lista'"><List class="size-4" aria-hidden="true" /></button>
          <button type="button" role="radio" :aria-checked="vista === 'cuadricula'" aria-label="Vista de cuadrícula" data-testid="vista-cuadricula" :class="['flex min-h-11 min-w-11 items-center justify-center rounded-lg px-2.5 py-1.5 escritorio:min-h-0 escritorio:min-w-0', vista === 'cuadricula' ? 'bg-brand text-white' : 'text-ink-muted hover:text-ink']" @click="vista = 'cuadricula'"><LayoutGrid class="size-4" aria-hidden="true" /></button>
        </div>
      </div>
      <p role="status" class="sr-only" data-testid="n-eventos">{{ filtrados.length }} {{ filtrados.length === 1 ? 'evento' : 'eventos' }}</p>

      <div v-if="!filtrados.length" class="card" data-testid="sin-resultados">
        <EmptyState titulo="Ningún evento coincide" descripcion="Prueba con otra búsqueda o quita los filtros.">
          <template #acciones><button v-if="hayFiltros" type="button" class="btn-primary px-4 py-2 text-sm" @click="limpiar">Limpiar filtros</button></template>
        </EmptyState>
      </div>

      <section v-for="g in grupos" :key="g.recinto" class="space-y-3" data-testid="grupo-recinto" :aria-label="`Eventos en ${g.recinto}`">
        <h2 class="flex items-center gap-2 text-sm font-bold text-ink"><MapPin class="size-4 text-brand-text" aria-hidden="true" /> {{ g.recinto }} <span class="font-normal text-ink-muted" data-testid="contador-grupo">· {{ g.eventos.length }} {{ g.eventos.length === 1 ? 'evento' : 'eventos' }}</span></h2>
        <ul class="aparece" data-tour="eventos-lista" :key="vista" :class="vista === 'lista' ? 'space-y-3' : esMovil ? 'grid grid-cols-2 gap-3' : 'grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3'">
          <EventoCard v-for="e in g.eventos" :key="e.id" :evento="e" :vista="vista" @eliminar="(ev) => (aEliminar = ev)" @finalizar="(ev) => (aFinalizar = ev)" @cancelar="(ev) => { errorCancelar = ''; aCancelar = ev; }" />
        </ul>
      </section>
    </template>

    <ConfirmModal :model-value="!!aEliminar" titulo="¿Eliminar evento?" :mensaje="`Se eliminará «${aEliminar?.titulo}» y su configuración.`" confirmar="Eliminar" tono="danger" :cargando="trabajando" @update:model-value="(v) => { if (!v) aEliminar = null; }" @confirm="eliminar" />
    <ConfirmModal :model-value="!!aFinalizar" titulo="¿Finalizar evento?" mensaje="Dejará de estar a la venta." confirmar="Finalizar" :cargando="trabajando" @update:model-value="(v) => { if (!v) aFinalizar = null; }" @confirm="finalizar" />
    <ConfirmModal :model-value="!!aCancelar" titulo="¿Cancelar el evento?" :mensaje="`«${aCancelar?.titulo}» dejará de venderse, sus boletos quedarán sin efecto, se reembolsará a quienes pagaron en línea y se avisará por correo a los compradores. No se puede deshacer.`" confirmar="Cancelar evento" cancelar="Volver" tono="danger" pedir-motivo motivo-requerido motivo-etiqueta="Motivo (se envía a los compradores)" :motivo-minimo="5" :error-externo="errorCancelar" :cargando="trabajando" @update:model-value="(v) => { if (!v) aCancelar = null; }" @confirm="cancelarEvento" />
  </div>
</template>
