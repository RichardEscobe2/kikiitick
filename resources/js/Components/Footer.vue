<template>
  <footer id="footer" class="bg-night-0 text-gray-300 mt-auto">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-sm">
      <div class="flex items-center gap-2">
        <span class="flex size-7 items-center justify-center rounded-lg bg-brand text-white" aria-hidden="true"><Ticket class="size-4" /></span>
        <span class="font-black text-white tracking-tight">Kikii<span class="text-indigo-300">Tick</span></span>
      </div>
      <nav class="flex flex-wrap justify-center gap-x-6 gap-y-2 text-xs font-semibold" aria-label="Pie de página">
        <router-link to="/" class="hover:text-white transition-colors">Explorar eventos</router-link>
        <router-link to="/mis-boletos" class="hover:text-white transition-colors">Mis boletos</router-link>
        <router-link to="/solicitud/nueva" class="hover:text-white transition-colors">Vende con nosotros</router-link>
      </nav>
      <p class="text-xs">© {{ anioActual }} KikiiTick · Pagos con Mercado Pago</p>
    </div>
  </footer>
</template>

<script setup>
import { Ticket } from 'lucide-vue-next';

const anioActual = new Date().getFullYear();
</script>
