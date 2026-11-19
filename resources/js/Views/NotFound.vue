<script setup>
import { SearchX } from 'lucide-vue-next';
import EmptyState from '../Components/ui/EmptyState.vue';
</script>

<template>
  <div class="mx-auto w-full max-w-xl py-16">
    <EmptyState titulo="No encontramos esa página" descripcion="Es posible que el enlace esté incompleto o que la página ya no exista." :icono="SearchX">
      <template #acciones>
        <router-link to="/" class="btn-primary px-5 py-2.5 text-sm">Ir a la cartelera</router-link>
      </template>
    </EmptyState>
  </div>
</template>
