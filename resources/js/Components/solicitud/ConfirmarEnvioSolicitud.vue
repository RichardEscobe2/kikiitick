<script setup>
import { computed } from 'vue';
import ModalBase from '../ui/ModalBase.vue';
import { contarCeldas } from '../../utils/plano';

/**
 * Último chequeo antes de enviar la solicitud: resumen de recintos (nombre + asientos del plano) y total de asientos.
 * El envío es irreversible para el solicitante (queda en revisión), así que se pide confirmación explícita.
 */
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  recintos: { type: Array, required: true },
  enviando: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue', 'confirmar']);

const filas = computed(() => props.recintos.map((r) => ({ uid: r.uid, nombre: r.nombre.trim(), asientos: r.plano ? contarCeldas(r.plano.celdas).asiento : 0 })));
const total = computed(() => filas.value.reduce((a, r) => a + r.asientos, 0));
const nf = (n) => new Intl.NumberFormat('es-MX').format(n);
</script>

<template>
  <ModalBase :model-value="modelValue" titulo="¿La información es correcta?" tamano="md" :cerrar-al-click-fuera="false" @update:model-value="(v) => emit('update:modelValue', v)">
    <div class="space-y-4" data-testid="confirmar-envio">
      <p class="text-sm text-ink-muted">¿Estás seguro de avanzar? Un administrador revisará tus planos y no podrás editarlos después de enviarlos.</p>
      <p class="text-sm font-bold text-ink" data-testid="n-recintos">{{ filas.length }} {{ filas.length === 1 ? 'recinto' : 'recintos' }}</p>
      <ul class="divide-y divide-line/50 rounded-xl border border-line text-sm">
        <li v-for="r in filas" :key="r.uid" class="flex justify-between gap-3 px-3 py-2"><span class="min-w-0 break-words text-ink">{{ r.nombre }}</span><span class="shrink-0 tabular text-ink-muted">{{ nf(r.asientos) }} asientos</span></li>
      </ul>
      <p class="flex justify-between rounded-xl bg-surface-low px-3 py-2 text-sm font-black text-ink"><span>Total de asientos</span><span data-testid="total-asientos" class="tabular text-brand-text">{{ nf(total) }}</span></p>
    </div>
    <template #footer>
      <button type="button" class="btn-ghost px-4 py-2 text-sm" :disabled="enviando" @click="emit('update:modelValue', false)">Revisar de nuevo</button>
      <button type="button" data-testid="confirmar-envio-si" class="btn-cta px-5 py-2 text-sm" :disabled="enviando" @click="emit('confirmar')">{{ enviando ? 'Enviando…' : 'Sí, enviar solicitud' }}</button>
    </template>
  </ModalBase>
</template>
