<script setup>
import { ZONA } from '../../utils/zona';
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { FileText, TriangleAlert } from 'lucide-vue-next';
import EmptyState from '../../Components/ui/EmptyState.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { useRutasSolicitud } from '../../composables/useRutasSolicitud';

const { enPerfil, rutas } = useRutasSolicitud();
const api = useApi();
const { user } = useAuth();
const ABIERTAS = ['pendiente_cotizacion', 'cotizada', 'en_espera_pago'];
const lista = ref([]);
const cargando = ref(true);
const error = ref('');
const abierta = computed(() => lista.value.find((s) => ABIERTAS.includes(s.estatus)) ?? null);
const etiquetaNueva = computed(() => (user.value?.rol === 'organizador' ? 'Ampliar recintos' : 'Nueva solicitud'));
const fecha = (f) => (f ? new Date(f).toLocaleDateString('es-MX', { timeZone: ZONA, dateStyle: 'long' }) : '');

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
    <header v-if="!enPerfil || (!cargando && !abierta)" class="flex flex-wrap items-center gap-3" :class="enPerfil ? 'justify-end' : 'justify-between'">
      <h1 v-if="!enPerfil" class="titulo-pagina text-2xl font-black text-ink">Mis solicitudes</h1>
      <router-link v-if="!cargando && !abierta" :to="{ name: rutas.nueva }" data-testid="nueva-solicitud" class="btn-primary px-4 py-2 text-sm">{{ etiquetaNueva }}</router-link>
    </header>

    <p v-if="abierta" data-testid="solicitud-en-proceso" role="status" class="rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-100">
      Ya tienes una solicitud en proceso.
      <router-link :to="{ name: rutas.detalle, params: { id: abierta.id } }" class="font-bold underline">Ver la solicitud #{{ abierta.id }}</router-link>
      Podrás enviar otra cuando se resuelva.
    </p>

    <Esqueleto v-if="cargando" texto="Cargando tus solicitudes…" class="py-16 text-center text-sm text-ink-muted" />
    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <p role="alert" class="text-sm text-ink-muted">{{ error }}</p>
    </div>
    <div v-else-if="!lista.length" class="card">
      <EmptyState titulo="Aún no has enviado solicitudes" descripcion="Solicita acceso como organizador para publicar tus recintos y eventos." :icono="FileText">
        <template #acciones><router-link :to="{ name: rutas.nueva }" class="btn-primary px-4 py-2 text-sm">Solicitar acceso</router-link></template>
      </EmptyState>
    </div>
    <ul v-else class="space-y-3">
      <li v-for="s in lista" :key="s.id">
        <router-link :to="{ name: rutas.detalle, params: { id: s.id } }" data-testid="solicitud" class="card flex flex-wrap items-center justify-between gap-3 p-5 transition-colors hover:bg-surface-low">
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
