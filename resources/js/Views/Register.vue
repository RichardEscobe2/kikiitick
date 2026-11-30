<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Check } from 'lucide-vue-next';
import AuthCard from '../Components/ui/AuthCard.vue';
import InputContrasena from '../Components/ui/InputContrasena.vue';
import RequisitosContrasena from '../Components/ui/RequisitosContrasena.vue';
import FormField from '../Components/ui/FormField.vue';
import { useApi } from '../composables/useApi';
import { MENSAJE_CORREO, PATRON_CORREO, requisitosContrasena } from '../composables/useSaneoFormulario';

const router = useRouter();
const api = useApi();

const cargando = ref(false);
const error = ref('');
const errorNombre = ref('');
const errores = ref({});
const form = ref({ nombre: '', correo: '', contrasena: '', contrasena_confirmation: '', acepta_terminos: false });
const terminosTocado = ref(false);

// Solo letras (con acentos y ñ) y espacios: se filtra mientras se escribe y se explica por qué.
const filtrarNombre = (e) => {
  const limpio = e.target.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s]/g, '');
  errorNombre.value = e.target.value !== limpio ? 'El nombre solo puede contener letras y espacios.' : '';
  form.value.nombre = limpio;
  e.target.value = limpio;
};

const nombreValido = computed(() => /^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/.test(form.value.nombre.trim()));

const requisitos = computed(() => requisitosContrasena(form.value.contrasena));

// El correo se valida al salir del campo o al enviar (no mientras se escribe).
const correoTocado = ref(false);
const correoValido = computed(() => PATRON_CORREO.test(form.value.correo.trim()));
const errorCorreo = computed(() => errores.value.correo?.[0] ?? (correoTocado.value && !correoValido.value ? MENSAJE_CORREO : ''));

const coinciden = computed(() => form.value.contrasena_confirmation !== '' && form.value.contrasena === form.value.contrasena_confirmation);
const todoValido = computed(() => form.value.acepta_terminos && nombreValido.value && correoValido.value && requisitos.value.every((r) => r.cumplido) && coinciden.value);

const registrar = async () => {
  correoTocado.value = true;
  terminosTocado.value = true;
  if (!todoValido.value) return;
  cargando.value = true;
  error.value = '';
  errores.value = {};

  try {
    await api.post('/api/registro', form.value);
    router.push({ name: 'VerificarCodigo', query: { correo: form.value.correo } });
  } catch (e) {
    errores.value = e.errores ?? {};
    error.value = Object.keys(errores.value).length ? '' : e.message;
  } finally {
    cargando.value = false;
  }
};
</script>

<template>
  <AuthCard titulo="Crear una cuenta" subtitulo="Compra tus boletos de forma rápida y segura" :error="error">
    <form class="space-y-4" novalidate @submit.prevent="registrar">
      <FormField v-slot="{ id, describedby, invalid }" label="Nombre completo" requerido :error="errorNombre || errores.nombre?.[0] || ''">
        <input :id="id" :value="form.nombre" type="text" autocomplete="name" required placeholder="Ej. Ricardo Escobedo" class="field" :aria-invalid="invalid" :aria-describedby="describedby" @input="filtrarNombre" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Correo electrónico" requerido :error="errorCorreo">
        <input :id="id" v-model="form.correo" type="email" autocomplete="email" required placeholder="correo@ejemplo.com" class="field" :aria-invalid="invalid" :aria-describedby="describedby" @blur="correoTocado = true" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Contraseña" requerido :error="errores.contrasena?.[0] ?? ''">
        <InputContrasena :id="id" v-model="form.contrasena" autocomplete="new-password" required :aria-invalid="invalid" :aria-describedby="describedby" />
        <RequisitosContrasena :contrasena="form.contrasena" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Confirmar contraseña" requerido :error="form.contrasena_confirmation && !coinciden ? 'Las contraseñas no coinciden.' : ''">
        <InputContrasena :id="id" v-model="form.contrasena_confirmation" autocomplete="new-password" required :aria-invalid="invalid" :aria-describedby="describedby" />
        <p v-if="coinciden" class="mt-1 flex items-center gap-1.5 text-xs font-semibold text-cta dark:text-emerald-300"><Check class="size-4" aria-hidden="true" /> Las contraseñas coinciden</p>
      </FormField>

      <label class="flex cursor-pointer items-start gap-3 text-sm text-ink" data-testid="acepto-terminos-uso">
          <input v-model="form.acepta_terminos" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-brand" data-testid="acepta-terminos" />
          <span>Acepto los <router-link to="/terminos" target="_blank" rel="noopener" class="font-bold text-brand-text underline">Términos y condiciones</router-link> de KikiiTick <span aria-hidden="true" class="text-danger">*</span></span>
        </label>
        <p v-if="(terminosTocado && !form.acepta_terminos) || errores.acepta_terminos" role="alert" class="-mt-2 text-xs font-semibold text-danger dark:text-rose-300">{{ errores.acepta_terminos?.[0] || 'Debes aceptar los Términos y condiciones para crear tu cuenta.' }}</p>
      <p class="text-xs text-ink-muted">Conoce cómo tratamos tus datos en el <router-link to="/privacidad" target="_blank" rel="noopener" data-testid="enlace-privacidad" class="font-bold text-brand-text underline">Aviso de privacidad</router-link>.</p>

      <button type="submit" class="btn-primary w-full py-3" :disabled="!todoValido || cargando">
        {{ cargando ? 'Procesando…' : 'Crear cuenta' }}
      </button>
    </form>

    <template #pie>
      <p>¿Ya tienes una cuenta? <router-link to="/login" class="font-bold text-brand-text hover:underline">Inicia sesión</router-link></p>
      <p class="mt-4 border-t border-line/50 pt-4">
        ¿Tienes un recinto o quieres vender boletos?
        <router-link to="/solicitud/nueva" class="font-bold text-brand-text hover:underline">Solicita acceso como organizador</router-link>
      </p>
    </template>
  </AuthCard>
</template>
