<script setup>
import { reactive, ref, watch } from 'vue';
import { CircleCheck } from 'lucide-vue-next';
import FormField from '../ui/FormField.vue';
import AccionesFormulario from './AccionesFormulario.vue';
import VerificarTelefono from './VerificarTelefono.vue';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { PATRON_NOMBRE, onKeydownNombre, sanearNombre } from '../../composables/useSaneoFormulario';
import { MENSAJE_TELEFONO, PATRON_TELEFONO_PERFIL, mostrarTelefono, sanearTelefonoPerfil } from '../../utils/telefono';

/** Nombre y teléfono del propio usuario, con la verificación por Telegram. */
const api = useApi();
const { user, fetchUser } = useAuth();

const personal = reactive({ nombre: '', telefono: '' });
const errPersonal = reactive({});
const guardandoPersonal = ref(false);
const okPersonal = ref('');
const falloPersonal = ref('');

// Cada campo sigue solo a su dato: verificar el teléfono no borra un nombre que se esté editando.
watch(() => user.value?.nombre, (v) => { personal.nombre = v || ''; }, { immediate: true });
watch(() => user.value?.telefono, (v) => { personal.telefono = mostrarTelefono(v); }, { immediate: true });

const validarPersonal = () => {
  Object.keys(errPersonal).forEach((k) => delete errPersonal[k]);
  if (!personal.nombre.trim()) errPersonal.nombre = 'El nombre es obligatorio.';
  else if (!PATRON_NOMBRE.test(personal.nombre)) errPersonal.nombre = 'Solo letras y espacios (sin números ni símbolos).';
  if (personal.telefono && !PATRON_TELEFONO_PERFIL.test(personal.telefono)) errPersonal.telefono = MENSAJE_TELEFONO;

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
      <div class="grid gap-4 lg:grid-cols-2">
        <FormField v-slot="{ id, describedby, invalid }" label="Nombre completo" requerido :error="errPersonal.nombre">
          <input :id="id" :value="personal.nombre" type="text" autocomplete="name" class="field" :aria-invalid="invalid" :aria-describedby="describedby"
            @keydown="onKeydownNombre" @input="personal.nombre = sanearNombre($event.target.value)" />
        </FormField>
        <div class="min-w-0">
          <FormField v-slot="{ id, describedby, invalid }" label="Teléfono (10 dígitos o +prefijo)" :error="errPersonal.telefono">
            <input :id="id" :value="personal.telefono" type="tel" inputmode="tel" maxlength="16" autocomplete="tel" class="field tabular" :aria-invalid="invalid" :aria-describedby="describedby"
              @input="personal.telefono = $event.target.value = sanearTelefonoPerfil($event.target.value)" />
          </FormField>
          <VerificarTelefono :telefono="personal.telefono" />
        </div>
      </div>
      <AccionesFormulario>
        <p v-if="falloPersonal" role="alert" class="escritorio:mr-auto text-sm font-semibold text-danger dark:text-rose-300">{{ falloPersonal }}</p>
        <p v-if="okPersonal" role="status" class="escritorio:mr-auto flex items-center gap-1.5 text-sm font-semibold text-cta dark:text-emerald-300"><CircleCheck class="size-4" aria-hidden="true" /> {{ okPersonal }}</p>
        <button type="submit" class="btn-primary min-h-12 w-full text-sm escritorio:w-auto escritorio:px-6" :disabled="guardandoPersonal">{{ guardandoPersonal ? 'Guardando…' : 'Guardar datos personales' }}</button>
      </AccionesFormulario>
    </form>
  </div>
</template>
