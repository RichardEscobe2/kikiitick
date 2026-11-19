<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useApi } from '../../composables/useApi';
import MoneyText from '../ui/MoneyText.vue';

/** Aprobación selectiva: cada recinto se aprueba o se rechaza (con motivo obligatorio). Exige el pago confirmado. */
const IVA = 0.16;
const props = defineProps({ solicitud: { type: Object, required: true } });
const emit = defineEmits(['aprobada']);

const api = useApi();
const decision = reactive({}); // id -> { aprobar: bool, motivo: '' }
const error = ref('');
const enviando = ref(false);

watch(() => props.solicitud.recintos, (rs) => {
  for (const r of rs) decision[r.id] ??= { aprobar: true, motivo: '' };
}, { immediate: true });

const pagoConfirmado = computed(() => !!props.solicitud.pago_confirmado_at);
const aprobados = computed(() => props.solicitud.recintos.filter((r) => decision[r.id]?.aprobar));
const subtotal = computed(() => aprobados.value.reduce((a, r) => a + (Number(r.renta_anual_cotizada) || 0), 0));
const total = computed(() => Math.round(subtotal.value * (1 + IVA) * 100) / 100);
const faltaMotivo = computed(() => props.solicitud.recintos.some((r) => !decision[r.id].aprobar && !decision[r.id].motivo.trim()));
const puede = computed(() => pagoConfirmado.value && aprobados.value.length > 0 && !faltaMotivo.value);

const enviar = async () => {
  error.value = '';
  enviando.value = true;
  try {
    const motivos = Object.fromEntries(props.solicitud.recintos.filter((r) => !decision[r.id].aprobar).map((r) => [r.id, decision[r.id].motivo.trim()]));
    const r = await api.put(`/api/admin/solicitudes-organizador/${props.solicitud.id}/aprobar`, { recintos_aprobados: aprobados.value.map((x) => x.id), motivos }, { silencioso: true });
    emit('aprobada', r);
  } catch (e) {
    error.value = e.message;
  } finally {
    enviando.value = false;
  }
};
</script>

<template>
  <section class="card space-y-4 p-6" aria-labelledby="t-aprobar">
    <h2 id="t-aprobar" class="font-bold text-ink">Aprobación por recinto</h2>
    <p v-if="!pagoConfirmado" data-testid="sin-pago" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
      Confirma el pago de la suscripción antes de aprobar.
    </p>
    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <ul class="space-y-3">
      <li v-for="r in solicitud.recintos" :key="r.id" class="rounded-xl border border-line p-3" data-testid="decision">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="text-sm font-semibold text-ink">{{ r.nombre }} <span class="font-normal text-ink-muted">· <MoneyText :valor="r.renta_anual_cotizada" /></span></span>
          <span class="inline-flex gap-1" role="radiogroup" :aria-label="`Decisión para ${r.nombre}`">
            <button type="button" role="radio" :aria-checked="decision[r.id]?.aprobar" :class="['rounded-lg border-2 px-3 py-1 text-xs font-bold', decision[r.id]?.aprobar ? 'border-cta bg-cta text-white' : 'border-line text-ink-muted']" @click="decision[r.id].aprobar = true">Aprobar</button>
            <button type="button" role="radio" :aria-checked="!decision[r.id]?.aprobar" :class="['rounded-lg border-2 px-3 py-1 text-xs font-bold', !decision[r.id]?.aprobar ? 'border-danger bg-danger text-white' : 'border-line text-ink-muted']" @click="decision[r.id].aprobar = false">Rechazar</button>
          </span>
        </div>
        <div v-if="!decision[r.id]?.aprobar" class="mt-2">
          <label :for="`m-${r.id}`" class="text-xs font-semibold text-ink">Motivo del rechazo <span aria-hidden="true" class="text-danger">*</span><span class="sr-only">(obligatorio)</span></label>
          <input :id="`m-${r.id}`" v-model="decision[r.id].motivo" class="field mt-1" maxlength="1000" />
        </div>
      </li>
    </ul>

    <dl class="space-y-1 rounded-xl bg-surface-low p-4 text-sm" aria-live="polite">
      <div class="flex justify-between text-ink-muted"><dt>Recintos aprobados</dt><dd data-testid="n-aprobados">{{ aprobados.length }} de {{ solicitud.recintos.length }}</dd></div>
      <div class="flex justify-between font-black text-ink"><dt>Total anual con IVA</dt><dd data-testid="total-aprobado" class="text-brand-text"><MoneyText :valor="total" /></dd></div>
    </dl>
    <div class="flex justify-end">
      <button type="button" data-testid="aprobar" class="btn-cta px-5 py-2 text-sm" :disabled="!puede || enviando" @click="enviar">{{ enviando ? 'Aprobando…' : 'Aprobar solicitud' }}</button>
    </div>
  </section>
</template>
