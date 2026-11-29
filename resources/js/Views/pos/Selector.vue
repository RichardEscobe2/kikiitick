<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { MapPin, Receipt, Search, TriangleAlert } from 'lucide-vue-next';
import EmptyState from '../../Components/ui/EmptyState.vue';
import SelectorVista from '../../Components/ui/SelectorVista.vue';
import EventoVenta from '../../Components/pos/EventoVenta.vue';
import { useVistaGuardada } from '../../composables/useVistaGuardada';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { onKeydownNombre, sanearNombre } from '../../composables/useSaneoFormulario';

const router = useRouter();
const api = useApi();
const { user } = useAuth();
const ctx = ref(null);
const busqueda = ref('');
const cargando = ref(true);
const error = ref('');
const vista = useVistaGuardada('kikiitick_pos_view');
const vender = (id) => router.push({ name: 'POSVenta', params: { id } });

const filtrados = computed(() => {
  const q = busqueda.value.trim().toLowerCase();
  return (ctx.value?.eventos ?? []).filter((e) => !q || `${e.titulo} ${e.recinto.nombre}`.toLowerCase().includes(q));
});
const porRecinto = computed(() => {
  const g = {};
  for (const e of filtrados.value) (g[e.recinto.nombre] ??= []).push(e);
  return g;
});

onMounted(async () => {
  try { ctx.value = await api.get('/api/pos/contexto', { silencioso: true }); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
});
</script>

<template>
  <div class="mx-auto w-full max-w-5xl space-y-5 px-4 py-5">
    <Esqueleto v-if="cargando" texto="Cargando eventos…" class="py-16 text-center text-sm text-ink-muted" />
    <div v-else-if="error" class="card p-8 text-center"><TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" /><p role="alert" class="text-sm text-ink-muted">{{ error }}</p></div>

    <template v-else>
      <div class="flex flex-wrap items-center justify-between gap-2">
        <p v-if="ctx.taquilla" data-testid="taquilla" class="text-sm text-ink-muted">Caja <strong class="text-ink">{{ ctx.taquilla.nombre }}</strong> · {{ ctx.taquilla.recinto.nombre }}</p>
        <router-link v-if="user?.rol === 'vendedor'" :to="{ name: 'POSMisVentas' }" data-testid="ir-mis-ventas" class="btn-ghost px-3 py-2 text-sm"><Receipt class="size-4" aria-hidden="true" /> Mis ventas de hoy</router-link>
      </div>
      <div class="flex items-center gap-2">
      <div class="relative min-w-0 flex-1">
        <label for="busq" class="sr-only">Buscar evento o recinto</label>
        <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-muted" aria-hidden="true" />
        <input id="busq" v-model="busqueda" class="field text-ellipsis pl-9" placeholder="Buscar evento o recinto" @keydown="onKeydownNombre" @input="busqueda = sanearNombre(busqueda)" />
      </div>
      <SelectorVista v-model="vista" />
      </div>

      <div v-if="!filtrados.length" class="card"><EmptyState titulo="No hay eventos para vender" descripcion="Solo aparecen los eventos publicados de tu organizador." /></div>
      <section v-for="(evs, recinto) in porRecinto" :key="recinto" :aria-label="recinto">
        <h2 class="mb-2 flex items-center gap-1.5 text-sm font-bold text-ink"><MapPin class="size-4" aria-hidden="true" /> {{ recinto }}</h2>
        <ul :key="vista" class="aparece grid" :class="vista === 'lista' ? 'grid-cols-1 gap-3 sm:grid-cols-2' : 'grid-cols-2 gap-2.5 escritorio:grid-cols-3 escritorio:gap-4'">
          <EventoVenta v-for="e in evs" :key="e.id" :evento="e" :vista="vista" @vender="vender(e.id)" />
        </ul>
      </section>
    </template>
  </div>
</template>
