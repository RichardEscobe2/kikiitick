<script setup>
import Navbar from '../Components/Navbar.vue';
import Footer from '../Components/Footer.vue';
import BottomTabBar from '../Components/BottomTabBar.vue';
import BannerReservaActiva from '../Components/reserva/BannerReservaActiva.vue';
</script>

<template>
  <!-- Sitio de cara al cliente: cartelera, evento, cuenta y boletos. -->
  <div data-layout="public" class="flex min-h-screen flex-col bg-canvas transition-colors">
    <Navbar />
    <BannerReservaActiva />

    <!-- pb-16 en móvil deja espacio a la BottomTabBar fija (se oculta en md+, mismo breakpoint). -->
    <main class="flex flex-1 flex-col" :class="$route.meta.seccion ? '' : 'con-barra-inferior'">
      <router-view />
    </main>

    <Footer />
    <BottomTabBar />
  </div>
</template>
