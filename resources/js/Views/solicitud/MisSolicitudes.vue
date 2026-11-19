<script setup>
import { onMounted, ref } from 'vue';
import { FileText, TriangleAlert } from 'lucide-vue-next';
import EmptyState from '../../Components/ui/EmptyState.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useApi } from '../../composables/useApi';

const api = useApi();
const lista = ref([]);
const cargando = ref(true);
const error = ref('');
const fecha = (f) => (f ? new Date(f).toLocaleDateString('es-MX', { dateStyle: 'long' }) : '');

onMounted(async () => {
  try {
    lista.value = await api.get('/api/solicitudes-organizador', { silencioso: true });
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
});
</script>

<template>
  <div class="mx-auto w-full max-w-3xl space-y-5">
    <header class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-2xl font-black text-ink">Mis solicitudes</h1>
      <router-link :to="{ name: 'SolicitudNueva' }" class="btn-primary px-4 py-2 text-sm">Nueva solicitud</router-link>
    </header>

    <p v-if="cargando" role="status" class="py-16 text-center text-sm text-ink-muted">Cargando tus solicitudes…</p>
    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <p role="alert" class="text-sm text-ink-muted">{{ error }}</p>
    </div>
    <div v-else-if="!lista.length" class="card">
      <EmptyState titulo="Aún no has enviado solicitudes" descripcion="Solicita acceso como organizador para publicar tus recintos y eventos." :icono="FileText">
        <template #acciones><router-link :to="{ name: 'SolicitudNueva' }" class="btn-primary px-4 py-2 text-sm">Solicitar acceso</router-link></template>
      </EmptyState>
    </div>
    <ul v-else class="space-y-3">
      <li v-for="s in lista" :key="s.id">
        <router-link :to="{ name: 'MiSolicitud', params: { id: s.id } }" data-testid="solicitud" class="card flex flex-wrap items-center justify-between gap-3 p-5 transition-colors hover:bg-surface-low">
          <span>
            <span class="block font-bold text-ink">{{ s.tipo_solicitud === 'ampliacion_recintos' ? 'Ampliación de recintos' : 'Alta de organizador' }} #{{ s.id }}</span>
            <span class="text-xs text-ink-muted">Enviada el {{ fecha(s.created_at) }} · {{ s.recintos?.length ?? 0 }} recinto(s)</span>
          </span>
          <StatusBadge dominio="solicitud" :valor="s.estatus" />
        </router-link>
      </li>
    </ul>
  </div>
</template>
