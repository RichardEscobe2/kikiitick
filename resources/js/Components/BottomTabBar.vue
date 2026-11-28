<script setup>
import { computed } from 'vue';
import { pestanaActiva, pestanasPara } from '../config/navMovil';
import { useAuth } from '../composables/useAuth';

/** Barra de navegación nativa por rol (solo móvil y app). Las pantallas con barra de acción propia usan `meta.sinBarra`. */
const auth = useAuth();
const pestanas = computed(() => pestanasPara(auth.isAuthenticated.value, auth.userRole?.value));
const ruta = (r) => r?.path ?? (r?.name === 'Home' ? '/' : '');
</script>

<template>
  <nav
    v-if="!$route?.meta?.sinBarra"
    aria-label="Navegación móvil"
    data-testid="barra-inferior"
    class="fixed inset-x-0 bottom-0 z-40 flex items-stretch border-t border-line/60 bg-surface/85 pb-[env(safe-area-inset-bottom)] backdrop-blur-md print:hidden escritorio:hidden"
  >
    <router-link
      v-for="p in pestanas"
      :key="p.to"
      :to="p.to"
      :aria-current="pestanaActiva(pestanas, ruta($route)) === p.to ? 'page' : undefined"
      class="flex min-h-16 min-w-11 flex-1 flex-col items-center justify-center gap-0.5 px-1 text-[11px] font-semibold transition-colors"
      :class="pestanaActiva(pestanas, ruta($route)) === p.to ? 'text-brand-text' : 'text-ink-muted'"
    >
      <span class="flex h-7 w-12 items-center justify-center rounded-full transition-colors" :class="pestanaActiva(pestanas, ruta($route)) === p.to ? 'bg-brand-soft' : ''">
        <component :is="p.icon" class="size-5" aria-hidden="true" />
      </span>
      <span class="max-w-full truncate">{{ p.label }}</span>
    </router-link>
  </nav>
</template>
