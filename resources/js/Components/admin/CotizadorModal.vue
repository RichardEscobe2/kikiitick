<script setup>
import { diaNegocio } from '../../utils/zona';
import { computed, reactive, ref, watch } from 'vue';
import FormField from '../ui/FormField.vue';
import InputMoneda from '../ui/InputMoneda.vue';
import ModalBase from '../ui/ModalBase.vue';
import MoneyText from '../ui/MoneyText.vue';
import { useApi } from '../../composables/useApi';
import { bancoPorClabe, esClabeValida, formatearClabe, soloDigitos } from '../../utils/clabe';

/**
 * Cotización por recinto (R-03) con las reglas de contratación: renta anual por recinto con separador de miles,
 * comisión por boleto en PORCENTAJE (RN-21), duración del contrato en MESES (RN-22), cuenta para el pago con CLABE
 * validada y referencia automática. Los topes salen de `/api/catalogos → reglas` (una sola definición); el servidor
 * vuelve a validarlo todo.
 */
const IVA = 0.16;
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  solicitud: { type: Object, required: true },
});
const emit = defineEmits(['update:modelValue', 'cotizada']);

const api = useApi();
const reglas = ref({ comision_defecto: 6, comision_maxima: 12, contrato_meses_defecto: 12, contrato_meses_maximo: 30, pago: {} });
const bancos = ref([]);
const COMISIONES = [6, 8, 10, 12];
const MESES = Array.from({ length: 12 }, (_, i) => i + 1);

// RN-30: solo se cotizan (y se cobran) los recintos APROBADOS en la revisión del expediente.
const recintos = computed(() => props.solicitud.recintos.filter((r) => r.estatus_revision === 'aprobado'));
const rentas = reactive({});
const f = reactive({
  comisionOpcion: '6', comisionOtro: '', mesesOpcion: '12', mesesOtro: '', vigencia: 15, notas: '',
  banco: '', beneficiario: '', clabe: '',
});
const error = ref('');
const errores = ref({});
const enviando = ref(false);
const intento = ref(false);

/** Valores de partida: lo ya cotizado o, si no, las reglas y la cuenta de la plataforma. */
function valoresIniciales() {
  const s = props.solicitud;
  const pct = s.comision_porcentaje ?? reglas.value.comision_defecto;
  const meses = s.meses_contrato ?? reglas.value.contrato_meses_defecto;
  const cuenta = s.datos_bancarios ?? reglas.value.pago ?? {};

  return {
    comisionOpcion: COMISIONES.includes(Number(pct)) ? String(pct) : 'otro', comisionOtro: COMISIONES.includes(Number(pct)) ? '' : String(pct),
    mesesOpcion: MESES.includes(Number(meses)) ? String(meses) : 'otra', mesesOtro: MESES.includes(Number(meses)) ? '' : String(meses),
    vigencia: 15, notas: s.notas_cotizacion ?? '',
    banco: cuenta.banco ?? '', beneficiario: cuenta.beneficiario ?? '', clabe: formatearClabe(cuenta.clabe ?? ''),
  };
}

watch(() => props.modelValue, async (abierto) => {
  if (!abierto) return;
  intento.value = false;
  error.value = '';
  errores.value = {};
  for (const k of Object.keys(rentas)) delete rentas[k];
  for (const r of recintos.value) rentas[r.id] = r.renta_anual_cotizada ?? null;

  // El formulario queda listo al abrir; al llegar los catálogos solo se actualiza lo que la persona NO haya tocado.
  Object.assign(f, valoresIniciales());
  const antes = { ...f };
  try {
    const c = await api.get('/api/catalogos', { silencioso: true });
    reglas.value = { ...reglas.value, ...(c.reglas ?? {}) };
    bancos.value = c.bancos ?? [];
  } catch { /* se usan los valores por defecto del servidor al enviar */ }

  for (const [campo, valor] of Object.entries(valoresIniciales())) if (f[campo] === antes[campo]) f[campo] = valor;
});

const comision = computed(() => (f.comisionOpcion === 'otro' ? (f.comisionOtro === '' ? null : Number(f.comisionOtro)) : Number(f.comisionOpcion)));
const meses = computed(() => (f.mesesOpcion === 'otra' ? (f.mesesOtro === '' ? null : Number(f.mesesOtro)) : Number(f.mesesOpcion)));

const errorComision = computed(() => {
  if (comision.value === null) return 'Indica el porcentaje de comisión.';
  if (comision.value < 0) return 'La comisión no puede ser negativa.';
  if (comision.value > reglas.value.comision_maxima) return `La comisión no puede ser mayor a ${reglas.value.comision_maxima} %.`;

  return '';
});
const errorMeses = computed(() => {
  if (meses.value === null || !Number.isInteger(meses.value) || meses.value < 1) return 'Indica los meses del contrato.';
  if (meses.value > reglas.value.contrato_meses_maximo) return `La vigencia máxima del contrato es de ${reglas.value.contrato_meses_maximo} meses.`;

  return '';
});
const clabeValida = computed(() => esClabeValida(f.clabe));
const errorClabe = computed(() => (clabeValida.value ? '' : 'La CLABE debe tener 18 dígitos y un dígito verificador válido.'));

// Al teclear la CLABE se sugiere el banco por sus 3 primeros dígitos (sin pisar uno ya escrito a mano).
// El banco se deduce de la CLABE, aunque la lista de bancos llegue después de escribirla.
watch([() => f.clabe, bancos], ([v]) => {
  const sugerido = bancoPorClabe(v, bancos.value);
  if (sugerido && (!f.banco || bancos.value.some((b) => b.descripcion === f.banco))) f.banco = sugerido;
});
const alEscribirClabe = (e) => { f.clabe = formatearClabe(e.target.value); e.target.value = f.clabe; };

const subtotal = computed(() => recintos.value.reduce((a, r) => a + (Number(rentas[r.id]) || 0), 0));
const iva = computed(() => Math.round(subtotal.value * IVA * 100) / 100);
const total = computed(() => subtotal.value + iva.value);
const periodo = computed(() => {
  if (!meses.value || errorMeses.value) return null;
  // El contrato empieza hoy en el negocio; a mediodía para que ningún huso cambie el día al formatear.
  const ini = new Date(`${diaNegocio()}T12:00:00`);
  const fin = new Date(ini.getFullYear(), ini.getMonth() + meses.value, ini.getDate(), 12);
  const fmt = (d) => d.toLocaleDateString('es-MX', { day: 'numeric', month: 'long', year: 'numeric' });

  return `${fmt(ini)} al ${fmt(fin)}`;
});

const rentasValidas = computed(() => recintos.value.every((r) => Number(rentas[r.id]) > 0));
const completo = computed(() => rentasValidas.value && !errorComision.value && !errorMeses.value && clabeValida.value && f.banco.trim() !== '' && f.beneficiario.trim() !== '');
const referencia = computed(() => props.solicitud.referencia_pago ?? `KT-${String(props.solicitud.id).padStart(6, '0')}`);

const enviar = async () => {
  intento.value = true;
  error.value = '';
  errores.value = {};
  if (!completo.value) return;
  enviando.value = true;
  try {
    const cuerpo = {
      rentas_por_recinto: Object.fromEntries(recintos.value.map((r) => [r.id, Number(rentas[r.id])])),
      comision_porcentaje: comision.value,
      meses_contrato: meses.value,
      vigencia_dias: Number(f.vigencia) || undefined,
      notas_cotizacion: f.notas.trim() || undefined,
      datos_bancarios: { banco: f.banco.trim(), beneficiario: f.beneficiario.trim(), clabe: soloDigitos(f.clabe) },
    };
    const r = await api.put(`/api/admin/solicitudes-organizador/${props.solicitud.id}/cotizar`, cuerpo, { silencioso: true });
    emit('cotizada', r);
    emit('update:modelValue', false);
  } catch (e) {
    error.value = e.message;
    errores.value = e.errores ?? {};
  } finally {
    enviando.value = false;
  }
};
</script>

<template>
  <ModalBase :model-value="modelValue" titulo="Cotizar solicitud" tamano="lg" @update:model-value="(v) => emit('update:modelValue', v)">
    <form id="form-cotizar" class="space-y-6" novalidate @submit.prevent="enviar">
      <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

      <fieldset class="space-y-3">
        <legend class="text-sm font-bold text-ink">Renta anual por recinto</legend>
        <FormField v-for="r in recintos" :key="r.id" v-slot="{ id, describedby, invalid }" :label="`${r.nombre} · aforo ${r.capacidad_declarada}`" :error="errores[`rentas_por_recinto.${r.id}`]?.[0] || (intento && !(Number(rentas[r.id]) > 0) ? 'Indica una renta mayor a 0.' : '')">
          <InputMoneda :id="id" v-model="rentas[r.id]" data-testid="renta" :aria-invalid="invalid" :aria-describedby="describedby" />
        </FormField>
      </fieldset>

      <dl class="space-y-1 rounded-xl bg-surface-low p-4 text-sm" aria-live="polite">
        <div class="flex justify-between text-ink-muted"><dt>Renta anual</dt><dd data-testid="subtotal"><MoneyText :valor="subtotal" /></dd></div>
        <div class="flex justify-between text-ink-muted"><dt>IVA 16 %</dt><dd data-testid="iva"><MoneyText :valor="iva" /></dd></div>
        <div class="flex justify-between font-black text-ink"><dt>Total con IVA</dt><dd data-testid="total" class="text-brand-text"><MoneyText :valor="total" /></dd></div>
      </dl>

      <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="mb-2 text-sm font-bold text-ink">Condiciones comerciales</legend>

        <div class="space-y-2">
          <FormField v-slot="{ id, describedby, invalid }" label="Comisión por boleto" :error="errores.comision_porcentaje?.[0] || (f.comisionOpcion === 'otro' || intento ? errorComision : '')" :ayuda="`Porcentaje del precio de cada boleto. Máximo ${reglas.comision_maxima} %.`">
            <select :id="id" v-model="f.comisionOpcion" data-testid="comision" class="field" :aria-invalid="invalid" :aria-describedby="describedby">
              <option v-for="c in COMISIONES" :key="c" :value="String(c)">{{ c }} %</option>
              <option value="otro">Otro…</option>
            </select>
          </FormField>
          <FormField v-if="f.comisionOpcion === 'otro'" v-slot="{ id, describedby, invalid }" label="Otro porcentaje">
            <div class="relative">
              <input :id="id" v-model="f.comisionOtro" data-testid="comision-otro" type="number" min="0" :max="reglas.comision_maxima" step="0.1" class="field pr-8 tabular" :aria-invalid="invalid" :aria-describedby="describedby" />
              <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-ink-muted" aria-hidden="true">%</span>
            </div>
          </FormField>
        </div>

        <div class="space-y-2">
          <FormField v-slot="{ id, describedby, invalid }" label="Duración del contrato" :error="errores.meses_contrato?.[0] || (f.mesesOpcion === 'otra' || intento ? errorMeses : '')" :ayuda="periodo ? `Del ${periodo} (indicativo: inicia al aprobar).` : `Máximo ${reglas.contrato_meses_maximo} meses.`">
            <select :id="id" v-model="f.mesesOpcion" data-testid="meses" class="field" :aria-invalid="invalid" :aria-describedby="describedby">
              <option v-for="m in MESES" :key="m" :value="String(m)">{{ m }} {{ m === 1 ? 'mes' : 'meses' }}</option>
              <option value="otra">Otra…</option>
            </select>
          </FormField>
          <FormField v-if="f.mesesOpcion === 'otra'" v-slot="{ id, describedby, invalid }" label="Otra duración (meses)">
            <input :id="id" v-model="f.mesesOtro" data-testid="meses-otra" type="number" min="13" :max="reglas.contrato_meses_maximo" step="1" class="field tabular" :aria-invalid="invalid" :aria-describedby="describedby" />
          </FormField>
        </div>

        <FormField v-slot="{ id, describedby }" label="Vigencia de la cotización (días)" ayuda="Plazo para que el solicitante la acepte, de 1 a 90 días." class="sm:col-span-2">
          <input :id="id" v-model="f.vigencia" type="number" min="1" max="90" class="field sm:max-w-40" :aria-describedby="describedby" />
        </FormField>
      </fieldset>

      <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="mb-2 text-sm font-bold text-ink">Cuenta para el pago</legend>
        <FormField v-slot="{ id, describedby, invalid }" label="CLABE interbancaria" requerido :error="errores['datos_bancarios.clabe']?.[0] || (intento || f.clabe.replace(/\s/g, '').length === 18 ? errorClabe : '')" class="sm:col-span-2">
          <input :id="id" :value="f.clabe" data-testid="clabe" inputmode="numeric" autocomplete="off" class="field font-mono tracking-wide" placeholder="000 000 00000000000 0" :aria-invalid="invalid" :aria-describedby="describedby" @input="alEscribirClabe" />
        </FormField>
        <FormField v-slot="{ id, describedby }" label="Banco" requerido :error="intento && !f.banco.trim() ? 'Indica el banco.' : ''">
          <input :id="id" v-model="f.banco" data-testid="banco" class="field" maxlength="80" list="lista-bancos" :aria-describedby="describedby" />
          <datalist id="lista-bancos"><option v-for="b in bancos" :key="b.clave" :value="b.descripcion" /></datalist>
        </FormField>
        <FormField v-slot="{ id, describedby }" label="Beneficiario o razón social" requerido :error="intento && !f.beneficiario.trim() ? 'Indica el beneficiario.' : ''">
          <input :id="id" v-model="f.beneficiario" data-testid="beneficiario" class="field" maxlength="150" :aria-describedby="describedby" />
        </FormField>
        <p class="text-xs text-ink-muted sm:col-span-2">Referencia de pago (automática): <span data-testid="referencia" class="font-mono font-bold text-ink">{{ referencia }}</span></p>
      </fieldset>

      <FormField v-slot="{ id, describedby }" label="Notas para el solicitante" ayuda="Opcional.">
        <textarea :id="id" v-model="f.notas" class="field min-h-20" maxlength="2000" :aria-describedby="describedby" />
      </FormField>
    </form>
    <template #footer>
      <button type="button" class="btn-ghost px-4 py-2 text-sm" @click="emit('update:modelValue', false)">Cancelar</button>
      <button type="submit" form="form-cotizar" data-testid="enviar-cotizacion" class="btn-primary px-5 py-2 text-sm" :disabled="enviando">{{ enviando ? 'Enviando…' : 'Enviar cotización' }}</button>
    </template>
  </ModalBase>
</template>
