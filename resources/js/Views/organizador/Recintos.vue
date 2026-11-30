<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { Building2, ChevronDown, ChevronRight, Pencil } from 'lucide-vue-next';
import Buscador from '../../Components/movil/Buscador.vue';
import { useEsMovil } from '../../composables/useDispositivo';
import EmptyState from '../../Components/ui/EmptyState.vue';
import MoneyText from '../../Components/ui/MoneyText.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useApi } from '../../composables/useApi';

const api = useApi();
const teatros = ref([]);
const sus = ref(null);
const cargando = ref(true);
const error = ref('');
const fecha = (f) => new Date(`${f}T00:00:00`).toLocaleDateString('es-MX', { dateStyle: 'long' });
const ESTATUS = { activa: ['Activa', 'badge-ok'], por_vencer: ['Por vencer', 'badge-warn'], vencida: ['Vencida', 'badge-danger'] };
const estatusSus = computed(() => ESTATUS[sus.value?.estatus] ?? [sus.value?.estatus, 'badge-info']);

// ───────── Móvil: suscripción plegada y lista compacta ─────────
const esMovil = useEsMovil();
const detallesSus = ref(false);
const busqueda = ref('');
const sinAcentos = (t) => String(t ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const visibles = computed(() => {
  const q = sinAcentos(busqueda.value.trim());

  return q ? teatros.value.filter((t) => sinAcentos(`${t.nombre} ${t.ubicacion} ${t.ciudad ?? ''}`).includes(q)) : teatros.value;
});
// «22 nov 2026»: cabe en una línea junto a la otra fecha.
const fechaCorta = (f) => new Date(`${f}T00:00:00`).toLocaleDateString('es-MX', { day: 'numeric', month: 'short', year: 'numeric' }).replace(/\./g, '').replace(/ de /g, ' ');
const tipoPlano = (l) => (l.tipo_escenario === 'centro' ? 'Arena 360°' : 'Frontal 2D');
const cuantos = (n, uno, varios) => `${n} ${Number(n) === 1 ? uno : varios}`;

onMounted(async () => {
  const [t, s] = await Promise.allSettled([api.get('/api/organizador/teatros', { silencioso: true }), api.get('/api/suscripcion', { silencioso: true })]);
  if (t.status === 'fulfilled') teatros.value = t.value;
  else error.value = t.reason.message;
  sus.value = s.status === 'fulfilled' ? s.value.data : null;
  cargando.value = false;
});
</script>

<template>
  <!-- Móvil y app: suscripción en una franja y una fila por recinto. «Ampliar» está en la barra superior. -->
  <div v-if="esMovil" class="space-y-3" data-testid="recintos-movil">
    <h1 class="titulo-pagina">Mis recintos</h1>

    <section v-if="sus" class="card overflow-hidden" data-testid="suscripcion" aria-label="Suscripción anual">
      <button type="button" data-testid="ver-suscripcion" class="flex min-h-14 w-full cursor-pointer items-center gap-2 px-3 py-2 text-left" :aria-expanded="detallesSus" aria-controls="detalle-suscripcion" @click="detallesSus = !detallesSus">
        <span class="min-w-0 flex-1">
          <span class="flex flex-wrap items-center gap-x-2 text-sm font-bold text-ink">Suscripción anual <span :class="estatusSus[1]">{{ estatusSus[0] }}</span></span>
          <span class="block text-xs text-ink-muted" data-testid="resumen-suscripcion">{{ cuantos(sus.dias_restantes, 'día restante', 'días restantes') }} · {{ sus.comision_porcentaje }} % de comisión</span>
        </span>
        <span class="inline-flex shrink-0 items-center gap-1 text-xs font-bold text-brand-text">{{ detallesSus ? 'Ocultar' : 'Ver detalles' }} <ChevronDown class="size-4 transition-transform" :class="detallesSus ? 'rotate-180' : ''" aria-hidden="true" /></span>
      </button>
      <dl v-if="detallesSus" id="detalle-suscripcion" class="space-y-1.5 border-t border-line/50 px-3 py-2.5 text-sm">
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Monto anual</dt><dd class="font-bold text-ink"><MoneyText :valor="sus.monto_anual" /></dd></div>
        <div class="flex items-center justify-between gap-3"><dt class="shrink-0 text-ink-muted">Vigencia</dt><dd data-testid="vigencia" class="tabular whitespace-nowrap text-xs font-medium text-ink">{{ fechaCorta(sus.vigente_desde) }} – {{ fechaCorta(sus.vigente_hasta) }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-ink-muted">Comisión por boleto</dt><dd class="font-bold text-ink">{{ sus.comision_porcentaje }} % del precio</dd></div>
      </dl>
    </section>
    <p v-else-if="!cargando" data-testid="sin-suscripcion" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">No tienes una suscripción vigente: no podrás publicar eventos.</p>

    <Esqueleto v-if="cargando" tipo="lista" texto="Cargando recintos…" />
    <p v-else-if="error" role="alert" class="text-sm text-danger dark:text-rose-300">{{ error }}</p>
    <div v-else-if="!teatros.length" class="card">
      <EmptyState titulo="Aún no tienes recintos" descripcion="Envía una solicitud para dar de alta tus recintos y su plano." :icono="Building2">
        <template #acciones><router-link :to="{ name: 'SolicitudNueva' }" class="btn-primary px-4 py-2 text-sm">Solicitar recintos</router-link></template>
      </EmptyState>
    </div>
    <template v-else>
      <h2 class="px-1 text-sm font-bold text-ink" data-testid="conteo-recintos">Tus recintos ({{ teatros.length }})</h2>
      <Buscador v-if="teatros.length > 3" v-model="busqueda" etiqueta="Buscar recinto" />
      <ul v-if="visibles.length" data-tour="recintos-lista" class="card divide-y divide-line/50 overflow-hidden">
        <li v-for="t in visibles" :key="t.id" data-testid="recinto">
          <router-link :to="{ name: 'OrganizadorEditorPlano', params: { id: t.id } }" class="flex min-h-[72px] items-center gap-3 px-3 py-2.5 active:bg-surface-low" :aria-label="`Editar plano de ${t.nombre}`">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand-text" aria-hidden="true"><Building2 class="size-5" /></span>
            <span class="min-w-0 flex-1">
              <span class="block truncate text-sm font-bold text-ink" :title="t.nombre">{{ t.nombre }}</span>
              <span class="block truncate text-xs text-ink-muted" :title="t.ubicacion">{{ t.ubicacion }}</span>
              <span class="mt-1 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] text-ink-muted">
                <template v-if="t.layout_activo"><span class="font-semibold text-ink">{{ tipoPlano(t.layout_activo) }}</span> <StatusBadge dominio="layout" :valor="t.layout_activo.estado" /></template>
                <span v-else class="font-semibold">Sin plano publicado</span>
                <span data-testid="kpi">{{ cuantos(t.butacas, 'butaca', 'butacas') }} · {{ cuantos(t.eventos_count, 'evento', 'eventos') }}</span>
              </span>
            </span>
            <span class="flex shrink-0 items-center text-xs font-bold text-brand-text" aria-hidden="true">Plano <ChevronRight class="size-4" /></span>
          </router-link>
        </li>
      </ul>
      <p v-else data-testid="sin-resultados" class="card p-6 text-center text-sm text-ink-muted">Ningún recinto coincide con «{{ busqueda }}».</p>
    </template>
  </div>

  <div v-else class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="titulo-pagina text-2xl font-black text-ink">Mis recintos</h1>
        <p class="titulo-pagina text-sm text-ink-muted">Los recintos se habilitan al aprobarse tu solicitud.</p>
      </div>
      <router-link :to="{ name: 'SolicitudNueva' }" data-tour="solicitar-ampliacion" class="btn-primary px-4 py-2 text-sm">Solicitar ampliación</router-link>
    </header>

    <section v-if="sus" class="card space-y-3 p-6" data-testid="suscripcion" aria-labelledby="t-sus">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="t-sus" class="font-bold text-ink">Suscripción anual</h2>
        <span :class="estatusSus[1]">{{ estatusSus[0] }}</span>
      </div>
      <dl class="grid gap-4 text-sm sm:grid-cols-4">
        <div><dt class="text-xs text-ink-muted">Monto anual</dt><dd class="font-bold text-ink"><MoneyText :valor="sus.monto_anual" /></dd></div>
        <div><dt class="text-xs text-ink-muted">Comisión por boleto</dt><dd class="font-bold text-ink">{{ sus.comision_porcentaje }} % del precio</dd></div>
        <div><dt class="text-xs text-ink-muted">Vigencia</dt><dd class="font-bold text-ink">{{ fecha(sus.vigente_desde) }} al {{ fecha(sus.vigente_hasta) }}</dd></div>
        <div><dt class="text-xs text-ink-muted">Días restantes</dt><dd class="font-bold text-ink">{{ sus.dias_restantes }}</dd></div>
      </dl>
    </section>
    <p v-else-if="!cargando" data-testid="sin-suscripcion" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">No tienes una suscripción vigente: no podrás publicar eventos.</p>

    <Esqueleto v-if="cargando" tipo="tarjetas" texto="Cargando recintos…" class="py-10 text-center text-sm text-ink-muted" />
    <p v-else-if="error" role="alert" class="text-sm text-danger dark:text-rose-300">{{ error }}</p>
    <div v-else-if="!teatros.length" class="card">
      <EmptyState titulo="Aún no tienes recintos" descripcion="Envía una solicitud para dar de alta tus recintos y su plano." :icono="Building2">
        <template #acciones><router-link :to="{ name: 'SolicitudNueva' }" class="btn-primary px-4 py-2 text-sm">Solicitar recintos</router-link></template>
      </EmptyState>
    </div>
    <ul v-else data-tour="recintos-lista" class="grid gap-4 md:grid-cols-2">
      <li v-for="t in teatros" :key="t.id" data-testid="recinto" class="card flex flex-col gap-3 p-5">
        <div><h2 class="font-bold text-ink">{{ t.nombre }}</h2><p class="text-xs text-ink-muted">{{ t.ubicacion }}</p></div>
        <dl class="grid grid-cols-3 gap-2 text-center text-xs">
          <div><dt class="text-ink-muted">Aforo</dt><dd class="text-base font-black text-ink">{{ t.capacidad_total }}</dd></div>
          <div><dt class="text-ink-muted">Butacas</dt><dd class="text-base font-black text-ink">{{ t.butacas }}</dd></div>
          <div><dt class="text-ink-muted">Eventos</dt><dd class="text-base font-black text-ink">{{ t.eventos_count }}</dd></div>
        </dl>
        <p class="flex items-center gap-2 text-xs text-ink-muted">
          <template v-if="t.layout_activo">Plano v{{ t.layout_activo.version }} · {{ t.layout_activo.tipo_escenario === 'centro' ? 'Arena 360°' : 'Frontal 2D' }} <StatusBadge dominio="layout" :valor="t.layout_activo.estado" /></template>
          <template v-else>Sin plano publicado</template>
        </p>
        <router-link :to="{ name: 'OrganizadorEditorPlano', params: { id: t.id } }" class="btn-ghost mt-auto px-3 py-2 text-sm"><Pencil class="size-4" aria-hidden="true" /> Editar plano</router-link>
      </li>
    </ul>
  </div>
</template>
