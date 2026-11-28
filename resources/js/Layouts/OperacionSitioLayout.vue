<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { Wifi, WifiOff } from 'lucide-vue-next';
import SubNavegacion from '../Components/layout/SubNavegacion.vue';
import Navbar from '../Components/Navbar.vue';
import BottomTabBar from '../Components/BottomTabBar.vue';
import { seccionesPara } from '../config/navConfig';
import { useAuth } from '../composables/useAuth';
import { useOnline } from '../composables/useOnline';

const route = useRoute();
const { userRole } = useAuth();
const { enLinea } = useOnline();

// Herramientas de sitio que el rol puede usar (mismos roles que autoriza el backend).
const herramientas = computed(() => seccionesPara('sitio', userRole.value));
</script>

<template>
  <!-- Operación en el recinto (taquilla y puerta): mismo Navbar que el resto del sitio; la sub-barra nombra la
       herramienta y muestra el estado de la conexión, que el operador necesita a la vista. -->
  <div data-layout="sitio" class="flex min-h-screen flex-col bg-canvas">
    <Navbar />
    <!-- Con una sola herramienta no hay a dónde cambiar: el título ya dice dónde está el operador. -->
    <SubNavegacion :titulo="route.meta.titulo" :secciones="herramientas" como-h1 etiqueta-nav="Herramientas de sitio">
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
    </SubNavegacion>

    <main class="flex flex-1 flex-col" :class="route.meta.sinBarra ? '' : 'con-barra-inferior'">
      <router-view />
    </main>
    <BottomTabBar />
  </div>
</template>
