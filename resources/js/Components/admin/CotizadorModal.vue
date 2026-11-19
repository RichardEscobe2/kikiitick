<script setup>
import { computed, reactive, ref, watch } from 'vue';
import FormField from '../ui/FormField.vue';
import ModalBase from '../ui/ModalBase.vue';
import MoneyText from '../ui/MoneyText.vue';
import { useApi } from '../../composables/useApi';

/** Cotización por recinto (R-03): la renta anual de cada recinto, comisión por boleto y datos de pago/contrato. */
const IVA = 0.16;
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  solicitud: { type: Object, required: true },
});
const emit = defineEmits(['update:modelValue', 'cotizada']);

const api = useApi();
const rentas = reactive({});
const f = reactive({ comision: '', vigencia: 15, notas: '', bancarios: '', contrato_url: '' });
const error = ref('');
const errores = ref({});
const enviando = ref(false);

watch(() => props.modelValue, (abierto) => {
  if (!abierto) return;
  for (const k of Object.keys(rentas)) delete rentas[k];
  for (const r of props.solicitud.recintos) rentas[r.id] = r.renta_anual_cotizada ?? '';
  Object.assign(f, { comision: props.solicitud.comision_por_boleto_cotizada ?? '', vigencia: 15, notas: props.solicitud.notas_cotizacion ?? '', bancarios: props.solicitud.datos_bancarios_pago ?? '', contrato_url: props.solicitud.contrato_url ?? '' });
  error.value = '';
  errores.value = {};
});

const subtotal = computed(() => props.solicitud.recintos.reduce((a, r) => a + (Number(rentas[r.id]) || 0), 0));
const iva = computed(() => Math.round(subtotal.value * IVA * 100) / 100);
const total = computed(() => subtotal.value + iva.value);
const completo = computed(() => props.solicitud.recintos.every((r) => Number(rentas[r.id]) > 0) && f.comision !== '' && Number(f.comision) >= 0);

const enviar = async () => {
  error.value = '';
  errores.value = {};
  enviando.value = true;
  try {
    const cuerpo = {
      rentas_por_recinto: Object.fromEntries(props.solicitud.recintos.map((r) => [r.id, Number(rentas[r.id])])),
      comision_por_boleto_cotizada: Number(f.comision),
      vigencia_dias: Number(f.vigencia) || undefined,
      notas_cotizacion: f.notas.trim() || undefined,
      datos_bancarios_pago: f.bancarios.trim() || undefined,
      contrato_url: f.contrato_url.trim() || undefined,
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
    <form id="form-cotizar" class="space-y-5" novalidate @submit.prevent="enviar">
      <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

      <fieldset class="space-y-3">
        <legend class="text-sm font-bold text-ink">Renta anual por recinto</legend>
        <FormField v-for="r in solicitud.recintos" :key="r.id" v-slot="{ id, describedby }" :label="`${r.nombre} · aforo ${r.capacidad_declarada}`" :error="errores[`rentas_por_recinto.${r.id}`]?.[0]">
          <input :id="id" v-model="rentas[r.id]" type="number" min="0" step="0.01" class="field" :aria-describedby="describedby" />
        </FormField>
      </fieldset>

      <dl class="space-y-1 rounded-xl bg-surface-low p-4 text-sm" aria-live="polite">
        <div class="flex justify-between text-ink-muted"><dt>Renta anual</dt><dd data-testid="subtotal"><MoneyText :valor="subtotal" /></dd></div>
        <div class="flex justify-between text-ink-muted"><dt>IVA 16 %</dt><dd data-testid="iva"><MoneyText :valor="iva" /></dd></div>
        <div class="flex justify-between font-black text-ink"><dt>Total con IVA</dt><dd data-testid="total" class="text-brand-text"><MoneyText :valor="total" /></dd></div>
      </dl>

      <div class="grid gap-4 sm:grid-cols-2">
        <FormField v-slot="{ id, describedby }" label="Comisión por boleto (MXN)" :error="errores.comision_por_boleto_cotizada?.[0]">
          <input :id="id" v-model="f.comision" type="number" min="0" step="0.01" class="field" :aria-describedby="describedby" />
        </FormField>
        <FormField v-slot="{ id, describedby }" label="Vigencia de la cotización (días)" ayuda="De 1 a 90.">
          <input :id="id" v-model="f.vigencia" type="number" min="1" max="90" class="field" :aria-describedby="describedby" />
        </FormField>
      </div>
      <FormField v-slot="{ id, describedby }" label="Notas para el solicitante" ayuda="Opcional.">
        <textarea :id="id" v-model="f.notas" class="field min-h-20" maxlength="2000" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby }" label="Datos bancarios para el pago" ayuda="Opcional: CLABE, banco y beneficiario.">
        <textarea :id="id" v-model="f.bancarios" class="field min-h-20" maxlength="2000" :aria-describedby="describedby" />
      </FormField>
      <FormField v-slot="{ id, describedby }" label="URL del contrato" ayuda="Opcional. También puedes subir el PDF desde el expediente." :error="errores.contrato_url?.[0]">
        <input :id="id" v-model="f.contrato_url" type="url" class="field" :aria-describedby="describedby" />
      </FormField>
    </form>
    <template #footer>
      <button type="button" class="btn-ghost px-4 py-2 text-sm" @click="emit('update:modelValue', false)">Cancelar</button>
      <button type="submit" form="form-cotizar" data-testid="enviar-cotizacion" class="btn-primary px-5 py-2 text-sm" :disabled="!completo || enviando">{{ enviando ? 'Enviando…' : 'Enviar cotización' }}</button>
    </template>
  </ModalBase>
</template>
