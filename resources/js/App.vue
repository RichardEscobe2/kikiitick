<template>
  <router-view />
  <QuickAuthModal />
  <CookieConsentBanner />
  <OrganizadorOnboardingTour v-if="isOrganizador" />
  <ToastHost />
</template>

<script setup>
import { onMounted, onUnmounted, watch } from 'vue';
import { useAuth } from './composables/useAuth';
import { useApi } from './composables/useApi';
import { useReserva } from './composables/useReserva';
import { useTheme } from './composables/useTheme';
import QuickAuthModal from './Components/QuickAuthModal.vue';
import ToastHost from './Components/ui/ToastHost.vue';
import CookieConsentBanner from './Components/privacidad/CookieConsentBanner.vue';
import OrganizadorOnboardingTour from './Components/organizador/OrganizadorOnboardingTour.vue';
import { sincronizarConApp } from './composables/useConsentimiento';

const { fetchUser, isAuthenticated, isOrganizador } = useAuth();
// En la app, la decisión ya se tomó en la pantalla nativa de privacidad.
sincronizarConApp();
const api = useApi();
const { sincronizar, limpiar: limpiarReserva } = useReserva();
// Aplica el tema guardado en toda la app, también en pantallas sin interruptor (antes lo hacía el router).
useTheme();

// La reserva vigente la decide el servidor: se trae al cargar con sesión y al volver a la pestaña. Sin sesión no hay reserva.
const sincronizarReserva = () => (isAuthenticated.value ? sincronizar(api) : limpiarReserva());
const alVolverAPestana = () => { if (document.visibilityState === 'visible' && isAuthenticated.value) sincronizar(api); };

// Valida la sesión activa con el servidor al cargar la app
onMounted(async () => {
  await fetchUser();
  sincronizarReserva();
  document.addEventListener('visibilitychange', alVolverAPestana);
});
onUnmounted(() => document.removeEventListener('visibilitychange', alVolverAPestana));
// Un inicio de sesión posterior (modal rápido) trae la reserva que el usuario ya tuviera; al cerrar sesión se olvida.
watch(isAuthenticated, sincronizarReserva);
</script>