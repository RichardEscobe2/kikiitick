<template>
  <footer id="footer" class="mt-auto hidden bg-night-0 text-gray-300 escritorio:block">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-sm">
      <BrandLogo tamano="sm" sobre-oscuro />
      <nav class="flex flex-wrap justify-center gap-x-6 gap-y-2 text-xs font-semibold" aria-label="Pie de página">
        <router-link to="/" class="hover:text-white transition-colors">Explorar eventos</router-link>
        <router-link to="/mis-boletos" class="hover:text-white transition-colors">Mis boletos</router-link>
        <router-link to="/solicitud/nueva" class="hover:text-white transition-colors">Vende con nosotros</router-link>
        <router-link to="/privacidad" data-testid="privacidad-pie" class="hover:text-white transition-colors">Aviso de privacidad</router-link>
        <button type="button" data-testid="preferencias-cookies-pie" class="cursor-pointer hover:text-white transition-colors" @click="configurar">Preferencias de cookies</button>
      </nav>
      <p class="text-xs">© {{ anioActual }} KikiiTick · Pagos con Mercado Pago</p>
    </div>
  </footer>
</template>

<script setup>
import BrandLogo from './ui/BrandLogo.vue';
import { useConsentimiento } from '../composables/useConsentimiento';

const { configurar } = useConsentimiento();

const anioActual = new Date().getFullYear();
</script>
