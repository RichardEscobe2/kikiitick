<script setup>
import { Hammer } from 'lucide-vue-next';
import EmptyState from '../Components/ui/EmptyState.vue';
import { useAuth } from '../composables/useAuth';
import { homeParaRol } from '../config/navConfig';

const { userRole } = useAuth();
</script>

<template>
  <!-- Marcador de las pantallas que se migran en la Fase 4: ya viven en su layout y rol definitivos. -->
  <div class="mx-auto w-full max-w-xl py-10">
    <EmptyState titulo="Esta sección está en construcción" descripcion="Estamos terminando esta pantalla. Mientras tanto puedes seguir usando el resto de la plataforma." :icono="Hammer">
      <template #acciones>
        <router-link :to="homeParaRol(userRole)" class="btn-primary px-5 py-2.5 text-sm">Volver al inicio</router-link>
      </template>
    </EmptyState>
  </div>
</template>
