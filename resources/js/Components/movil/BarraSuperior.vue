<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowLeft } from 'lucide-vue-next';
import SelectorUbicacion from './SelectorUbicacion.vue';
import { homeParaRol } from '../../config/navConfig';
import { pestanaActiva, pestanasPara } from '../../config/navMovil';
import { useAuth } from '../../composables/useAuth';

/** Parte izquierda de la barra superior en móvil: ubicación en la portada; en el resto, título de la vista y, en subvistas, «Regresar». */
const route = useRoute();
const router = useRouter();
const { isAuthenticated, userRole } = useAuth();

const esSubvista = computed(() => route.path !== '/' && !pestanasPara(isAuthenticated.value, userRole.value).some((p) => p.to === route.path));
const titulo = computed(() => route.meta.tituloMovil ?? route.meta.titulo ?? route.meta.migas?.at(-1)?.label ?? 'KikiiTick');

// Sin historial (enlace directo) se vuelve a la pestaña que contiene la pantalla.
const regresar = () => {
  if (window.history.state?.back) router.back();
  else router.push(pestanaActiva(pestanasPara(isAuthenticated.value, userRole.value), route.path) ?? homeParaRol(userRole.value));
};
</script>

<template>
  <SelectorUbicacion v-if="route.path === '/'" />
  <div v-else class="flex min-w-0 flex-1 items-center gap-1">
    <button v-if="esSubvista" type="button" data-testid="regresar" aria-label="Regresar" class="-ml-2 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-ink active:bg-surface-low" @click="regresar">
      <ArrowLeft class="size-5" aria-hidden="true" />
    </button>
    <p class="truncate text-lg font-black text-ink" data-testid="titulo-movil">{{ titulo }}</p>
  </div>
</template>
