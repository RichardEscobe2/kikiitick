<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { Lock } from 'lucide-vue-next';
import Navbar from '../Components/Navbar.vue';
import TemporizadorReserva from '../Components/reserva/TemporizadorReserva.vue';
import StepperHorizontal from '../Components/ui/StepperHorizontal.vue';
import { useReserva } from '../composables/useReserva';
import { useEsMovil } from '../composables/useDispositivo';

const PASOS = [
  { clave: 'asientos', label: 'Asientos' },
  { clave: 'pago', label: 'Pago' },
  { clave: 'confirmacion', label: 'Confirmación' },
];

const route = useRoute();
const esMovil = useEsMovil();
// El pago en móvil debe caber en una pantalla: franja delgada y sin el rótulo de seguridad (va junto a los métodos).
const compacto = computed(() => Boolean(esMovil.value && route.meta.compacto));
const pasos = computed(() => (compacto.value ? PASOS.map((p) => (p.clave === 'confirmacion' ? { ...p, label: 'Listo' } : p)) : PASOS));
const { reserva, vigente } = useReserva();

// El reloj es opcional por ruta: las vistas que ya muestran el suyo no lo duplican.
const mostrarReloj = computed(() => route.meta.temporizador === true && vigente.value);
</script>

<template>
  <!-- Flujo de compra (RF-33): el mismo Navbar corporativo del sitio y, debajo, una franja fija con el avance de
       3 pasos y el reloj de la reserva, que queda a la vista mientras se completa el pago. -->
  <div data-layout="checkout" class="flex min-h-screen flex-col bg-canvas">
    <Navbar />

    <div data-testid="franja-checkout" class="sticky top-14 z-30 border-b border-line/60 bg-surface/95 backdrop-blur md:top-16">
      <div class="mx-auto flex max-w-5xl flex-col px-4 md:flex-row md:items-center md:justify-between md:gap-6" :class="compacto ? 'gap-2 py-2' : 'gap-3 py-3'">
        <div class="min-w-0 md:max-w-xl md:flex-1"><StepperHorizontal :pasos="pasos" :actual="route.meta.paso ?? 'asientos'" :denso="compacto" /></div>
        <TemporizadorReserva v-if="mostrarReloj" :hasta="reserva.expiraEn" :delgado="compacto" class="md:w-72 md:shrink-0" />
      </div>
    </div>

    <main class="mx-auto flex w-full max-w-5xl flex-1 flex-col px-4" :class="compacto ? 'py-3' : 'py-6'">
      <p v-if="!compacto" data-testid="seguridad" class="mb-4 flex items-center gap-1.5 text-sm font-medium text-ink-muted">
        <Lock class="size-4 text-cta-accent" aria-hidden="true" />
        <span>Pago seguro con Mercado Pago</span>
      </p>
      <router-view />
    </main>

    <footer class="hidden border-t border-line/60 py-4 text-center text-xs text-ink-muted escritorio:block">
      ¿Dudas con tu compra? Consulta <router-link to="/mis-boletos" class="font-semibold text-brand-strong underline dark:text-indigo-200">Mis boletos</router-link>.
    </footer>
  </div>
</template>
