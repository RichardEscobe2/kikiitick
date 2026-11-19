<script setup>
import { computed } from 'vue';

const props = defineProps({
  label: { type: String, required: true },
  error: { type: String, default: '' },
  ayuda: { type: String, default: '' },
  requerido: { type: Boolean, default: false },
});

const id = `campo-${Math.random().toString(36).slice(2, 8)}`;
const idAyuda = `${id}-ayuda`;
const idError = `${id}-error`;

// Si hay error, el lector de pantalla oye el error; si no, la ayuda.
const describedby = computed(() => (props.error ? idError : props.ayuda ? idAyuda : undefined));
const invalid = computed(() => (props.error ? 'true' : undefined));
</script>

<template>
  <div>
    <label :for="id" class="mb-1 block text-sm font-semibold text-ink">
      {{ label }}
      <template v-if="requerido">
        <span aria-hidden="true" class="text-danger">*</span>
        <span class="sr-only"> (obligatorio)</span>
      </template>
    </label>
    <slot :id="id" :describedby="describedby" :invalid="invalid" />
    <p v-if="ayuda && !error" :id="idAyuda" class="mt-1 text-xs text-ink-muted">{{ ayuda }}</p>
    <p v-if="error" :id="idError" role="alert" class="mt-1 text-xs font-semibold text-danger dark:text-rose-300">{{ error }}</p>
  </div>
</template>
