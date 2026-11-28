<script setup>
import { useAuth } from '../composables/useAuth';
import { useEsMovil } from '../composables/useDispositivo';
import MenuCuenta from './layout/MenuCuenta.vue';
import BarraSuperior from './movil/BarraSuperior.vue';
import BrandLogo from './ui/BrandLogo.vue';
import NotificacionesMenu from './ui/NotificacionesMenu.vue';
import ThemeToggle from './ui/ThemeToggle.vue';

/**
 * Navbar corporativo único (todos los layouts): marca a la izquierda; a la derecha el interruptor de tema y,
 * según haya sesión, «Iniciar sesión / Crear cuenta» o el menú de cuenta con las opciones del rol.
 * Sin buscador (el de la cartelera vive en el Hero de Home) y sin fila de enlaces: la navegación del rol está
 * en el menú de cuenta (la barra de herramientas solo existe en Operación en sitio).
 */
const { isAuthenticated } = useAuth();
const esMovil = useEsMovil();
</script>

<template>
  <header class="sticky top-0 z-40 border-b border-line/70 bg-surface/90 pt-[env(safe-area-inset-top)] backdrop-blur-md">
    <div class="mx-auto flex h-14 max-w-7xl items-center gap-2 px-4 sm:px-6 md:h-16 lg:px-8">
      <BarraSuperior v-if="esMovil" />
      <router-link v-else to="/" class="shrink-0" aria-label="KikiiTick, inicio"><BrandLogo /></router-link>

      <div class="ml-auto flex items-center gap-1 sm:gap-2">
        <ThemeToggle />
        <NotificacionesMenu v-if="isAuthenticated" />

        <MenuCuenta v-if="isAuthenticated" />
        <template v-else>
          <router-link to="/login" class="btn-ghost hidden rounded-full px-4 py-2 text-sm sm:inline-flex">Iniciar sesión</router-link>
          <router-link to="/registro" class="btn-primary hidden rounded-full px-4 py-2 text-sm sm:inline-flex">Crear cuenta</router-link>
          <router-link to="/login" class="btn-primary rounded-full px-4 py-2 text-sm sm:hidden">Ingresar</router-link>
        </template>
      </div>
    </div>
  </header>
</template>
