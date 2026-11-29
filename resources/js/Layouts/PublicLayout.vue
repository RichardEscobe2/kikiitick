<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useEsMovil } from '../composables/useDispositivo';
import Navbar from '../Components/Navbar.vue';
import Footer from '../Components/Footer.vue';
import BottomTabBar from '../Components/BottomTabBar.vue';
import BannerReservaActiva from '../Components/reserva/BannerReservaActiva.vue';

const route = useRoute();
const esMovil = useEsMovil();
// Pantallas de app (móvil) que miden exactamente el alto visible: sus paneles se desplazan por dentro.
const fija = computed(() => Boolean(esMovil.value && route?.meta?.pantallaFija));
</script>

<template>
  <!-- Sitio de cara al cliente: cartelera, evento, cuenta y boletos. -->
  <div data-layout="public" class="flex flex-col bg-canvas transition-colors" :class="fija ? 'h-dvh overflow-hidden' : 'min-h-screen'">
    <Navbar />
    <BannerReservaActiva />

    <!-- pb-16 en móvil deja espacio a la BottomTabBar fija (se oculta en md+, mismo breakpoint). -->
    <main class="flex flex-1 flex-col" :class="[$route.meta.seccion || fija ? '' : 'con-barra-inferior', fija ? 'min-h-0' : '']">
      <router-view />
    </main>

    <Footer v-if="!fija" />
    <BottomTabBar />
  </div>
</template>
