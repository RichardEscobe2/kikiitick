<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { Lock } from 'lucide-vue-next';
import Navbar from '../Components/Navbar.vue';
import StepperHorizontal from '../Components/ui/StepperHorizontal.vue';
import SlaCountdown from '../Components/ui/SlaCountdown.vue';
import { useReserva } from '../composables/useReserva';

const PASOS = [
  { clave: 'asientos', label: 'Asientos' },
  { clave: 'pago', label: 'Pago' },
  { clave: 'confirmacion', label: 'Confirmación' },
];

const route = useRoute();
const { reserva } = useReserva();

// El reloj es opcional por ruta: las vistas que ya muestran el suyo no lo duplican.
const mostrarReloj = computed(() => route.meta.temporizador === true && reserva.expiraEn > Date.now());
</script>

<template>
  <!-- Flujo de compra: mismo Navbar corporativo que el resto del sitio; debajo, el avance de 3 pasos. -->
  <div data-layout="checkout" class="flex min-h-screen flex-col bg-canvas">
    <Navbar />

    <div class="border-b border-line/60 bg-surface">
      <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3">
        <p data-testid="seguridad" class="flex items-center gap-1.5 text-sm font-medium text-ink-muted">
          <Lock class="size-4 text-cta-accent" aria-hidden="true" />
          <span>Pago seguro<span class="max-sm:sr-only"> con Mercado Pago</span></span>
        </p>
        <SlaCountdown v-if="mostrarReloj" :hasta="reserva.expiraEn" etiqueta="Tu reserva expira en" />
      </div>
      <div class="mx-auto max-w-5xl px-4 pb-4">
        <StepperHorizontal :pasos="PASOS" :actual="route.meta.paso ?? 'asientos'" />
      </div>
    </div>

    <main class="mx-auto flex w-full max-w-5xl flex-1 flex-col px-4 py-6">
      <router-view />
    </main>

    <footer class="border-t border-line/60 py-4 text-center text-xs text-ink-muted">
      ¿Dudas con tu compra? Consulta <router-link to="/mis-boletos" class="font-semibold text-brand-strong underline dark:text-indigo-200">Mis boletos</router-link>.
    </footer>
  </div>
</template>
