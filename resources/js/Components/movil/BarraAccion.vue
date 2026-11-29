<script setup>
/** Barra de acción fija inferior (solo móvil): total y acción principal siempre a la vista. */
defineProps({
  /** Clases del hueco que reserva su altura en el flujo de la página. */
  hueco: { type: String, default: 'h-28' },
});
</script>

<template>
  <div class="shrink-0" :class="hueco" aria-hidden="true" />
  <div data-testid="barra-accion" class="fixed inset-x-0 bottom-0 z-40 border-t border-line/60 bg-surface/90 px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-pop backdrop-blur-md print:hidden">
    <slot />
  </div>
</template>
