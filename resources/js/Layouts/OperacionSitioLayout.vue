<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { LogOut, Wifi, WifiOff } from 'lucide-vue-next';
import { useAuth } from '../composables/useAuth';
import { useOnline } from '../composables/useOnline';

// Herramientas de sitio y quién puede usar cada una (mismos roles que autoriza el backend).
const HERRAMIENTAS = [
  { label: 'Punto de venta', to: '/pos', roles: ['vendedor', 'organizador', 'admin'] },
  { label: 'Control de acceso', to: '/puerta', roles: ['acceso', 'organizador', 'admin'] },
];

const route = useRoute();
const { user, userRole, logout } = useAuth();
const { enLinea } = useOnline();

const herramientas = computed(() => HERRAMIENTAS.filter((h) => h.roles.includes(userRole.value)));
</script>

<template>
  <!-- Operación en el recinto (taquilla y puerta): barra compacta, zonas táctiles grandes, sin menú de sitio. -->
  <div data-layout="sitio" class="flex min-h-screen flex-col bg-canvas">
    <header class="sticky top-0 z-30 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line/60 bg-surface px-4 py-2.5">
      <span class="text-base font-black tracking-tight text-ink">Kikii<span class="text-brand">Tick</span></span>
      <h1 class="text-base font-bold text-ink">{{ route.meta.titulo }}</h1>

      <nav v-if="herramientas.length > 1" aria-label="Herramientas de sitio" class="flex gap-1">
        <router-link
          v-for="h in herramientas"
          :key="h.to"
          :to="h.to"
          class="rounded-lg px-3 py-2 text-sm font-semibold text-ink-muted hover:bg-surface-low"
          active-class="bg-brand-soft !text-brand-strong"
        >{{ h.label }}</router-link>
      </nav>
      <!-- Una sola herramienta: se lista igual para que el operador vea dónde está. -->
      <nav v-else aria-label="Herramientas de sitio" class="flex gap-1">
        <router-link v-for="h in herramientas" :key="h.to" :to="h.to" class="rounded-lg px-3 py-2 text-sm font-semibold text-ink-muted hover:bg-surface-low" active-class="bg-brand-soft !text-brand-strong">{{ h.label }}</router-link>
      </nav>

      <div class="ml-auto flex items-center gap-3">
        <p
          data-testid="conexion"
          role="status"
          class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold"
          :class="enLinea ? 'bg-success-soft text-cta' : 'bg-danger-soft text-danger'"
        >
          <Wifi v-if="enLinea" class="size-3.5" aria-hidden="true" />
          <WifiOff v-else class="size-3.5" aria-hidden="true" />
          {{ enLinea ? 'En línea' : 'Sin conexión' }}
        </p>
        <span class="hidden text-sm font-semibold text-ink sm:inline">{{ user?.nombre }}</span>
        <button type="button" data-testid="salir" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold text-ink-muted hover:bg-surface-low" @click="logout">
          <LogOut class="size-4" aria-hidden="true" />
          Salir
        </button>
      </div>
    </header>

    <main class="flex flex-1 flex-col">
      <router-view />
    </main>
  </div>
</template>
