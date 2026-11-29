<script setup>
import { BadgeCheck } from 'lucide-vue-next';

/** Rol y verificación del correo. */
defineProps({ rol: { type: String, required: true }, verificado: { type: Boolean, default: false } });
</script>

<template>
  <p class="flex flex-wrap items-center justify-center gap-1.5">
    <span class="inline-flex items-center rounded-full bg-brand px-2.5 py-0.5 text-xs font-bold text-white" data-testid="rol">{{ rol }}</span>
    <span v-if="verificado" data-testid="correo-verificado" class="badge-ok"><BadgeCheck class="size-3.5" aria-hidden="true" /> Correo verificado</span>
  </p>
</template>
