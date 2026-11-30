<script setup>
import PersonalPanel from '../../Components/organizador/PersonalPanel.vue';
</script>

<template>
  <div class="space-y-6" data-tour="personal-acceso">
    <header><h1 class="titulo-pagina text-2xl font-black text-ink">Personal de puerta</h1><p class="titulo-pagina text-sm text-ink-muted">Validadores que escanean los boletos a la entrada. No pueden vender.</p></header>
    <PersonalPanel titulo="Validadores de puerta" url="/api/organizador/personal-acceso" tipo="acceso" />
  </div>
</template>
