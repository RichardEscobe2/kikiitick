<script setup>
import { computed } from 'vue';
import { Landmark } from 'lucide-vue-next';
import BotonCopiar from '../ui/BotonCopiar.vue';
import { formatearClabe } from '../../utils/clabe';

/** Cuenta para el pago de la suscripción (solo lectura): cada dato con su botón de copiar, y «Copiar todo». */
const props = defineProps({
  cuenta: { type: Object, required: true },   // { banco, beneficiario, clabe }
  referencia: { type: String, required: true },
  /** Total a transferir, ya formateado («$55,680.00»). */
  total: { type: String, default: '' },
});

const filas = computed(() => [
  { clave: 'banco', etiqueta: 'Banco', valor: props.cuenta.banco, copiar: props.cuenta.banco },
  { clave: 'beneficiario', etiqueta: 'Beneficiario', valor: props.cuenta.beneficiario, copiar: props.cuenta.beneficiario },
  { clave: 'clabe', etiqueta: 'CLABE', valor: formatearClabe(props.cuenta.clabe), copiar: props.cuenta.clabe, mono: true },
  { clave: 'referencia', etiqueta: 'Referencia de pago', valor: props.referencia, copiar: props.referencia, mono: true },
]);
const todo = computed(() => filas.value.map((f) => `${f.etiqueta}: ${f.copiar}`).join('\n'));
</script>

<template>
  <section data-testid="cuenta-pago" class="space-y-3 rounded-2xl border border-line bg-surface-low p-4" aria-labelledby="t-cuenta-pago">
    <h3 id="t-cuenta-pago" class="flex items-center gap-2 text-sm font-bold text-ink"><Landmark class="size-4 text-brand-text" aria-hidden="true" /> Cuenta para tu transferencia</h3>
    <dl class="divide-y divide-line/60 text-sm">
      <div v-for="f in filas" :key="f.clave" class="flex flex-wrap items-center justify-between gap-2 py-2" :data-testid="`cuenta-${f.clave}`">
        <div class="min-w-0">
          <dt class="text-xs text-ink-muted">{{ f.etiqueta }}</dt>
          <dd class="break-all font-semibold text-ink" :class="f.mono ? 'font-mono tracking-wide' : ''">{{ f.valor }}</dd>
        </div>
        <BotonCopiar :texto="f.copiar" :etiqueta="f.etiqueta.toLowerCase()" />
      </div>
    </dl>
    <p v-if="total" class="text-xs text-ink-muted">Transfiere <strong class="text-ink">{{ total }}</strong> e incluye la referencia en el concepto para identificar tu pago.</p>
    <BotonCopiar :texto="todo" etiqueta="todos los datos de la cuenta" />
  </section>
</template>
