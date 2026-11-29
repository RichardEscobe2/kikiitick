<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { CircleCheck, Mail } from 'lucide-vue-next';
import AccionesFormulario from './AccionesFormulario.vue';
import InputContrasena from '../ui/InputContrasena.vue';
import FormField from '../ui/FormField.vue';
import RequisitosContrasena from '../ui/RequisitosContrasena.vue';
import { requisitosContrasena } from '../../composables/useSaneoFormulario';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';

/** Cambio de contraseña en dos pasos: 1) pedir el código OTP; 2) contraseña actual, código y nueva contraseña. */
const ESPERA = 60;
const api = useApi();
const { user } = useAuth();

const paso = ref(1);
const disponible = ref(true);
const aviso = ref('');
const pidiendo = ref(false);
const f = reactive({ contrasena_actual: '', codigo: '', contrasena: '', contrasena_confirmation: '' });
const errores = reactive({});
const enviando = ref(false);
const ok = ref('');
const fallo = ref('');
const campoCodigo = ref(null);

// El temporizador se calcula contra la hora límite: no se atrasa si la app queda en segundo plano.
const restan = ref(0);
let limite = 0;
let reloj = null;
const parar = () => { clearInterval(reloj); reloj = null; };
const tic = () => { restan.value = Math.max(0, Math.ceil((limite - Date.now()) / 1000)); if (!restan.value) parar(); };
const contar = (segundos) => { parar(); limite = Date.now() + segundos * 1000; tic(); reloj = setInterval(tic, 1000); };
onBeforeUnmount(parar);

onMounted(async () => {
  try { disponible.value = (await api.get('/api/perfil/seguridad', { silencioso: true }))?.contrasena_disponible !== false; } catch { disponible.value = true; }
});

const limpiarErrores = () => Object.keys(errores).forEach((k) => delete errores[k]);
const irAlCodigo = async () => { fallo.value = ''; paso.value = 2; await nextTick(); campoCodigo.value?.focus(); };
const textoReenviar = computed(() => (pidiendo.value ? 'Enviando…' : restan.value ? `Reenviar código (${restan.value} s)` : 'Reenviar código'));

async function pedirCodigo() {
  fallo.value = '';
  ok.value = '';
  pidiendo.value = true;
  try {
    const r = await api.post('/api/perfil/codigo', { proposito: 'contrasena' }, { silencioso: true });
    aviso.value = r.message;
    f.codigo = '';
    delete errores.codigo;
    contar(r.reenviar_en ?? ESPERA);
    await irAlCodigo();
  } catch (e) {
    if (e.status === 429 && e.reintentarEn) contar(e.reintentarEn);
    fallo.value = e.status === 429 ? 'Hay que esperar un momento antes de pedir otro código. Si ya te llegó uno, escríbelo.' : e.message;
  } finally {
    pidiendo.value = false;
  }
}

function validar() {
  limpiarErrores();
  if (!f.contrasena_actual) errores.contrasena_actual = 'Escribe tu contraseña actual.';
  if (!/^\d{6}$/.test(f.codigo)) errores.codigo = 'Escribe el código de 6 dígitos que te enviamos.';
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
    await api.put('/api/user/contrasena', { ...f }, { silencioso: true });
    Object.assign(f, { contrasena_actual: '', codigo: '', contrasena: '', contrasena_confirmation: '' });
    parar();
    restan.value = 0;
    paso.value = 1;
    ok.value = 'Contraseña actualizada. Cerramos tus otras sesiones por seguridad.';
  } catch (e) {
    Object.entries(e.errores ?? {}).forEach(([campo, msgs]) => { errores[campo] = msgs[0]; });
    fallo.value = Object.keys(e.errores ?? {}).length ? 'Revisa los campos marcados.' : e.message;
  } finally {
    enviando.value = false;
  }
}
</script>

<template>
  <div data-testid="form-contrasena">
    <p class="mb-3 text-xs font-bold uppercase tracking-wide text-ink-muted" data-testid="paso-otp">Paso {{ paso }} de 2</p>

    <div v-if="paso === 1" class="space-y-4 escritorio:max-w-md">
      <p v-if="ok" role="status" class="flex items-start gap-2 rounded-xl bg-brand-soft p-3 text-sm font-semibold text-brand-text"><CircleCheck class="mt-0.5 size-4 shrink-0" aria-hidden="true" /> {{ ok }}</p>
      <p class="text-sm text-ink-muted">Para proteger tu cuenta te enviaremos un código de 6 dígitos a tu correo registrado<template v-if="user?.telefono_verificado_at"> y, si vinculaste Telegram, también ahí</template>.</p>
      <p class="flex min-w-0 items-center gap-2 rounded-xl bg-surface-low p-3 text-sm font-bold text-ink">
        <Mail class="size-5 shrink-0 text-brand-text" aria-hidden="true" />
        <span class="min-w-0 break-all" data-testid="correo-otp">{{ user?.correo }}</span>
      </p>
      <p v-if="!disponible" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">El envío de códigos todavía no está configurado, así que no es posible cambiar la contraseña desde aquí. Contacta a soporte.</p>
      <p v-if="fallo" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ fallo }}</p>
      <button type="button" data-testid="enviar-otp" class="btn-primary min-h-12 w-full text-sm" :disabled="pidiendo || !disponible || restan > 0" @click="pedirCodigo">{{ pidiendo ? 'Enviando…' : restan ? `Enviar código OTP (${restan} s)` : 'Enviar código OTP' }}</button>
      <button v-if="disponible" type="button" data-testid="ya-tengo-codigo" class="min-h-11 w-full text-sm font-semibold text-brand-text hover:underline" @click="irAlCodigo">Ya tengo un código</button>
    </div>

    <form v-else class="space-y-4" novalidate @submit.prevent="guardar">
      <p v-if="aviso" role="status" class="rounded-xl bg-surface-low p-3 text-sm text-ink">{{ aviso }} Vence en 10 minutos.</p>
      <div class="grid items-start gap-4 lg:grid-cols-2">
      <FormField v-slot="{ id, describedby, invalid }" label="Contraseña actual" requerido :error="errores.contrasena_actual">
        <InputContrasena :id="id" v-model="f.contrasena_actual" autocomplete="current-password" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Código OTP de 6 dígitos" requerido :error="errores.codigo">
        <input :id="id" ref="campoCodigo" :value="f.codigo" data-testid="codigo-otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000" class="field text-center font-mono text-lg tracking-[0.3em]" :aria-invalid="invalid" :aria-describedby="describedby" @input="f.codigo = $event.target.value.replace(/\D/g, '').slice(0, 6); $event.target.value = f.codigo" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Nueva contraseña" requerido :error="errores.contrasena">
        <InputContrasena :id="id" v-model="f.contrasena" autocomplete="new-password" :aria-invalid="invalid" :aria-describedby="describedby" />
        <RequisitosContrasena :contrasena="f.contrasena" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Confirmar nueva contraseña" requerido :error="errores.contrasena_confirmation">
        <InputContrasena :id="id" v-model="f.contrasena_confirmation" autocomplete="new-password" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>
      </div>

      <button type="button" data-testid="reenviar-otp" class="min-h-11 w-full text-sm font-semibold text-brand-text hover:underline disabled:cursor-default disabled:text-ink-muted disabled:no-underline escritorio:w-auto" :disabled="pidiendo || restan > 0" @click="pedirCodigo">{{ textoReenviar }}</button>
      <AccionesFormulario>
        <p v-if="fallo" role="alert" class="escritorio:mr-auto text-sm font-semibold text-danger dark:text-rose-300">{{ fallo }}</p>
        <button type="submit" class="btn-primary min-h-12 w-full text-sm escritorio:w-auto escritorio:px-6" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Actualizar contraseña' }}</button>
      </AccionesFormulario>
    </form>
  </div>
</template>
