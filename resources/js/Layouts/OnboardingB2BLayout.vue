<script setup>
import { useRoute } from 'vue-router';
import Navbar from '../Components/Navbar.vue';
import BottomTabBar from '../Components/BottomTabBar.vue';
import Footer from '../Components/Footer.vue';
import BannerReservaActiva from '../Components/reserva/BannerReservaActiva.vue';
import StepperHorizontal from '../Components/ui/StepperHorizontal.vue';

const PASOS_SOLICITUD = [
  { clave: 'datos', label: 'Datos fiscales' },
  { clave: 'recintos', label: 'Recintos y planos' },
  { clave: 'cotizacion', label: 'Cotización y contrato' },
];

const route = useRoute();
</script>

<template>
  <!-- Alta de organizador (B2B): misma barra de marca que el sitio público (logo, navegación y menú de cuenta),
       con el avance de la solicitud en 3 pasos justo debajo. -->
  <div data-layout="onboarding" class="flex min-h-screen flex-col bg-canvas">
    <Navbar />
    <BannerReservaActiva />
    <div v-if="route.meta.pasoSolicitud" class="border-b border-line/60 bg-surface" data-testid="avance-solicitud">
      <div class="mx-auto max-w-5xl px-4 py-4">
        <StepperHorizontal :pasos="PASOS_SOLICITUD" :actual="route.meta.pasoSolicitud" />
      </div>
    </div>

    <main class="mx-auto flex w-full max-w-5xl flex-1 flex-col px-4 py-8">
      <router-view />
    </main>

    <div class="con-barra-inferior" aria-hidden="true" />
    <Footer />
    <BottomTabBar />
  </div>
</template>
