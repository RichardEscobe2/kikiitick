<script setup>
import { computed, watch } from 'vue';
import { useRoute } from 'vue-router';
import { ArrowRight } from 'lucide-vue-next';
import TemporizadorReserva from './TemporizadorReserva.vue';
import { useAuth } from '../../composables/useAuth';
import { useReserva } from '../../composables/useReserva';
import { useToast } from '../../composables/useToast';

/**
 * Banner global de reserva activa (RF-21): con asientos apartados y plazo vigente, avisa en cualquier pantalla
 * pública y lleva directo al pago DEL EVENTO RESERVADO (no de la ruta actual). Se oculta en el flujo de pago,
 * donde ya está el reloj completo.
 */
const route = useRoute();
const { isAuthenticated } = useAuth();
const { reserva, vigente, expiradaEn } = useReserva();
const toast = useToast();

const visible = computed(() => isAuthenticated.value && vigente.value && !route.meta.paso);
const cantidad = computed(() => reserva.asientos.length);
const titulo = computed(() => reserva.eventoTitulo);

// El reloj compartido limpia la reserva al vencer; el banner (única pantalla donde se ve) avisa una sola vez.
watch(expiradaEn, () => toast.info('Tu reserva expiró y los asientos se liberaron. Elige de nuevo para continuar.'));
</script>

<template>
  <div v-if="visible" data-testid="banner-reserva" role="region" aria-label="Reserva en curso" class="border-b border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-50">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-center gap-x-4 gap-y-2 px-4 py-2 text-sm sm:px-6 lg:px-8">
      <p class="min-w-0 text-center font-semibold" data-testid="banner-texto">
        Tienes {{ cantidad }} {{ cantidad === 1 ? 'asiento apartado' : 'asientos apartados' }}<template v-if="titulo"> para <span class="font-black">{{ titulo }}</span></template>
      </p>
      <TemporizadorReserva :hasta="reserva.expiraEn" compacto />
      <router-link :to="{ name: 'EventoCheckout', params: { id: reserva.eventoId } }" data-testid="banner-continuar" class="btn-primary px-4 py-1.5 text-xs">
        Continuar al pago <ArrowRight class="size-4" aria-hidden="true" />
      </router-link>
    </div>
  </div>
</template>
