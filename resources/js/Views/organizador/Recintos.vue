<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { Building2, Pencil } from 'lucide-vue-next';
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

onMounted(async () => {
  const [t, s] = await Promise.allSettled([api.get('/api/organizador/teatros', { silencioso: true }), api.get('/api/suscripcion', { silencioso: true })]);
  if (t.status === 'fulfilled') teatros.value = t.value;
  else error.value = t.reason.message;
  sus.value = s.status === 'fulfilled' ? s.value.data : null;
  cargando.value = false;
});
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="titulo-pagina text-2xl font-black text-ink">Mis recintos</h1>
        <p class="titulo-pagina text-sm text-ink-muted">Los recintos se habilitan al aprobarse tu solicitud.</p>
      </div>
      <router-link :to="{ name: 'SolicitudNueva' }" class="btn-primary px-4 py-2 text-sm">Solicitar ampliación</router-link>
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
    <ul v-else class="grid gap-4 md:grid-cols-2">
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
