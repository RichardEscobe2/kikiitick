<script setup>
import BrandLogo from './BrandLogo.vue';
import CookieConsentBanner from '../privacidad/CookieConsentBanner.vue';

defineProps({
  titulo: { type: String, required: true },
  subtitulo: { type: String, default: '' },
  /** Error general del formulario (credenciales incorrectas, servidor, etc.) */
  error: { type: String, default: '' },
});
</script>

<template>
  <div class="flex flex-1 flex-col items-center justify-center px-4 py-10">
    <div class="card w-full max-w-md p-8">
      <header class="mb-6 text-center">
        <BrandLogo class="justify-center" aria-hidden="true" />
        <h1 class="mt-3 text-xl font-bold text-ink">{{ titulo }}</h1>
        <p v-if="subtitulo" class="mt-1 text-sm text-ink-muted">{{ subtitulo }}</p>
      </header>

      <p v-if="error" role="alert" class="mb-4 rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

      <slot />

      <footer v-if="$slots.pie" class="mt-6 text-center text-sm text-ink-muted"><slot name="pie" /></footer>
    </div>
    <CookieConsentBanner en-tarjeta />
  </div>
</template>
