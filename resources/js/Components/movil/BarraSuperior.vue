<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowLeft } from 'lucide-vue-next';
import BrandLogo from '../ui/BrandLogo.vue';
import { homeParaRol } from '../../config/navConfig';
import { pestanasPara } from '../../config/navMovil';
import { useAuth } from '../../composables/useAuth';

/** Parte izquierda de la barra superior en móvil: marca en las raíces de cada pestaña; «Regresar» y título en subvistas. */
const route = useRoute();
const router = useRouter();
const { isAuthenticated, userRole } = useAuth();

const esSubvista = computed(() => route.path !== '/' && !pestanasPara(isAuthenticated.value, userRole.value).some((p) => p.to === route.path));
const titulo = computed(() => route.meta.tituloMovil ?? route.meta.titulo ?? route.meta.migas?.at(-1)?.label ?? 'KikiiTick');

const regresar = () => {
  if (window.history.state?.back) router.back();
  else router.push(homeParaRol(userRole.value));
};
</script>

<template>
  <div v-if="esSubvista" class="flex min-w-0 flex-1 items-center gap-1">
    <button type="button" data-testid="regresar" aria-label="Regresar" class="-ml-2 flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-ink active:bg-surface-low" @click="regresar">
      <ArrowLeft class="size-5" aria-hidden="true" />
    </button>
    <p class="truncate text-base font-bold text-ink" data-testid="titulo-movil">{{ titulo }}</p>
  </div>
  <router-link v-else to="/" class="flex min-h-11 shrink-0 items-center" aria-label="KikiiTick, inicio"><BrandLogo /></router-link>
</template>
