<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AppBreadcrumb from '../Components/layout/AppBreadcrumb.vue';
import SubNavegacion from '../Components/layout/SubNavegacion.vue';
import Navbar from '../Components/Navbar.vue';
import { AREAS, seccionesPara } from '../config/navConfig';
import { useAuth } from '../composables/useAuth';

const route = useRoute();
const { userRole } = useAuth();

// Las pestañas siguen al ÁREA de la ruta, no al rol: un admin que soporta a un organizador ve las del organizador.
const area = computed(() => route.meta.area);
const titulo = computed(() => AREAS[area.value]?.titulo ?? '');
const secciones = computed(() => seccionesPara(area.value, userRole.value));
const migas = computed(() => route.meta.migas ?? []);
// En las pantallas principales las migas repetirían el título y la pestaña activa; solo aportan en las de detalle.
const hayMigasDeDetalle = computed(() => migas.value.some((m) => m.to));
</script>

<template>
  <!-- Paneles de trabajo (administración y organizador): Navbar corporativo + sub-barra del módulo. -->
  <div data-layout="backoffice" :data-area="area" class="flex min-h-screen flex-col bg-canvas">
    <Navbar />
    <SubNavegacion :titulo="titulo" :secciones="secciones" />

    <main class="mx-auto flex w-full max-w-7xl flex-1 flex-col px-4 py-6 sm:px-6 lg:px-8">
      <AppBreadcrumb v-if="hayMigasDeDetalle" :items="migas" class="mb-4" />
      <router-view />
    </main>
  </div>
</template>
