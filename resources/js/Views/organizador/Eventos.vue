<script setup>
import { onMounted, ref } from 'vue';
import { BarChart3, Pencil, Plus, Settings2, Trash2 } from 'lucide-vue-next';
import ConfirmModal from '../../Components/ui/ConfirmModal.vue';
import EmptyState from '../../Components/ui/EmptyState.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useApi } from '../../composables/useApi';
import { useToast } from '../../composables/useToast';

const api = useApi();
const toast = useToast();
const eventos = ref([]);
const cargando = ref(true);
const error = ref('');
const aEliminar = ref(null);
const aFinalizar = ref(null);
const trabajando = ref(false);
const fecha = (f) => new Date(f).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });

const cargar = async () => {
  try { eventos.value = await api.get('/api/organizador/eventos', { silencioso: true }); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
};
const ejecutar = async (fn, ok) => {
  trabajando.value = true;
  try { await fn(); toast.exito(ok); await cargar(); } catch (e) { toast.error(e.message); } finally { trabajando.value = false; aEliminar.value = null; aFinalizar.value = null; }
};
const eliminar = () => ejecutar(() => api.del(`/api/organizador/eventos/${aEliminar.value.id}`, { silencioso: true }), 'Evento eliminado.');
const finalizar = () => ejecutar(() => api.patch(`/api/organizador/eventos/${aFinalizar.value.id}/estatus`, { estatus: 'finalizado' }, { silencioso: true }), 'Evento finalizado.');
// RN-14: con butacas reservadas o vendidas no se elimina (y el servidor lo vuelve a verificar).
const bloqueado = (e) => (e.resumen?.butacas_comprometidas ?? 0) > 0;

onMounted(cargar);
</script>

<template>
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div><h1 class="text-2xl font-black text-ink">Eventos</h1><p class="text-sm text-ink-muted">Crea, configura y publica tus eventos.</p></div>
      <router-link :to="{ name: 'EventoNuevo' }" class="btn-primary px-4 py-2 text-sm"><Plus class="size-4" aria-hidden="true" /> Nuevo evento</router-link>
    </header>

    <p v-if="error" role="alert" class="text-sm text-danger dark:text-rose-300">{{ error }}</p>
    <p v-if="cargando" role="status" class="py-10 text-center text-sm text-ink-muted">Cargando eventos…</p>
    <div v-else-if="!eventos.length && !error" class="card"><EmptyState titulo="Aún no tienes eventos" descripcion="Crea tu primer evento sobre uno de tus recintos." /></div>

    <ul v-else class="space-y-3">
      <li v-for="e in eventos" :key="e.id" data-testid="evento" class="card flex flex-wrap items-center justify-between gap-4 p-5">
        <div class="min-w-0">
          <p class="flex items-center gap-2 font-bold text-ink"><span class="truncate">{{ e.titulo }}</span> <StatusBadge dominio="evento" :valor="e.estatus" /></p>
          <p class="text-xs text-ink-muted">{{ e.teatro?.nombre }} · {{ fecha(e.fecha_hora) }} · {{ e.resumen.zonas }} zona(s) · {{ e.resumen.butacas }} butacas<template v-if="e.resumen.butacas_sin_zona"> ({{ e.resumen.butacas_sin_zona }} sin zona)</template></p>
          <p v-if="bloqueado(e)" data-testid="bloqueo" class="mt-1 text-xs font-semibold text-amber-700 dark:text-amber-300">{{ e.resumen.butacas_comprometidas }} butacas reservadas o vendidas: no se puede eliminar.</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <router-link v-if="e.estatus === 'borrador'" :to="{ name: 'EventoZonas', params: { id: e.id } }" class="btn-ghost px-3 py-1.5 text-xs"><Settings2 class="size-4" aria-hidden="true" /> Configurar</router-link>
          <router-link v-if="e.estatus !== 'finalizado'" :to="{ name: 'EventoEditar', params: { id: e.id } }" class="btn-ghost px-3 py-1.5 text-xs" :aria-label="`Editar ${e.titulo}`"><Pencil class="size-4" aria-hidden="true" /> Editar</router-link>
          <router-link :to="{ name: 'OrganizadorVentasEvento', params: { id: e.id } }" class="btn-ghost px-3 py-1.5 text-xs"><BarChart3 class="size-4" aria-hidden="true" /> Ventas</router-link>
          <button v-if="e.estatus === 'activo'" type="button" class="btn-ghost px-3 py-1.5 text-xs" @click="aFinalizar = e">Finalizar</button>
          <button type="button" class="btn-ghost px-3 py-1.5 text-xs" :disabled="bloqueado(e)" :aria-label="`Eliminar ${e.titulo}`" @click="aEliminar = e"><Trash2 class="size-4" aria-hidden="true" /></button>
        </div>
      </li>
    </ul>

    <ConfirmModal :model-value="!!aEliminar" titulo="¿Eliminar evento?" :mensaje="`Se eliminará «${aEliminar?.titulo}» y su configuración.`" confirmar="Eliminar" tono="danger" :cargando="trabajando" @update:model-value="(v) => { if (!v) aEliminar = null; }" @confirm="eliminar" />
    <ConfirmModal :model-value="!!aFinalizar" titulo="¿Finalizar evento?" mensaje="Dejará de estar a la venta." confirmar="Finalizar" :cargando="trabajando" @update:model-value="(v) => { if (!v) aFinalizar = null; }" @confirm="finalizar" />
  </div>
</template>
