<script setup>
import { useRoute } from 'vue-router';
import { ArrowLeft } from 'lucide-vue-next';
import StepperHorizontal from '../Components/ui/StepperHorizontal.vue';

const PASOS_SOLICITUD = [
  { clave: 'datos', label: 'Datos fiscales' },
  { clave: 'recintos', label: 'Recintos y planos' },
  { clave: 'cotizacion', label: 'Cotización y contrato' },
];

const route = useRoute();
</script>

<template>
  <!-- Alta de organizador (B2B): solicitud en 3 pasos y seguimiento de su estado. -->
  <div data-layout="onboarding" class="flex min-h-screen flex-col bg-canvas">
    <header class="border-b border-line/60 bg-surface">
      <div class="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-4">
        <router-link to="/" class="text-lg font-black tracking-tight text-ink" aria-label="KikiiTick, ir al inicio">
          Kikii<span class="text-brand-text">Tick</span>
        </router-link>
        <p class="hidden text-sm font-semibold text-ink-muted sm:block">Alta de organizador</p>
        <router-link to="/" class="inline-flex items-center gap-1.5 text-sm font-semibold text-ink-muted hover:text-ink">
          <ArrowLeft class="size-4" aria-hidden="true" />
          Volver a explorar
        </router-link>
      </div>
      <div v-if="route.meta.pasoSolicitud" class="mx-auto max-w-5xl px-4 pb-4">
        <StepperHorizontal :pasos="PASOS_SOLICITUD" :actual="route.meta.pasoSolicitud" />
      </div>
    </header>

    <main class="mx-auto flex w-full max-w-5xl flex-1 flex-col px-4 py-8">
      <router-view />
    </main>
  </div>
</template>
