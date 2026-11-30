<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import AuthCard from '../Components/ui/AuthCard.vue';
import FormField from '../Components/ui/FormField.vue';
import { useApi } from '../composables/useApi';

const router = useRouter();
const api = useApi();

const correo = ref('');
const cargando = ref(false);
const error = ref('');

const enviar = async () => {
  cargando.value = true;
  error.value = '';

  try {
    await api.post('/api/forgot-password', { correo: correo.value });
    router.push({ name: 'reset-password', query: { email: correo.value } });
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
};
</script>

<template>
  <AuthCard titulo="¿Olvidaste tu contraseña?" subtitulo="Escribe tu correo. Si tiene una cuenta, te enviaremos un código de 6 dígitos para restablecerla." :error="error">
    <form class="space-y-4" novalidate @submit.prevent="enviar">
      <FormField v-slot="{ id, invalid }" label="Correo electrónico" requerido>
        <input :id="id" v-model="correo" type="email" autocomplete="email" required placeholder="correo@ejemplo.com" class="field" :aria-invalid="invalid" :disabled="cargando" />
      </FormField>

      <button type="submit" class="btn-primary w-full py-3" :disabled="cargando || !correo">
        {{ cargando ? 'Enviando código…' : 'Enviar código de recuperación' }}
      </button>
    </form>

    <template #pie>
      <router-link to="/login" class="font-bold text-brand-text hover:underline">Volver a iniciar sesión</router-link>
    </template>
  </AuthCard>
</template>
