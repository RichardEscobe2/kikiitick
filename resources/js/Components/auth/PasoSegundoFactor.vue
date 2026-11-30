<script setup>
import { ref } from 'vue';
import { useApi } from '../../composables/useApi';

/** Segundo paso del inicio de sesión (administrador y organizador): el código llega por correo y, si aplica, Telegram. */
const props = defineProps({ desafio: { type: String, required: true } });
const emit = defineEmits(['listo', 'volver']);
const api = useApi();

const codigo = ref('');
const cargando = ref(false);
const error = ref('');
const aviso = ref('');

const confirmar = async () => {
  if (codigo.value.length !== 6 || cargando.value) return;
  cargando.value = true;
  error.value = '';
  try {
    emit('listo', await api.post('/api/login/segundo-factor', { desafio: props.desafio, codigo: codigo.value }, { silencioso: true }));
  } catch (e) {
    error.value = e.primerError?.('codigo') ?? e.message;
    if (e.codigo === 'desafio_vencido') emit('volver', e.message);
  } finally {
    cargando.value = false;
  }
};

const reenviar = async () => {
  error.value = '';
  aviso.value = '';
  try {
    aviso.value = (await api.post('/api/login/reenviar-codigo', { desafio: props.desafio }, { silencioso: true })).message;
  } catch (e) {
    error.value = e.message;
    if (e.codigo === 'desafio_vencido') emit('volver', e.message);
  }
};
</script>

<template>
  <form class="space-y-4" novalidate data-testid="segundo-factor" @submit.prevent="confirmar">
    <p class="text-sm text-ink-muted">Por seguridad, escribe el código de 6 dígitos que enviamos a tu correo (y a Telegram si vinculaste tu teléfono). Vence en 10 minutos.</p>
    <div>
      <label for="codigo-acceso" class="mb-1 block text-sm font-semibold text-ink">Código de acceso</label>
      <input id="codigo-acceso" :value="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6 dígitos" class="field w-full text-center font-mono text-lg tracking-[0.3em]" :aria-invalid="error ? 'true' : undefined" @input="codigo = $event.target.value.replace(/\D/g, '')" />
      <p v-if="error" role="alert" class="mt-1 text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
      <p v-else-if="aviso" role="status" class="mt-1 text-xs text-ink-muted">{{ aviso }}</p>
    </div>
    <button type="submit" class="btn-primary w-full py-3" :disabled="cargando || codigo.length !== 6">{{ cargando ? 'Comprobando…' : 'Entrar' }}</button>
    <div class="flex flex-wrap justify-between gap-2">
      <button type="button" data-testid="volver-acceso" class="min-h-11 cursor-pointer text-sm font-semibold text-ink-muted underline" @click="emit('volver', '')">Volver</button>
      <button type="button" data-testid="reenviar-acceso" class="min-h-11 cursor-pointer text-sm font-bold text-brand-text underline" @click="reenviar">Reenviar código</button>
    </div>
  </form>
</template>
