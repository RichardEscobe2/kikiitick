<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { Compass, Plus, Wallet } from 'lucide-vue-next';
import { useAuth } from '../composables/useAuth';
import { useEsMovil } from '../composables/useDispositivo';
import { useOrganizadorTour } from '../composables/useOrganizadorTour';
import MenuCuenta from './layout/MenuCuenta.vue';
import BarraSuperior from './movil/BarraSuperior.vue';
import BrandLogo from './ui/BrandLogo.vue';
import NotificacionesMenu from './ui/NotificacionesMenu.vue';
import ThemeToggle from './ui/ThemeToggle.vue';

/**
 * Navbar corporativo único (todos los layouts): marca a la izquierda; a la derecha el interruptor de tema y,
 * según haya sesión, «Iniciar sesión / Crear cuenta» o el menú de cuenta con las opciones del rol (solo escritorio).
 * Sin buscador (el de la cartelera vive en el Hero de Home) y sin fila de enlaces: la navegación del rol está
 * en el menú de cuenta (la barra de herramientas solo existe en Operación en sitio).
 */
const { isAuthenticated, userRole } = useAuth();
const esMovil = useEsMovil();
const tour = useOrganizadorTour();

// Móvil: la vista puede declarar su acción principal (`meta.accionMovil`) para no gastar una fila propia.
const route = useRoute();
const accion = computed(() => {
  const a = route?.meta?.accionMovil;

  return esMovil.value && a && (!a.roles || a.roles.includes(userRole?.value)) ? a : null;
});
</script>

<template>
  <header class="sticky top-0 z-40 border-b border-line/70 bg-surface/90 pt-[env(safe-area-inset-top)] backdrop-blur-md">
    <div class="mx-auto flex h-14 max-w-7xl items-center gap-2 px-4 sm:px-6 md:h-16 lg:px-8">
      <BarraSuperior v-if="esMovil" />
      <router-link v-else to="/" class="shrink-0" aria-label="KikiiTick, inicio"><BrandLogo /></router-link>

      <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
        <router-link v-if="accion" :to="{ name: accion.ruta }" data-testid="accion-barra" :aria-label="accion.nombre" class="h-11 gap-1 rounded-full px-3 text-sm" :class="accion.tono === 'primaria' ? 'btn-primary' : 'btn-secondary'">
          <component :is="accion.tono === 'primaria' ? Plus : Wallet" class="size-4" aria-hidden="true" /> {{ accion.etiqueta }}
        </router-link>
        <button
          v-if="!esMovil && userRole === 'organizador'"
          type="button"
          data-testid="relanzar-tour"
          aria-label="Guía rápida del panel de organizador"
          title="Guía rápida"
          class="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-ink-muted hover:bg-surface-low"
          @click="tour.iniciar()"
        >
          <Compass class="size-5" aria-hidden="true" />
        </button>
        <ThemeToggle />
        <NotificacionesMenu v-if="isAuthenticated" />

        <!-- En móvil la cuenta y el ingreso viven solo en la barra inferior. -->
        <template v-if="!esMovil">
          <MenuCuenta v-if="isAuthenticated" />
          <template v-else>
            <router-link to="/login" class="btn-ghost rounded-full px-4 py-2 text-sm">Iniciar sesión</router-link>
            <router-link to="/registro" class="btn-primary rounded-full px-4 py-2 text-sm">Crear cuenta</router-link>
          </template>
        </template>
      </div>
    </div>
  </header>
</template>
