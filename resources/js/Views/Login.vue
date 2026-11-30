<script setup>
import { useConsentimiento } from '../composables/useConsentimiento';
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PasoSegundoFactor from '../Components/auth/PasoSegundoFactor.vue';
import AuthCard from '../Components/ui/AuthCard.vue';
import InputContrasena from '../Components/ui/InputContrasena.vue';
import FormField from '../Components/ui/FormField.vue';
import { useApi } from '../composables/useApi';
import { useAuth } from '../composables/useAuth';
import { homeParaRol } from '../config/navConfig';

const { configurar } = useConsentimiento();
const router = useRouter();
const route = useRoute();
const api = useApi();
const { fetchUser } = useAuth();

const form = ref({ correo: '', contrasena: '' });
const cargando = ref(false);
const error = ref('');
const sinVerificar = ref(false);
const desafio = ref('');

const alEntrar = async (data) => {
  await fetchUser();

  // Si el router lo mandó a iniciar sesión, regresa a donde iba (solo rutas internas); si no, a su herramienta.
  const destino = route.query.redirect;
  const esInterna = typeof destino === 'string' && destino.startsWith('/') && !destino.startsWith('//');
  router.push(esInterna ? destino : homeParaRol(data.user?.rol));
};
const volver = (mensaje) => { desafio.value = ''; form.value.contrasena = ''; error.value = mensaje; };

const entrar = async () => {
  cargando.value = true;
  error.value = '';
  sinVerificar.value = false;

  try {
    const data = await api.post('/api/login', form.value);
    if (data.requiere_segundo_factor) { desafio.value = data.desafio; return; }
    await alEntrar(data);
  } catch (e) {
    error.value = e.message;
    sinVerificar.value = e.status === 403;
  } finally {
    cargando.value = false;
  }
};
</script>

<template>
  <AuthCard titulo="Iniciar sesión" :subtitulo="desafio ? 'Confirma que eres tú' : 'Ingresa para ver tus boletos'" :error="error">
    <PasoSegundoFactor v-if="desafio" :desafio="desafio" @listo="alEntrar" @volver="volver" />
    <form v-else class="space-y-4" novalidate @submit.prevent="entrar">
      <FormField v-slot="{ id, invalid }" label="Correo electrónico" requerido>
        <input :id="id" v-model="form.correo" type="email" autocomplete="email" required placeholder="correo@ejemplo.com" class="field" :aria-invalid="invalid" />
      </FormField>

      <FormField v-slot="{ id, invalid }" label="Contraseña" requerido>
        <InputContrasena :id="id" v-model="form.contrasena" autocomplete="current-password" required :aria-invalid="invalid" />
        <router-link to="/forgot-password" class="mt-1 inline-block text-xs font-semibold text-brand-text hover:underline">¿Olvidaste tu contraseña?</router-link>
      </FormField>

      <p v-if="sinVerificar" class="text-sm">
        <router-link data-testid="verificar" :to="{ name: 'VerificarCodigo', query: { correo: form.correo } }" class="font-semibold text-brand-text underline">Verificar mi cuenta</router-link>
      </p>

      <button type="submit" class="btn-primary w-full py-3" :disabled="cargando">
        {{ cargando ? 'Iniciando sesión…' : 'Iniciar sesión' }}
      </button>
    </form>

    <template #pie>
      ¿Aún no tienes cuenta?
      <router-link to="/registro" class="font-bold text-brand-text hover:underline">Crea una</router-link>
      <button type="button" data-testid="preferencias-cookies-acceso" class="mx-auto mt-2 block min-h-11 cursor-pointer text-xs font-semibold text-ink-muted underline" @click="configurar">Preferencias de cookies</button>
    </template>
  </AuthCard>
</template>
