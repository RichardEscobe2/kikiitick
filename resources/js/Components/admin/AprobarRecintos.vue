<script setup>
import { computed, ref } from 'vue';
import { useApi } from '../../composables/useApi';
import MoneyText from '../ui/MoneyText.vue';

/**
 * Cierre de la solicitud (RN-30): los recintos ya se dictaminaron en la revisión del expediente, ANTES de cotizar, así
 * que aquí solo se confirma. Muestra lo que se materializa y el total contratado; exige el pago confirmado.
 */
const IVA = 0.16;
const props = defineProps({ solicitud: { type: Object, required: true } });
const emit = defineEmits(['aprobada']);

const api = useApi();
const error = ref('');
const enviando = ref(false);

const pagoConfirmado = computed(() => !!props.solicitud.pago_confirmado_at);
const aprobados = computed(() => props.solicitud.recintos.filter((r) => r.estatus_revision === 'aprobado'));
const rechazados = computed(() => props.solicitud.recintos.filter((r) => r.estatus_revision === 'rechazado'));
const sinDictamen = computed(() => props.solicitud.recintos.filter((r) => r.estatus_revision === 'pendiente').length);
const total = computed(() => Math.round(aprobados.value.reduce((a, r) => a + (Number(r.renta_anual_cotizada) || 0), 0) * (1 + IVA) * 100) / 100);
const puede = computed(() => pagoConfirmado.value && aprobados.value.length > 0 && sinDictamen.value === 0);

const enviar = async () => {
  error.value = '';
  enviando.value = true;
  try {
    emit('aprobada', await api.put(`/api/admin/solicitudes-organizador/${props.solicitud.id}/aprobar`, {}, { silencioso: true }));
  } catch (e) {
    error.value = e.message;
  } finally {
    enviando.value = false;
  }
};
</script>

<template>
  <section class="card space-y-4 p-6" aria-labelledby="t-aprobar">
    <h2 id="t-aprobar" class="font-bold text-ink">Aprobar y activar recintos</h2>
    <p v-if="!pagoConfirmado" data-testid="sin-pago" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
      Confirma el pago de la suscripción antes de aprobar.
    </p>
    <p v-if="sinDictamen" data-testid="sin-dictamen" role="alert" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
      Hay {{ sinDictamen }} recinto(s) sin dictaminar.
    </p>
    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <ul class="space-y-2 text-sm">
      <li v-for="r in aprobados" :key="r.id" class="flex flex-wrap justify-between gap-2" data-testid="decision">
        <span class="text-ink">{{ r.nombre }}</span><span class="text-ink-muted"><MoneyText :valor="r.renta_anual_cotizada" /></span>
      </li>
      <li v-for="r in rechazados" :key="r.id" class="text-xs text-ink-muted"><strong class="text-ink">{{ r.nombre }}</strong> · rechazado: {{ r.motivo_rechazo }}</li>
    </ul>

    <dl class="space-y-1 rounded-xl bg-surface-low p-4 text-sm" aria-live="polite">
      <div class="flex justify-between text-ink-muted"><dt>Recintos que se activan</dt><dd data-testid="n-aprobados">{{ aprobados.length }} de {{ solicitud.recintos.length }}</dd></div>
      <div class="flex justify-between font-black text-ink"><dt>Total anual con IVA</dt><dd data-testid="total-aprobado" class="text-brand-text"><MoneyText :valor="total" /></dd></div>
    </dl>
    <div class="flex justify-end">
      <button type="button" data-testid="aprobar" class="btn-cta px-5 py-2 text-sm" :disabled="!puede || enviando" @click="enviar">{{ enviando ? 'Aprobando…' : 'Aprobar solicitud' }}</button>
    </div>
  </section>
</template>
