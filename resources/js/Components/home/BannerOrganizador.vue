<script setup>
import { ArrowRight } from 'lucide-vue-next';
</script>

<template>
  <!-- CTA B2B: lleva a la solicitud de alta. Solo describe lo que el producto hace (cotización por recinto, venta web y taquilla, acceso con QR). -->
  <section class="bg-brand" aria-labelledby="titulo-organizadores">
    <div class="mx-auto flex max-w-7xl flex-col items-start gap-6 px-4 py-12 sm:px-6 md:flex-row md:items-center md:justify-between lg:px-8">
      <div class="max-w-2xl">
        <h2 id="titulo-organizadores" class="text-2xl font-extrabold tracking-tight text-white sm:text-3xl">¿Organizas eventos? Renta KikiiTick para tu recinto</h2>
        <p class="mt-3 text-sm leading-relaxed text-indigo-100">
          Solicita acceso como organizador: recibes una cotización por recinto, vendes en línea y en taquilla, y controlas el acceso con QR.
        </p>
      </div>
      <router-link
        to="/solicitud/nueva"
        class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-white px-6 py-3 text-sm font-bold text-brand-strong transition-colors hover:bg-indigo-50"
      >
        Solicitar acceso como organizador
        <ArrowRight class="size-4" aria-hidden="true" />
      </router-link>
    </div>
  </section>
</template>
