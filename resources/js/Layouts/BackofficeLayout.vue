<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AppBreadcrumb from '../Components/layout/AppBreadcrumb.vue';
import Navbar from '../Components/Navbar.vue';
import BottomTabBar from '../Components/BottomTabBar.vue';

const route = useRoute();

const area = computed(() => route.meta.area);
const migas = computed(() => route.meta.migas ?? []);
// En las pantallas principales las migas repetirían el título y la sección activa; solo aportan en las de detalle.
const hayMigasDeDetalle = computed(() => migas.value.some((m) => m.to));
</script>

<template>
  <!-- Paneles de trabajo (administración y organizador): Navbar corporativo; las secciones viven en su menú de cuenta. -->
  <div data-layout="backoffice" :data-area="area" class="flex min-h-screen flex-col bg-canvas">
    <Navbar />

    <main class="mx-auto flex w-full max-w-7xl flex-1 flex-col px-4 py-6 sm:px-6 lg:px-8">
      <AppBreadcrumb v-if="hayMigasDeDetalle" :items="migas" class="mb-4" />
      <router-view />
    </main>
    <div class="con-barra-inferior" aria-hidden="true" />
    <BottomTabBar />
  </div>
</template>
