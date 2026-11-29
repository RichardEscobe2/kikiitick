<script setup>
import { ref } from 'vue';
import { useApi } from '../../composables/useApi';

/** Pide y recoge el código de 6 dígitos de una acción sensible. */
const props = defineProps({ modelValue: { type: String, default: '' }, proposito: { type: String, required: true }, error: { type: String, default: '' } });
const emit = defineEmits(['update:modelValue']);
const api = useApi();
const id = `otp-${props.proposito}`;
const aviso = ref('');
const enviando = ref(false);

const pedir = async () => {
  enviando.value = true;
  aviso.value = '';
  try { aviso.value = (await api.post('/api/perfil/codigo', { proposito: props.proposito }, { silencioso: true })).message; } catch (e) { aviso.value = e.message; } finally { enviando.value = false; }
};
</script>

<template>
  <div data-testid="codigo-seguridad">
    <label :for="id" class="mb-1 block text-sm font-semibold text-ink">Código de seguridad</label>
    <div class="flex gap-2">
      <input :id="id" :value="modelValue" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6 dígitos" class="field min-w-0 flex-1 text-center font-mono text-lg tracking-[0.3em]" :aria-invalid="error ? 'true' : undefined" @input="emit('update:modelValue', $event.target.value.replace(/\D/g, ''))" />
      <button type="button" data-testid="pedir-codigo" class="btn-ghost min-h-11 shrink-0 px-4 text-sm" :disabled="enviando" @click="pedir">{{ enviando ? 'Enviando…' : 'Enviar código' }}</button>
    </div>
    <p v-if="error" role="alert" class="mt-1 text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
    <p v-else-if="aviso" role="status" class="mt-1 text-xs text-ink-muted">{{ aviso }}</p>
  </div>
</template>
