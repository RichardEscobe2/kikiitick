<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { BadgeCheck, ChevronRight, CircleCheck, Lightbulb, LogOut } from 'lucide-vue-next';
import CambiarContrasena from '../Components/perfil/CambiarContrasena.vue';
import ResumenCompras from '../Components/perfil/ResumenCompras.vue';
import VerificarTelefono from '../Components/perfil/VerificarTelefono.vue';
import ExpedienteOrganizador from '../Components/perfil/ExpedienteOrganizador.vue';
import FormField from '../Components/ui/FormField.vue';
import { useApi } from '../composables/useApi';
import { useAuth } from '../composables/useAuth';
import { useEsMovil } from '../composables/useDispositivo';
import { menuCuentaPara } from '../config/navConfig';
import { pestanasPara } from '../config/navMovil';
import { MENSAJE_CORREO, PATRON_CORREO, PATRON_NOMBRE, PATRON_TELEFONO, onKeydownNombre, onKeydownTelefono, sanearNombre, sanearTelefono } from '../composables/useSaneoFormulario';

const api = useApi();
const { user, logout, fetchUser } = useAuth();

const esMovil = useEsMovil();
const accesos = computed(() => {
  const enBarra = pestanasPara(true, user.value?.rol).map((p) => p.to);

  return menuCuentaPara(user.value?.rol).flat().filter((a) => !enBarra.includes(a.to));
});
const caja = computed(() => (user.value?.rol === 'vendedor' ? (user.value?.taquilla?.nombre || 'Sin asignar') : ''));
const inicial = computed(() => (user.value?.nombre || 'U').trim().charAt(0).toUpperCase());
const correoVerificado = computed(() => !!user.value?.correo_verificado_at);
const ordenes = ref([]);
const faltaTelefono = computed(() => !!user.value && !user.value.telefono);

// ───────── Datos personales ─────────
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

// ───────── Datos fiscales ─────────
const PATRON_RFC_FISCAL = /^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/;
const regimenes = ref([]);
const usos = ref([]);
const fiscal = reactive({ rfc: '', razon_social: '', regimen_fiscal: '', codigo_postal: '', uso_cfdi: '', correo_facturacion: '' });
const errFiscal = reactive({});
const guardandoFiscal = ref(false);
const okFiscal = ref('');
const falloFiscal = ref('');
const tieneFiscales = ref(false);
watch(fiscal, () => { okFiscal.value = ''; });

const validarFiscal = () => {
  Object.keys(errFiscal).forEach((k) => delete errFiscal[k]);
  if (!PATRON_RFC_FISCAL.test(fiscal.rfc)) errFiscal.rfc = 'El RFC debe tener 12 o 13 caracteres con el formato oficial.';
  if (!fiscal.razon_social.trim()) errFiscal.razon_social = 'Escribe tu nombre o razón social tal como aparece en tu constancia.';
  if (!fiscal.regimen_fiscal) errFiscal.regimen_fiscal = 'Elige tu régimen fiscal.';
  if (!/^\d{5}$/.test(fiscal.codigo_postal)) errFiscal.codigo_postal = 'El código postal debe tener 5 dígitos.';
  if (!fiscal.uso_cfdi) errFiscal.uso_cfdi = 'Elige el uso de CFDI.';
  if (fiscal.correo_facturacion && !PATRON_CORREO.test(fiscal.correo_facturacion.trim())) errFiscal.correo_facturacion = MENSAJE_CORREO;

  return Object.keys(errFiscal).length === 0;
};

const guardarFiscal = async () => {
  okFiscal.value = '';
  falloFiscal.value = '';
  if (!validarFiscal()) return;
  guardandoFiscal.value = true;
  try {
    const payload = { ...fiscal, correo_facturacion: fiscal.correo_facturacion || null };
    await api.put('/api/perfil/datos-fiscales', payload, { silencioso: true });
    tieneFiscales.value = true;
    okFiscal.value = 'Datos fiscales guardados.';
  } catch (e) {
    Object.entries(e.errores ?? {}).forEach(([campo, msgs]) => { errFiscal[campo] = msgs[0]; });
    falloFiscal.value = Object.keys(e.errores ?? {}).length ? 'Revisa los campos marcados.' : e.message;
  } finally {
    guardandoFiscal.value = false;
  }
};

onMounted(async () => {
  api.get('/api/mis-boletos', { silencioso: true }).then((o) => { ordenes.value = Array.isArray(o) ? o : []; }).catch(() => {});
  const [catalogo, datos] = await Promise.allSettled([
    api.get('/api/catalogos', { silencioso: true }),
    api.get('/api/perfil/datos-fiscales', { silencioso: true }),
  ]);
  if (catalogo.status === 'fulfilled') {
    regimenes.value = catalogo.value.regimenes_fiscales ?? [];
    usos.value = catalogo.value.usos_cfdi ?? [];
  } else {
    falloFiscal.value = 'No pudimos cargar las opciones fiscales. Recarga la página.';
  }
  if (datos.status === 'fulfilled' && datos.value.data) {
    Object.assign(fiscal, { correo_facturacion: '', ...datos.value.data });
    fiscal.correo_facturacion = datos.value.data.correo_facturacion ?? '';
    tieneFiscales.value = true;
  }
});
</script>

<template>
  <div class="mx-auto my-10 w-full max-w-5xl space-y-6 px-4">
    <header class="card flex items-center gap-4 p-6">
      <div class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-xl font-black text-brand-text" aria-hidden="true">{{ inicial }}</div>
      <div class="min-w-0">
        <h1 class="titulo-pagina text-xl font-extrabold text-ink">Mi perfil</h1>
        <p class="flex flex-wrap items-center gap-x-2 text-sm text-ink-muted"><span class="truncate">{{ user?.correo }}</span>
          <span v-if="correoVerificado" data-testid="correo-verificado" class="badge-ok"><BadgeCheck class="size-3.5" aria-hidden="true" /> Correo verificado</span>
        </p>
      </div>
    </header>

    <p v-if="faltaTelefono" class="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
      <Lightbulb class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
      Agrega tu teléfono de 10 dígitos para completar tu perfil.
    </p>

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
    <div class="min-w-0 space-y-6">
    <!-- Datos personales -->
    <section class="card p-6" aria-labelledby="t-personal">
      <h2 id="t-personal" class="text-lg font-bold text-ink">Datos personales</h2>
      <form class="mt-4 space-y-4" novalidate @submit.prevent="guardarPersonal">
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
        <button type="submit" class="btn-primary px-5 py-2.5" :disabled="guardandoPersonal">{{ guardandoPersonal ? 'Guardando…' : 'Guardar datos personales' }}</button>
      </form>
      <VerificarTelefono v-if="user?.telefono" />
    </section>

    <ExpedienteOrganizador v-if="user?.rol === 'organizador'" />

    <!-- Seguridad -->
    <section class="card p-6" aria-labelledby="t-seguridad">
      <h2 id="t-seguridad" class="text-lg font-bold text-ink">Seguridad</h2>
      <p class="mt-1 text-sm text-ink-muted">Cambia la contraseña con la que inicias sesión.</p>
      <CambiarContrasena />
    </section>

    <!-- Resumen de compras -->
    <section class="card p-6" aria-labelledby="t-compras">
      <div class="flex items-center justify-between gap-3">
        <h2 id="t-compras" class="text-lg font-bold text-ink">Resumen de compras</h2>
        <router-link to="/mis-boletos" class="text-sm font-semibold text-brand-text hover:underline">Ver mis boletos</router-link>
      </div>
      <ResumenCompras :ordenes="ordenes" />
    </section>
    </div>

    <!-- Datos fiscales -->
    <section class="card p-6" aria-labelledby="t-fiscal">
      <h2 id="t-fiscal" class="text-lg font-bold text-ink">Datos para factura</h2>
      <p class="mt-1 text-sm text-ink-muted">
        Se usan cuando marcas «Requiero factura» al comprar. Registramos tu solicitud de factura con estos datos; no se emite automáticamente al pagar.
      </p>
      <form class="mt-4 grid gap-4" novalidate @submit.prevent="guardarFiscal">
        <FormField v-slot="{ id, describedby, invalid }" label="RFC" requerido :error="errFiscal.rfc" ayuda="12 caracteres (moral) o 13 (física)">
          <input :id="id" v-model="fiscal.rfc" type="text" maxlength="13" autocomplete="off" class="field uppercase" :aria-invalid="invalid" :aria-describedby="describedby" @input="fiscal.rfc = fiscal.rfc.toUpperCase().replace(/[^A-ZÑ&0-9]/g, '')" />
        </FormField>
        <FormField v-slot="{ id, describedby, invalid }" label="Nombre o razón social" requerido :error="errFiscal.razon_social">
          <input :id="id" v-model="fiscal.razon_social" type="text" maxlength="255" class="field" :aria-invalid="invalid" :aria-describedby="describedby" />
        </FormField>
        <FormField v-slot="{ id, describedby, invalid }" label="Régimen fiscal" requerido :error="errFiscal.regimen_fiscal">
          <select :id="id" v-model="fiscal.regimen_fiscal" class="field" :aria-invalid="invalid" :aria-describedby="describedby">
            <option value="" disabled>Elige una opción</option>
            <option v-for="r in regimenes" :key="r.clave" :value="r.clave">{{ r.clave }} · {{ r.descripcion }}</option>
          </select>
        </FormField>
        <FormField v-slot="{ id, describedby, invalid }" label="Código postal fiscal" requerido :error="errFiscal.codigo_postal">
          <input :id="id" v-model="fiscal.codigo_postal" type="text" inputmode="numeric" maxlength="5" autocomplete="postal-code" class="field" :aria-invalid="invalid" :aria-describedby="describedby" @input="fiscal.codigo_postal = fiscal.codigo_postal.replace(/\D/g, '')" />
        </FormField>
        <FormField v-slot="{ id, describedby, invalid }" label="Uso de CFDI" requerido :error="errFiscal.uso_cfdi">
          <select :id="id" v-model="fiscal.uso_cfdi" class="field" :aria-invalid="invalid" :aria-describedby="describedby">
            <option value="" disabled>Elige una opción</option>
            <option v-for="u in usos" :key="u.clave" :value="u.clave">{{ u.clave }} · {{ u.descripcion }}</option>
          </select>
        </FormField>
        <FormField v-slot="{ id, describedby, invalid }" label="Correo de facturación (opcional)" :error="errFiscal.correo_facturacion">
          <input :id="id" v-model="fiscal.correo_facturacion" type="email" autocomplete="email" class="field" :aria-invalid="invalid" :aria-describedby="describedby" />
        </FormField>

        <div class="space-y-3">
          <p v-if="falloFiscal" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ falloFiscal }}</p>
          <p v-if="okFiscal" role="status" class="flex items-center gap-1.5 text-sm font-semibold text-cta dark:text-emerald-300"><CircleCheck class="size-4" aria-hidden="true" /> {{ okFiscal }}</p>
          <button type="submit" class="btn-primary px-5 py-2.5" :disabled="guardandoFiscal">{{ guardandoFiscal ? 'Guardando…' : tieneFiscales ? 'Actualizar datos fiscales' : 'Guardar datos fiscales' }}</button>
        </div>
      </form>
    </section>
    </div>

    <!-- Móvil: destinos del rol que no tienen pestaña (la barra superior ya no ofrece menú de cuenta). -->
    <nav v-if="esMovil && accesos.length" aria-label="Más opciones" data-testid="mas-opciones" class="card divide-y divide-line/50 overflow-hidden">
      <p v-if="caja" class="px-4 py-3 text-sm text-ink-muted">Caja: <strong class="text-ink">{{ caja }}</strong></p>
      <router-link v-for="a in accesos" :key="a.to" :to="a.to" class="flex min-h-12 items-center gap-3 px-4 py-2 text-sm font-semibold text-ink active:bg-surface-low">
        <component :is="a.icon" class="size-5 shrink-0 text-ink-muted" aria-hidden="true" />
        <span class="min-w-0 flex-1 truncate">{{ a.label }}</span>
        <ChevronRight class="size-4 shrink-0 text-ink-muted" aria-hidden="true" />
      </router-link>
    </nav>
    <p v-else-if="esMovil && caja" class="card px-4 py-3 text-sm text-ink-muted">Caja: <strong class="text-ink">{{ caja }}</strong></p>

    <button type="button" class="btn-ghost px-5 py-2.5 text-sm text-danger dark:text-rose-300" @click="logout">
      <LogOut class="size-4" aria-hidden="true" /> Cerrar sesión
    </button>
  </div>
</template>
