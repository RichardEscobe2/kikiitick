<template>
  <router-view />
  <QuickAuthModal />
  <ToastHost />
</template>

<script setup>
import { onMounted } from 'vue';
import { useAuth } from './composables/useAuth';
import { useTheme } from './composables/useTheme';
import QuickAuthModal from './Components/QuickAuthModal.vue';
import ToastHost from './Components/ui/ToastHost.vue';

const { fetchUser } = useAuth();
// Aplica el tema guardado en toda la app, también en pantallas sin interruptor (antes lo hacía el router).
useTheme();

// Valida la sesión activa con el servidor al cargar la app
onMounted(() => {
  fetchUser();
});
</script>