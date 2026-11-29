<script setup>
/** Acción principal de un formulario de «Mi perfil»: fija al pie en móvil (sobre el teclado); a la derecha en escritorio. */
</script>

<template>
  <div data-testid="acciones-formulario" class="sticky bottom-0 z-10 -mx-4 space-y-2 border-t border-line/60 bg-canvas px-4 pb-[calc(0.75rem+env(safe-area-inset-bottom))] pt-3 escritorio:static escritorio:mx-0 escritorio:flex escritorio:flex-wrap escritorio:items-center escritorio:justify-end escritorio:gap-3 escritorio:space-y-0 escritorio:border-t escritorio:bg-transparent escritorio:px-0 escritorio:pb-0 escritorio:pt-4">
    <slot />
  </div>
</template>
