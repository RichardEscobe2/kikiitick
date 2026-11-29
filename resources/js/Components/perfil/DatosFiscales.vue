<script setup>
import { onMounted, reactive, ref, watch } from 'vue';
import { CircleCheck } from 'lucide-vue-next';
import FormField from '../ui/FormField.vue';
import AccionesFormulario from './AccionesFormulario.vue';
import { useApi } from '../../composables/useApi';
import { MENSAJE_CORREO, PATRON_CORREO } from '../../composables/useSaneoFormulario';

/** Datos para factura (CFDI) del comprador. `guardados` son los vigentes, que ya consultó la vista. */
const props = defineProps({ guardados: { type: Object, default: null } });
const emit = defineEmits(['guardado']);
const api = useApi();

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
    emit('guardado', { ...payload });
    okFiscal.value = 'Datos fiscales guardados.';
  } catch (e) {
    Object.entries(e.errores ?? {}).forEach(([campo, msgs]) => { errFiscal[campo] = msgs[0]; });
    falloFiscal.value = Object.keys(e.errores ?? {}).length ? 'Revisa los campos marcados.' : e.message;
  } finally {
    guardandoFiscal.value = false;
  }
};

const precargar = (d) => {
  if (!d) return;
  Object.assign(fiscal, { ...d, correo_facturacion: d.correo_facturacion ?? '' });
  tieneFiscales.value = true;
};
precargar(props.guardados);
watch(() => props.guardados, (d) => { if (!tieneFiscales.value) precargar(d); });

onMounted(async () => {
  try {
    const catalogo = await api.get('/api/catalogos', { silencioso: true });
    regimenes.value = catalogo.regimenes_fiscales ?? [];
    usos.value = catalogo.usos_cfdi ?? [];
  } catch {
    falloFiscal.value = 'No pudimos cargar las opciones fiscales. Recarga la página.';
  }
});
</script>

<template>
  <div>
    <p class="text-sm text-ink-muted">
      Se usan cuando marcas «Requiero factura» al comprar. Registramos tu solicitud de factura con estos datos; no se emite automáticamente al pagar.
    </p>
    <form data-testid="form-fiscal" class="mt-4 space-y-4" novalidate @submit.prevent="guardarFiscal">
      <div class="grid gap-4 lg:grid-cols-2">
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

      </div>
      <AccionesFormulario>
        <p v-if="falloFiscal" role="alert" class="escritorio:mr-auto text-sm font-semibold text-danger dark:text-rose-300">{{ falloFiscal }}</p>
        <p v-if="okFiscal" role="status" class="escritorio:mr-auto flex items-center gap-1.5 text-sm font-semibold text-cta dark:text-emerald-300"><CircleCheck class="size-4" aria-hidden="true" /> {{ okFiscal }}</p>
        <button type="submit" class="btn-primary min-h-12 w-full text-sm escritorio:w-auto escritorio:px-6" :disabled="guardandoFiscal">{{ guardandoFiscal ? 'Guardando…' : tieneFiscales ? 'Actualizar datos fiscales' : 'Guardar datos fiscales' }}</button>
      </AccionesFormulario>
    </form>
  </div>
</template>
