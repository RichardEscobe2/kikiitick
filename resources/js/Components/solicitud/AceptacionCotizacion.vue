<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { ArrowLeft, ArrowRight, ShieldCheck } from 'lucide-vue-next';
import DocumentoUploader from '../ui/DocumentoUploader.vue';
import FirmaCanvas from '../ui/FirmaCanvas.vue';
import ModalBase from '../ui/ModalBase.vue';
import MoneyText from '../ui/MoneyText.vue';
import StepperHorizontal from '../ui/StepperHorizontal.vue';
import { CONTRATO_AMPLIACION, CONTRATO_ORGANIZADORES } from '../../utils/textosLegales';
import TextoTerminos from './TextoTerminos.vue';
import { useApi } from '../../composables/useApi';

/**
 * Aceptación formal y vinculante de la cotización (RN-28), en 3 pasos: 1) términos y resumen de lo que se acepta,
 * 2) firma digital en lienzo, 3) identificación oficial (se omite si ya está verificada). Se envía TODO en una sola
 * petición multipart y el servidor lo aplica en una transacción.
 */
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  solicitud: { type: Object, required: true },
  terminosVersion: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue', 'aceptada']);

const api = useApi();
const firma = ref(null);
const paso = ref('terminos');
const acepta = ref(false);
const hayFirma = ref(false);
const identificacion = ref(null);
const error = ref('');
const errores = ref({});
const enviando = ref(false);

// Una ampliación hereda la identificación verificada en el alta (RN-26/RN-27); RN-30: solo se contratan los recintos aprobados.
const esAmpliacion = computed(() => props.solicitud.tipo_solicitud === 'ampliacion_recintos');
const contratoRuta = computed(() => (esAmpliacion.value ? '/contrato-ampliacion' : '/contrato-organizadores'));
const contratoNombre = computed(() => (esAmpliacion.value ? 'Contrato de ampliación de recintos' : 'Contrato de organizadores'));
const heredada = computed(() => props.solicitud.documentos_heredados === true);
const recintos = computed(() => (props.solicitud.recintos ?? []).filter((r) => r.estatus_revision !== 'rechazado'));
const ineVerificada = computed(() => heredada.value || (props.solicitud.documentos?.some((d) => d.tipo === 'identificacion_oficial' && d.estatus === 'verificado') ?? false));
const PASOS = computed(() => [
  { clave: 'terminos', label: 'Términos' },
  { clave: 'firma', label: 'Firma' },
  ...(ineVerificada.value ? [] : [{ clave: 'identificacion', label: 'Identificación' }]),
]);
const indice = computed(() => PASOS.value.findIndex((p) => p.clave === paso.value));
const ultimo = computed(() => indice.value === PASOS.value.length - 1);
const puedeAvanzar = computed(() => (paso.value === 'terminos' ? acepta.value : paso.value === 'firma' ? hayFirma.value : !!identificacion.value || ineVerificada.value));

watch(() => props.modelValue, (abierto) => {
  if (!abierto) return;
  paso.value = 'terminos';
  acepta.value = false;
  hayFirma.value = false;
  identificacion.value = null;
  error.value = '';
  errores.value = {};
});

const siguiente = async () => {
  if (!puedeAvanzar.value) return;
  if (ultimo.value) return enviar();
  paso.value = PASOS.value[indice.value + 1].clave;
  await nextTick();
};
const anterior = () => { if (indice.value > 0) paso.value = PASOS.value[indice.value - 1].clave; };

async function enviar() {
  error.value = '';
  errores.value = {};
  enviando.value = true;
  try {
    const png = await firma.value.exportarPng();
    const fd = new FormData();
    fd.append('acepta_terminos', '1');
    fd.append('firma', new File([png], 'firma.png', { type: 'image/png' }));
    if (identificacion.value) fd.append('identificacion', identificacion.value);
    const r = await api.post(`/api/solicitudes-organizador/${props.solicitud.id}/aceptar-cotizacion`, fd, { silencioso: true });
    emit('aceptada', r);
    emit('update:modelValue', false);
  } catch (e) {
    error.value = e.message;
    errores.value = e.errores ?? {};
    // Si el servidor rechazó la firma o la identificación se vuelve al paso que corresponde.
    if (errores.value.firma) paso.value = 'firma';
    else if (errores.value.identificacion) paso.value = 'identificacion';
  } finally {
    enviando.value = false;
  }
}
</script>

<template>
  <ModalBase :model-value="modelValue" titulo="Aceptar cotización" tamano="lg" :cerrar-al-click-fuera="false" @update:model-value="(v) => emit('update:modelValue', v)">
    <div class="space-y-5" data-testid="aceptacion-cotizacion">
      <StepperHorizontal :pasos="PASOS" :actual="paso" />
      <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

      <section v-show="paso === 'terminos'" class="space-y-4" aria-labelledby="t-acept-terminos">
        <h3 id="t-acept-terminos" class="text-sm font-bold text-ink">Revisa el contrato y lo que aceptas</h3>
        <dl class="space-y-1.5 rounded-xl bg-surface-low p-4 text-sm" data-testid="resumen-aceptacion">
          <div v-for="r in recintos" :key="r.id" class="flex justify-between gap-3"><dt class="text-ink">{{ r.nombre }}</dt><dd><MoneyText :valor="r.renta_anual_cotizada" class="font-semibold text-ink" /></dd></div>
          <div class="flex justify-between gap-3 border-t border-line pt-1.5 text-ink-muted"><dt>Comisión por boleto</dt><dd>{{ solicitud.comision_porcentaje }} % del precio</dd></div>
          <div class="flex justify-between gap-3 text-ink-muted"><dt>Duración del contrato</dt><dd>{{ solicitud.meses_contrato }} {{ solicitud.meses_contrato === 1 ? 'mes' : 'meses' }}</dd></div>
          <div class="flex justify-between gap-3 font-black text-ink"><dt>Total con IVA</dt><dd class="text-brand-text"><MoneyText :valor="solicitud.total_con_iva" /></dd></div>
        </dl>
        <!-- RN-28: primero se LEE el contrato aquí mismo; la firma solo se habilita después de aceptarlo. -->
        <div role="region" tabindex="0" aria-label="Contrato y términos y condiciones" data-testid="texto-contrato" class="max-h-56 overflow-y-auto rounded-xl border border-line bg-surface p-4 focus-visible:outline-2 focus-visible:outline-brand">
          <p v-if="terminosVersion" class="mb-2 text-xs font-semibold text-ink-muted">Versión {{ terminosVersion }}</p>
          <TextoTerminos compacto :secciones="esAmpliacion ? CONTRATO_AMPLIACION : CONTRATO_ORGANIZADORES" />
        </div>
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 text-sm text-ink">
          <input v-model="acepta" data-testid="acepto-terminos" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-brand" />
          <span>He leído y acepto los
            <router-link to="/terminos" target="_blank" rel="noopener" class="font-bold text-brand-text underline">Términos y condiciones</router-link>
            y el
            <router-link :to="contratoRuta" target="_blank" rel="noopener" data-testid="enlace-contrato" class="font-bold text-brand-text underline">{{ contratoNombre }}</router-link><span v-if="terminosVersion" class="text-ink-muted"> (versión {{ terminosVersion }})</span>.</span>
        </label>
        <p class="text-xs text-ink-muted">Al continuar podrás firmar el contrato que acabas de revisar.</p>
        <p class="text-xs text-ink-muted">El tratamiento de tus datos y documentos se describe en el <router-link to="/privacidad" target="_blank" rel="noopener" class="font-bold text-brand-text underline">Aviso de privacidad</router-link>.</p>
        <p v-if="errores.acepta_terminos" role="alert" class="text-xs font-semibold text-danger dark:text-rose-300">{{ errores.acepta_terminos[0] }}</p>
      </section>

      <section v-show="paso === 'firma'" class="space-y-3" aria-labelledby="t-acept-firma">
        <h3 id="t-acept-firma" class="text-sm font-bold text-ink">Firma</h3>
        <p class="text-xs text-ink-muted">Dibuja tu firma en el recuadro. Se guarda como parte del expediente, junto con la fecha y la huella de lo que aceptas.</p>
        <FirmaCanvas ref="firma" @cambio="(v) => (hayFirma = v)" />
        <p v-if="errores.firma" role="alert" class="text-xs font-semibold text-danger dark:text-rose-300">{{ errores.firma[0] }}</p>
      </section>

      <section v-if="!ineVerificada" v-show="paso === 'identificacion'" class="space-y-3" aria-labelledby="t-acept-ine">
        <h3 id="t-acept-ine" class="text-sm font-bold text-ink">Identificación oficial vigente</h3>
        <p class="text-xs text-ink-muted">INE o pasaporte vigente del representante legal. Un administrador la contrasta con tu firma antes de confirmar el pago.</p>
        <DocumentoUploader v-model="identificacion" etiqueta="Identificación oficial" descripcion="PDF, JPG o PNG de hasta 10 MB." :error="errores.identificacion?.[0] ?? ''" />
      </section>
      <p v-if="ineVerificada" class="flex items-center gap-2 text-xs text-cta dark:text-emerald-300"><ShieldCheck class="size-4" aria-hidden="true" /> {{ heredada ? 'Tu expediente legal ya fue aprobado en tu alta: no hace falta adjuntar tu identificación otra vez.' : 'Tu identificación oficial ya está verificada: no hace falta adjuntarla otra vez.' }}</p>
    </div>
    <template #footer>
      <button v-if="indice > 0" type="button" class="btn-secondary px-4 py-2 text-sm" :disabled="enviando" @click="anterior"><ArrowLeft class="size-4" aria-hidden="true" /> Atrás</button>
      <button v-else type="button" class="btn-ghost px-4 py-2 text-sm" @click="emit('update:modelValue', false)">Cancelar</button>
      <button type="button" data-testid="aceptacion-siguiente" class="btn-cta px-5 py-2 text-sm" :disabled="!puedeAvanzar || enviando" @click="siguiente">
        {{ enviando ? 'Enviando…' : ultimo ? 'Confirmar y aceptar' : 'Continuar' }} <ArrowRight v-if="!ultimo && !enviando" class="size-4" aria-hidden="true" />
      </button>
    </template>
  </ModalBase>
</template>
