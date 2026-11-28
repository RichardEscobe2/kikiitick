<script setup>
/** Barra de acción fija inferior (solo móvil): total y acción principal siempre a la vista. */
</script>

<template>
  <div class="h-28 shrink-0" aria-hidden="true" />
  <div data-testid="barra-accion" class="fixed inset-x-0 bottom-0 z-40 border-t border-line/60 bg-surface/90 px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-pop backdrop-blur-md print:hidden">
    <slot />
  </div>
</template>
