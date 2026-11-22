<script setup>
import { computed } from 'vue';
import { ChevronDown, LogOut } from 'lucide-vue-next';
import Dropdown from '../ui/Dropdown.vue';
import { ROLES_ETIQUETA, menuCuentaPara } from '../../config/navConfig';
import { useAuth } from '../../composables/useAuth';

/** Avatar + nombre/rol que abre el menú de cuenta con TODAS las opciones del rol activo y «Cerrar sesión» al final. */
const { user, userRole, logout } = useAuth();

const grupos = computed(() => menuCuentaPara(userRole.value));
const rolEtiqueta = computed(() => ROLES_ETIQUETA[userRole.value] ?? '');
const inicial = computed(() => (user.value?.nombre || 'U').trim().charAt(0).toUpperCase());
// El cajero ve en qué caja trabaja: es el dato que necesita al abrir el menú.
const caja = computed(() => (userRole.value === 'vendedor' ? (user.value?.taquilla?.nombre || 'Sin asignar') : ''));
</script>

<template>
  <Dropdown etiqueta="Menú de perfil" clase-disparador="flex cursor-pointer items-center gap-2 rounded-full py-1 pl-1 pr-2 transition-colors hover:bg-surface-low md:pr-3">
    <template #disparador="{ abierto }">
      <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-soft font-bold text-brand-text" aria-hidden="true">{{ inicial }}</span>
      <span class="hidden min-w-0 text-left leading-tight md:block">
        <span class="block max-w-40 truncate text-sm font-semibold text-ink">{{ user?.nombre || 'Usuario' }}</span>
        <span class="block text-xs text-ink-muted">{{ rolEtiqueta }}</span>
      </span>
      <ChevronDown class="hidden size-4 text-ink-muted transition-transform md:block" :class="abierto ? 'rotate-180' : ''" aria-hidden="true" />
    </template>

    <div class="flex items-center gap-3 border-b border-line/60 bg-surface-low p-3" data-testid="cuenta-cabecera">
      <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-soft font-bold text-brand-text" aria-hidden="true">{{ inicial }}</span>
      <span class="min-w-0">
        <span class="block truncate text-sm font-semibold">{{ user?.nombre || 'Usuario' }}</span>
        <span class="block text-xs text-ink-muted">{{ rolEtiqueta }}<template v-if="caja"> · Caja: {{ caja }}</template></span>
      </span>
    </div>

    <div v-for="(grupo, g) in grupos" :key="g" class="border-b border-line/60 py-1.5">
      <router-link
        v-for="item in grupo"
        :key="item.to"
        :to="item.to"
        role="menuitem"
        class="flex items-center gap-3 px-4 py-2 text-sm font-medium text-ink hover:bg-brand-soft hover:text-brand-strong focus-visible:bg-brand-soft dark:hover:text-indigo-200"
      >
        <component :is="item.icon" class="size-4 shrink-0 text-ink-muted" aria-hidden="true" />
        {{ item.label }}
      </router-link>
    </div>

    <div class="py-1.5">
      <button type="button" role="menuitem" data-testid="salir" class="flex w-full cursor-pointer items-center gap-3 px-4 py-2 text-left text-sm font-semibold text-danger hover:bg-danger-soft focus-visible:bg-danger-soft dark:text-rose-300" @click="logout">
        <LogOut class="size-4 shrink-0" aria-hidden="true" />
        Cerrar sesión
      </button>
    </div>
  </Dropdown>
</template>
