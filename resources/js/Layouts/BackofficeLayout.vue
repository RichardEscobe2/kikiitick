<script setup>
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import AppBreadcrumb from '../Components/layout/AppBreadcrumb.vue';
import AppSidebar from '../Components/layout/AppSidebar.vue';
import AppTopbar from '../Components/layout/AppTopbar.vue';
import { menuPara } from '../config/navConfig';
import { useAuth } from '../composables/useAuth';

const route = useRoute();
const { user, userRole, logout } = useAuth();

// El menú sigue al ÁREA de la ruta, no al rol: un admin que soporta a un organizador ve el menú del organizador.
const area = computed(() => route.meta.area);
const grupos = computed(() => menuPara(area.value, userRole.value));
const migas = computed(() => route.meta.migas ?? []);
const menuAbierto = ref(false);
</script>

<template>
  <!-- Paneles de trabajo: administración y organizador. -->
  <div data-layout="backoffice" :data-area="area" class="flex min-h-screen bg-canvas">
    <AppSidebar :grupos="grupos" />
    <AppSidebar :grupos="grupos" movil :abierto="menuAbierto" @cerrar="menuAbierto = false" />

    <div class="flex min-w-0 flex-1 flex-col">
      <AppTopbar :usuario="user" @menu="menuAbierto = true" @salir="logout">
        <AppBreadcrumb :items="migas" />
      </AppTopbar>

      <main class="flex-1 px-4 py-6 lg:px-8">
        <router-view />
      </main>
    </div>
  </div>
</template>
