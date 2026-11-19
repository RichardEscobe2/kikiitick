<template>
  <footer id="footer" class="bg-ink-950 text-ink-muted mt-auto">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-sm">
      <div class="flex items-center gap-2">
        <span class="w-7 h-7 rounded-lg bg-gradient-to-br from-indigo-500 to-violet-600 text-white flex items-center justify-center text-sm" aria-hidden="true">🎟</span>
        <span class="font-black text-white tracking-tight">Kikii<span class="text-indigo-400">Tick</span></span>
      </div>
      <nav class="flex flex-wrap justify-center gap-x-6 gap-y-2 text-xs font-semibold" aria-label="Pie de página">
        <router-link to="/" class="hover:text-white transition-colors">Explorar eventos</router-link>
        <router-link to="/mis-boletos" class="hover:text-white transition-colors">Mis boletos</router-link>
        <router-link to="/registro-organizador" class="hover:text-white transition-colors">Vende con nosotros</router-link>
      </nav>
      <p class="text-xs">© {{ anioActual }} KikiiTick · Pagos seguros con Mercado Pago</p>
    </div>
  </footer>
</template>

<script setup>
const anioActual = new Date().getFullYear();
</script>
