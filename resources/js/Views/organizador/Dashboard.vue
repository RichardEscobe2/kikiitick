<script setup>
import { diaNegocio } from '../../utils/zona';
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Banknote, Building2, CalendarDays, DoorOpen, Receipt, Ticket, TrendingDown, UserRound } from 'lucide-vue-next';
import BentoGrid from '../../Components/ui/BentoGrid.vue';
import BentoKpiCard from '../../Components/ui/BentoKpiCard.vue';
import BarraProgreso from '../../Components/ui/BarraProgreso.vue';
import ControlSegmentado from '../../Components/ui/ControlSegmentado.vue';
import ResumenEjecutivo from '../../Components/organizador/ResumenEjecutivo.vue';
import DataTable from '../../Components/ui/DataTable.vue';
import EmptyState from '../../Components/ui/EmptyState.vue';
import MoneyText from '../../Components/ui/MoneyText.vue';
import { useApi } from '../../composables/useApi';
import BarraFiltros from '../../Components/movil/BarraFiltros.vue';
import FilaCompacta from '../../Components/movil/FilaCompacta.vue';
import { useEsMovil } from '../../composables/useDispositivo';
import { formatMxn } from '../../utils/format';

const api = useApi();
const f = reactive({ desde: '', hasta: '', teatro_id: '', evento_id: '' });
const teatros = ref([]);
const eventos = ref([]);
const d = ref(null);
const cargando = ref(true);
const error = ref('');

const COL_EVENTOS = [
  { key: 'titulo', label: 'Evento' }, { key: 'vendidos', label: 'Vendidos', align: 'right' },
  { key: 'capacidad_publicada', label: 'Capacidad', align: 'right' }, { key: 'tasa_ocupacion', label: 'Ocupación', align: 'right' },
];
const COL_RECINTOS = [
  { key: 'nombre', label: 'Recinto' }, { key: 'eventos', label: 'Eventos', align: 'right' },
  { key: 'vendidos', label: 'Vendidos', align: 'right' }, { key: 'tasa_ocupacion', label: 'Ocupación', align: 'right' },
];
const COL_VENDEDORES = [
  { key: 'nombre', label: 'Cajero' }, { key: 'ventas', label: 'Ventas', align: 'right' },
  { key: 'boletos', label: 'Boletos', align: 'right' }, { key: 'monto_vendido', label: 'Monto', align: 'right' },
];
const COL_ACCESO = [{ key: 'nombre', label: 'Personal de puerta' }, { key: 'validaciones', label: 'Validaciones', align: 'right' }];

const fin = computed(() => d.value?.financieros);
const sinActividad = computed(() => d.value && fin.value.ordenes === 0 && d.value.ocupacion.por_evento.length === 0);
const pct = (v) => `${Number(v ?? 0).toFixed(1)} %`;

const cargar = async () => {
  cargando.value = true;
  error.value = '';
  try {
    const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''));
    d.value = await api.get('/api/organizador/dashboard', { params, silencioso: true });
  } catch (e) {
    error.value = e.message;
    d.value = null;
  } finally {
    cargando.value = false;
  }
};
watch(f, cargar);

const esMovil = useEsMovil();

// Periodos rápidos (móvil y escritorio). El activo se deduce de las fechas, así que editarlas a mano lo desmarca.
const PERIODOS = [
  { valor: 'todo', etiqueta: 'Todo', corta: 'Todo' }, { valor: 'hoy', etiqueta: 'Hoy', corta: 'Hoy' },
  { valor: 'semana', etiqueta: 'Últimos 7 días', corta: '7 días' }, { valor: 'mes', etiqueta: 'Este mes', corta: 'Mes' },
];
const FECHAS = [{ campo: 'desde', id: 'd-des', etiqueta: 'Desde' }, { campo: 'hasta', id: 'd-has', etiqueta: 'Hasta' }];
// Los periodos se cuentan en días del negocio: se opera sobre la fecha «AAAA-MM-DD» a mediodía UTC, sin husos de por medio.
const rangoDe = (valor) => {
  if (valor === 'todo') return { desde: '', hasta: '' };
  const hasta = diaNegocio();
  const dia = new Date(`${hasta}T12:00:00Z`);
  if (valor === 'semana') dia.setUTCDate(dia.getUTCDate() - 6);
  if (valor === 'mes') dia.setUTCDate(1);

  return { desde: dia.toISOString().slice(0, 10), hasta };
};
const elegido = ref('todo');
const coincide = (valor) => { const r = rangoDe(valor); return r.desde === f.desde && r.hasta === f.hasta; };
// «Hoy» y «Este mes» dan las mismas fechas el día 1: manda el que se tocó.
const periodo = computed(() => (coincide(elegido.value) ? elegido.value : PERIODOS.find((p) => coincide(p.valor))?.valor ?? ''));
const elegirPeriodo = (valor) => { elegido.value = valor; Object.assign(f, rangoDe(valor)); };
const hayFiltros = computed(() => Object.values(f).some((v) => v !== ''));

// Móvil: periodo en el selector rápido; fechas exactas, recinto y evento en la hoja «Filtros».
const grupos = computed(() => [
  { id: 'teatro_id', etiqueta: 'Recinto', opciones: [{ valor: '', etiqueta: 'Todos' }, ...teatros.value.map((x) => ({ valor: x.id, etiqueta: x.nombre }))] },
  { id: 'evento_id', etiqueta: 'Evento', opciones: [{ valor: '', etiqueta: 'Todos' }, ...eventos.value.map((x) => ({ valor: x.id, etiqueta: x.titulo }))] },
]);
const valores = computed(() => ({ teatro_id: f.teatro_id, evento_id: f.evento_id }));
const filtroFechas = computed(() => (f.desde || f.hasta ? 1 : 0));
const elegirFiltro = (id, v) => { f[id] = v; };
const limpiarFiltros = () => { elegido.value = 'todo'; Object.assign(f, { desde: '', hasta: '', teatro_id: '', evento_id: '' }); };

onMounted(async () => {
  const [t, e] = await Promise.allSettled([api.get('/api/organizador/teatros', { silencioso: true }), api.get('/api/organizador/eventos', { silencioso: true })]);
  teatros.value = t.status === 'fulfilled' ? t.value : [];
  eventos.value = e.status === 'fulfilled' ? e.value : [];
  cargar();
});
</script>

<template>
  <div class="min-w-0 space-y-3 escritorio:space-y-6">
    <header>
      <h1 class="titulo-pagina text-2xl font-black text-ink">Dashboard</h1>
      <p class="titulo-pagina text-sm text-ink-muted">Ventas, ocupación y rendimiento de tu operación.</p>
    </header>

    <div v-if="esMovil" class="flex items-center gap-2" data-testid="filtros-movil">
      <ControlSegmentado class="min-w-0 flex-1" etiqueta="Periodo" :model-value="periodo" :opciones="PERIODOS.map((p) => ({ valor: p.valor, etiqueta: p.corta }))" @update:model-value="elegirPeriodo" />
      <BarraFiltros :grupos="grupos" :valores="valores" :extra="filtroFechas" @cambiar="elegirFiltro" @limpiar="limpiarFiltros">
        <div class="grid grid-cols-2 gap-3">
          <div class="min-w-0"><label for="m-des" class="mb-1 block text-xs font-bold uppercase text-ink-muted">Desde</label><input id="m-des" v-model="f.desde" type="date" class="field min-w-0" /></div>
          <div class="min-w-0"><label for="m-has" class="mb-1 block text-xs font-bold uppercase text-ink-muted">Hasta</label><input id="m-has" v-model="f.hasta" type="date" class="field min-w-0" /></div>
        </div>
      </BarraFiltros>
    </div>

    <form v-else class="card space-y-3 p-4" role="search" data-testid="barra-control" @submit.prevent="cargar">
      <div class="flex flex-wrap items-center gap-2" data-testid="fila-periodo">
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="Periodo rápido">
          <button v-for="p in PERIODOS" :key="p.valor" type="button" :data-periodo="p.valor" :aria-pressed="periodo === p.valor" class="h-10 cursor-pointer rounded-xl px-3 text-xs font-semibold transition-colors" :class="periodo === p.valor ? 'bg-brand text-white' : 'bg-surface-low text-ink hover:bg-brand-soft'" @click="elegirPeriodo(p.valor)">{{ p.etiqueta }}</button>
        </div>
        <div class="flex flex-wrap gap-2">
          <label v-for="c in FECHAS" :key="c.campo" :for="c.id" class="flex h-10 items-center gap-1.5 rounded-xl border border-line bg-surface px-3 focus-within:border-brand focus-within:ring-2 focus-within:ring-brand/30">
            <CalendarDays class="hidden size-4 shrink-0 text-ink-muted xl:block" aria-hidden="true" />
            <span class="text-xs font-semibold text-ink-muted">{{ c.etiqueta }}:</span>
            <input :id="c.id" v-model="f[c.campo]" type="date" class="w-[8.25rem] border-0 bg-transparent p-0 text-sm text-ink [color-scheme:light] focus:outline-none dark:[color-scheme:dark]" />
          </label>
        </div>
        <button type="button" data-testid="limpiar" class="ml-auto h-10 cursor-pointer text-sm font-semibold text-brand-text hover:underline disabled:cursor-default disabled:text-ink-muted disabled:no-underline disabled:opacity-60" :disabled="!hayFiltros" @click="limpiarFiltros">Limpiar filtros</button>
      </div>
      <div class="grid grid-cols-12 items-end gap-3" data-testid="fila-seleccion">
        <div class="col-span-5 min-w-0"><label for="d-rec" class="mb-1 block text-xs font-semibold text-ink">Recinto</label>
          <select id="d-rec" v-model="f.teatro_id" class="field h-10 min-w-0 text-ellipsis py-0"><option value="">Todos</option><option v-for="t in teatros" :key="t.id" :value="t.id">{{ t.nombre }}</option></select></div>
        <div class="col-span-5 min-w-0"><label for="d-eve" class="mb-1 block text-xs font-semibold text-ink">Evento</label>
          <select id="d-eve" v-model="f.evento_id" class="field h-10 min-w-0 text-ellipsis py-0"><option value="">Todos</option><option v-for="e in eventos" :key="e.id" :value="e.id">{{ e.titulo }}</option></select></div>
        <div class="col-span-2"><button type="submit" class="btn-primary h-10 w-full px-3 py-0 text-sm" :disabled="cargando">Actualizar</button></div>
      </div>
    </form>

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>
    <Esqueleto v-if="cargando" siempre tipo="panel" texto="Calculando indicadores…" class="py-10 text-center text-sm text-ink-muted" />

    <div v-else-if="sinActividad" class="card">
      <EmptyState titulo="Aún no hay ventas en este periodo" descripcion="Cuando publiques un evento y se venda el primer boleto, aquí verás tus indicadores." :icono="Ticket">
        <template #acciones><router-link :to="{ name: 'OrganizadorEventos' }" class="btn-primary px-4 py-2 text-sm">Ir a eventos</router-link></template>
      </EmptyState>
    </div>

    <template v-else-if="d">
      <ResumenEjecutivo v-if="esMovil" :datos="d" data-tour="kpis" />
      <template v-else>
      <div data-tour="kpis" class="space-y-3 escritorio:space-y-6">
      <BentoGrid>
        <BentoKpiCard etiqueta="Ingresos brutos" :valor="formatMxn(fin.ingresos_brutos)" :icono="Banknote" tono="brand" />
        <BentoKpiCard etiqueta="Ingreso neto" :valor="formatMxn(fin.ingreso_neto)" ayuda="Sin comisiones de la plataforma" :icono="Banknote" tono="ok" />
        <BentoKpiCard etiqueta="Comisiones de la plataforma" :valor="formatMxn(fin.comisiones_plataforma)" :icono="Receipt" />
        <BentoKpiCard etiqueta="Boletos vendidos" :valor="fin.boletos" :ayuda="`${fin.ordenes} órdenes`" :icono="Ticket" />
        <BentoKpiCard etiqueta="Ticket promedio" :valor="formatMxn(fin.ticket_promedio)" />
        <BentoKpiCard etiqueta="Ocupación global" :valor="pct(d.ocupacion.tasa_global)" :ayuda="`${d.ocupacion.vendidos} de ${d.ocupacion.capacidad_publicada} butacas`" />
      </BentoGrid>

      <section class="grid min-w-0 gap-4 sm:grid-cols-2" aria-labelledby="t-canales">
        <h2 id="t-canales" class="sr-only">Ventas por canal</h2>
        <article class="card p-5" data-testid="canal-online"><p class="text-sm font-bold text-ink">Ventas en línea</p><p class="text-xs text-ink-muted">{{ fin.canales.online.boletos }} boletos · {{ fin.canales.online.ordenes }} órdenes</p><p class="mt-1 text-xl font-black text-ink"><MoneyText :valor="fin.canales.online.total" /></p></article>
        <article class="card p-5" data-testid="canal-taquilla"><p class="text-sm font-bold text-ink">Taquilla</p><p class="text-xs text-ink-muted">{{ fin.canales.taquilla.boletos }} boletos · {{ fin.canales.taquilla.ordenes }} órdenes · sin comisión</p><p class="mt-1 text-xl font-black text-ink"><MoneyText :valor="fin.canales.taquilla.total" /></p></article>
      </section>
      </div>

      <section class="card space-y-3 p-5" aria-labelledby="t-perd" data-testid="perdidas">
        <h2 id="t-perd" class="flex items-center gap-2 text-sm font-bold text-ink"><TrendingDown class="size-4" aria-hidden="true" /> Pérdidas y oportunidad</h2>
        <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
          <div><dt class="text-xs text-ink-muted">Ventas canceladas</dt><dd class="font-semibold text-ink">{{ d.perdidas.ventas_canceladas.ordenes }} · <MoneyText :valor="d.perdidas.ventas_canceladas.monto" /></dd></div>
          <div><dt class="text-xs text-ink-muted">Pagos fallidos</dt><dd class="font-semibold text-ink">{{ d.perdidas.ventas_fallidas.ordenes }} · <MoneyText :valor="d.perdidas.ventas_fallidas.monto" /></dd></div>
          <div><dt class="text-xs text-ink-muted">Reservas expiradas</dt><dd class="font-semibold text-ink">{{ d.perdidas.reservas_expiradas.total }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Aforo no vendido</dt><dd class="font-semibold text-ink">{{ d.perdidas.aforo_no_vendido.boletos }} boletos · <MoneyText :valor="d.perdidas.aforo_no_vendido.monto_potencial" /></dd></div>
        </dl>
        <p class="text-sm text-ink-muted">Costo de oportunidad total: <MoneyText :valor="d.perdidas.costo_oportunidad_total" class="font-bold text-ink" /></p>
      </section>
      </template>

      <h2 v-if="esMovil" class="px-1 text-sm font-bold text-ink">Ocupación por evento</h2>
      <DataTable titulo="Ocupación por evento" :columnas="COL_EVENTOS" :filas="d.ocupacion.por_evento" clave-fila="evento_id" vacio-titulo="Sin eventos en el periodo">
        <template #fila-movil="{ fila }">
          <FilaCompacta :titulo="fila.titulo" :subtitulo="`${fila.vendidos} de ${fila.capacidad_publicada} butacas vendidas`" :icono="Ticket"><template #valor>{{ pct(fila.tasa_ocupacion) }}</template><template #pie><BarraProgreso :valor="fila.tasa_ocupacion" :etiqueta="`Ocupación de ${fila.titulo}`" /></template></FilaCompacta>
        </template>
        <template #celda-tasa_ocupacion="{ valor }">{{ pct(valor) }}</template>
      </DataTable>
      <h2 v-if="esMovil" class="px-1 text-sm font-bold text-ink">Ocupación por recinto</h2>
      <DataTable titulo="Ocupación por recinto" :columnas="COL_RECINTOS" :filas="d.ocupacion.por_recinto" clave-fila="teatro_id" vacio-titulo="Sin recintos">
        <template #fila-movil="{ fila }">
          <FilaCompacta :titulo="fila.nombre" :subtitulo="`${fila.eventos} ${fila.eventos === 1 ? 'evento' : 'eventos'} · ${fila.vendidos} vendidos`" :icono="Building2"><template #valor>{{ pct(fila.tasa_ocupacion) }}</template><template #pie><BarraProgreso :valor="fila.tasa_ocupacion" :etiqueta="`Ocupación de ${fila.nombre}`" /></template></FilaCompacta>
        </template>
        <template #celda-tasa_ocupacion="{ valor }">{{ pct(valor) }}</template>
      </DataTable>

      <section class="grid gap-4 lg:grid-cols-2" aria-label="Personal">
        <DataTable titulo="Ventas por cajero" :columnas="COL_VENDEDORES" :filas="d.personal.vendedores" clave-fila="vendedor_id" vacio-titulo="Sin cajeros registrados">
          <template #fila-movil="{ fila }">
            <FilaCompacta :titulo="fila.nombre" :subtitulo="`${fila.ventas} ventas · ${fila.boletos} boletos`" :icono="UserRound"><template #valor><MoneyText :valor="fila.monto_vendido" :mostrar-moneda="false" /></template></FilaCompacta>
          </template>
          <template #celda-monto_vendido="{ valor }"><MoneyText :valor="valor" /></template>
        </DataTable>
        <DataTable titulo="Validaciones del personal de puerta" :columnas="COL_ACCESO" :filas="d.personal.acceso" clave-fila="usuario_id" vacio-titulo="Sin personal de puerta registrado">
          <template #fila-movil="{ fila }">
            <FilaCompacta :titulo="fila.nombre" subtitulo="Boletos validados en puerta" :icono="DoorOpen"><template #valor>{{ fila.validaciones }}</template></FilaCompacta>
          </template>
        </DataTable>
      </section>
    </template>
  </div>
</template>
