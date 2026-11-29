<script setup>
import { reactive, ref, watch } from 'vue';
import { CircleCheck } from 'lucide-vue-next';
import FormField from '../ui/FormField.vue';
import VerificarTelefono from './VerificarTelefono.vue';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { PATRON_NOMBRE, PATRON_TELEFONO, onKeydownNombre, onKeydownTelefono, sanearNombre, sanearTelefono } from '../../composables/useSaneoFormulario';

/** Nombre y teléfono del propio usuario, con la verificación por Telegram. */
const api = useApi();
const { user, fetchUser } = useAuth();

const personal = reactive({ nombre: '', telefono: '' });
const errPersonal = reactive({});
const guardandoPersonal = ref(false);
const okPersonal = ref('');
const falloPersonal = ref('');

watch(() => user.value, (u) => {
  if (!u) return;
  personal.nombre = u.nombre || '';
  personal.telefono = u.telefono || '';
}, { immediate: true });

const validarPersonal = () => {
  Object.keys(errPersonal).forEach((k) => delete errPersonal[k]);
  if (!personal.nombre.trim()) errPersonal.nombre = 'El nombre es obligatorio.';
  else if (!PATRON_NOMBRE.test(personal.nombre)) errPersonal.nombre = 'Solo letras y espacios (sin números ni símbolos).';
  if (personal.telefono && !PATRON_TELEFONO.test(personal.telefono)) errPersonal.telefono = 'El teléfono debe tener exactamente 10 dígitos.';

  return Object.keys(errPersonal).length === 0;
};

const guardarPersonal = async () => {
  okPersonal.value = '';
  falloPersonal.value = '';
  if (!validarPersonal()) return;
  guardandoPersonal.value = true;
  try {
    await api.patch('/api/user/perfil', { nombre: personal.nombre, telefono: personal.telefono || null }, { silencioso: true });
    await fetchUser(); // el Navbar y el resto leen el mismo usuario compartido
    okPersonal.value = 'Datos personales actualizados.';
  } catch (e) {
    Object.entries(e.errores ?? {}).forEach(([campo, msgs]) => { errPersonal[campo] = msgs[0]; });
    falloPersonal.value = Object.keys(e.errores ?? {}).length ? 'Revisa los campos marcados.' : e.message;
  } finally {
    guardandoPersonal.value = false;
  }
};

// Un mensaje de éxito deja de ser cierto en cuanto se vuelve a editar.
watch(personal, () => { okPersonal.value = ''; });

</script>

<template>
  <div>
    <form data-testid="form-personal" class="space-y-4" novalidate @submit.prevent="guardarPersonal">
        <FormField v-slot="{ id, describedby, invalid }" label="Nombre completo" requerido :error="errPersonal.nombre">
          <input :id="id" :value="personal.nombre" type="text" autocomplete="name" class="field" :aria-invalid="invalid" :aria-describedby="describedby"
            @keydown="onKeydownNombre" @input="personal.nombre = sanearNombre($event.target.value)" />
        </FormField>
        <FormField v-slot="{ id, describedby, invalid }" label="Teléfono (10 dígitos)" :error="errPersonal.telefono">
          <input :id="id" :value="personal.telefono" type="tel" inputmode="numeric" maxlength="10" autocomplete="tel-national" class="field" :aria-invalid="invalid" :aria-describedby="describedby"
            @keydown="onKeydownTelefono" @input="personal.telefono = sanearTelefono($event.target.value)" />
        </FormField>

        <p v-if="falloPersonal" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ falloPersonal }}</p>
        <p v-if="okPersonal" role="status" class="flex items-center gap-1.5 text-sm font-semibold text-cta dark:text-emerald-300"><CircleCheck class="size-4" aria-hidden="true" /> {{ okPersonal }}</p>
        <button type="submit" class="btn-primary min-h-12 w-full text-sm" :disabled="guardandoPersonal">{{ guardandoPersonal ? 'Guardando…' : 'Guardar datos personales' }}</button>
    </form>
    <VerificarTelefono v-if="user?.telefono" />
  </div>
</template>
