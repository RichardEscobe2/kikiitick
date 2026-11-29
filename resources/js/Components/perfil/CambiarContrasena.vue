<script setup>
import { onMounted, reactive, ref } from 'vue';
import { CircleCheck } from 'lucide-vue-next';
import InputContrasena from '../ui/InputContrasena.vue';
import FormField from '../ui/FormField.vue';
import RequisitosContrasena from '../ui/RequisitosContrasena.vue';
import CodigoSeguridad from './CodigoSeguridad.vue';
import { requisitosContrasena } from '../../composables/useSaneoFormulario';
import { useApi } from '../../composables/useApi';

/** Cambio de contraseña del propio usuario: pide la actual, la nueva y su confirmación; los errores del servidor se muestran junto a su campo. */
const api = useApi();

const f = reactive({ contrasena_actual: '', contrasena: '', contrasena_confirmation: '' });
const errores = reactive({});
const enviando = ref(false);
const ok = ref('');
const fallo = ref('');
const codigo = ref('');
const exigeCodigo = ref(false);
// El servidor decide si hace falta un código (solo cuando puede entregarlo).
onMounted(async () => {
  try { exigeCodigo.value = (await api.get('/api/perfil/seguridad', { silencioso: true }))?.otp_exigido === true; } catch { exigeCodigo.value = false; }
});

const limpiarErrores = () => Object.keys(errores).forEach((k) => delete errores[k]);

function validar() {
  limpiarErrores();
  if (!f.contrasena_actual) errores.contrasena_actual = 'Escribe tu contraseña actual.';
  if (!requisitosContrasena(f.contrasena).every((r) => r.cumplido)) errores.contrasena = 'La nueva contraseña debe tener 8+ caracteres con mayúscula, minúscula, número y un carácter especial.';
  else if (f.contrasena === f.contrasena_actual) errores.contrasena = 'La nueva contraseña debe ser distinta a la actual.';
  if (f.contrasena_confirmation !== f.contrasena) errores.contrasena_confirmation = 'La confirmación no coincide con la nueva contraseña.';

  return Object.keys(errores).length === 0;
}

async function guardar() {
  ok.value = '';
  fallo.value = '';
  if (!validar()) return;
  enviando.value = true;
  try {
    await api.put('/api/user/contrasena', { ...f, ...(exigeCodigo.value ? { codigo: codigo.value } : {}) }, { silencioso: true });
    codigo.value = '';
    Object.assign(f, { contrasena_actual: '', contrasena: '', contrasena_confirmation: '' });
    ok.value = 'Contraseña actualizada. Cerramos tus otras sesiones por seguridad.';
  } catch (e) {
    Object.entries(e.errores ?? {}).forEach(([campo, msgs]) => { errores[campo === 'contrasena' ? 'contrasena' : campo] = msgs[0]; });
    fallo.value = Object.keys(e.errores ?? {}).length ? 'Revisa los campos marcados.' : e.message;
  } finally {
    enviando.value = false;
  }
}
</script>

<template>
  <form data-testid="form-contrasena" class="mt-4 space-y-4" novalidate @submit.prevent="guardar">
    <FormField v-slot="{ id, describedby, invalid }" label="Contraseña actual" requerido :error="errores.contrasena_actual">
      <InputContrasena :id="id" v-model="f.contrasena_actual" autocomplete="current-password" :aria-invalid="invalid" :aria-describedby="describedby" />
    </FormField>
    <FormField v-slot="{ id, describedby, invalid }" label="Nueva contraseña" requerido :error="errores.contrasena">
      <InputContrasena :id="id" v-model="f.contrasena" autocomplete="new-password" :aria-invalid="invalid" :aria-describedby="describedby" />
      <RequisitosContrasena :contrasena="f.contrasena" />
    </FormField>
    <FormField v-slot="{ id, describedby, invalid }" label="Confirmar nueva contraseña" requerido :error="errores.contrasena_confirmation">
      <InputContrasena :id="id" v-model="f.contrasena_confirmation" autocomplete="new-password" :aria-invalid="invalid" :aria-describedby="describedby" />
    </FormField>

    <CodigoSeguridad v-if="exigeCodigo" v-model="codigo" proposito="contrasena" :error="errores.codigo" />

    <p v-if="fallo" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ fallo }}</p>
    <p v-if="ok" role="status" class="flex items-center gap-1.5 text-sm font-semibold text-cta dark:text-emerald-300"><CircleCheck class="size-4" aria-hidden="true" /> {{ ok }}</p>
    <button type="submit" class="btn-primary px-5 py-2.5" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Cambiar contraseña' }}</button>
  </form>
</template>
