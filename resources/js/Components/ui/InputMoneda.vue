<script setup>
import { computed, ref, watch } from 'vue';

/**
 * Campo de dinero: muestra `150,000.50` con separador de miles mientras se escribe y emite SOLO el número limpio
 * (`number | null`). Acepta dígitos y un punto decimal (máx. 2 decimales) y entiende un valor pegado con `$` o comas.
 * Los atributos (`id`, `aria-*`, `required`…) pasan al `<input>`, así que encaja en el slot de `FormField`.
 */
defineOptions({ inheritAttrs: false });
const props = defineProps({ moneda: { type: String, default: 'MXN' } });
const modelo = defineModel({ type: [Number, null], default: null });
const entrada = ref(null);

const NF = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 });
const limpiar = (texto) => {
  const t = String(texto ?? '').replace(/[^\d.]/g, '');
  const [entero, ...resto] = t.split('.');

  return resto.length ? `${entero}.${resto.join('').slice(0, 2)}` : entero;
};
const formatear = (limpio) => {
  if (limpio === '') return '';
  const [entero, decimales] = limpio.split('.');
  const miles = NF.format(Number(entero || 0)).replace(/,/g, ',');

  return decimales !== undefined ? `${miles}.${decimales}` : miles;
};

// Texto que ve la persona; el modelo es el número. Se conserva el texto escrito mientras haya un punto sin decimales («150,000.»).
const texto = ref(modelo.value === null ? '' : formatear(String(modelo.value)));
const mostrado = computed(() => texto.value);
// Un cambio hecho desde fuera (p. ej. al reabrir el formulario) se refleja en el texto sin pisar lo que se está escribiendo.
watch(modelo, (n) => {
  const actual = limpiar(texto.value);
  if ((n === null && actual === '') || (n !== null && Number(actual) === n)) return;
  texto.value = n === null ? '' : formatear(String(n));
});

function alEscribir(e) {
  const el = e.target;
  const antes = el.selectionStart ?? el.value.length;
  const digitosAIzquierda = limpiar(el.value.slice(0, antes)).length;
  const limpio = limpiar(el.value);
  texto.value = formatear(limpio);
  el.value = texto.value;
  modelo.value = limpio === '' || limpio === '.' ? null : Number(limpio);

  // El cursor se recoloca contando los caracteres útiles que había a su izquierda.
  let pos = 0;
  let vistos = 0;
  while (pos < texto.value.length && vistos < digitosAIzquierda) {
    if (/[\d.]/.test(texto.value[pos])) vistos++;
    pos++;
  }
  el.setSelectionRange?.(pos, pos);
}

function alSalir() {
  // «150,000.5» → «150,000.50»
  if (modelo.value !== null && texto.value.includes('.')) texto.value = `${formatear(String(Math.trunc(modelo.value)))}.${(texto.value.split('.')[1] ?? '').padEnd(2, '0')}`;
}
defineExpose({ enfocar: () => entrada.value?.focus() });
</script>

<template>
  <div class="relative">
    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm font-semibold text-ink-muted" aria-hidden="true">$</span>
    <input
      v-bind="$attrs"
      ref="entrada"
      :value="mostrado"
      type="text"
      inputmode="decimal"
      autocomplete="off"
      class="field pl-7 pr-14 tabular"
      @input="alEscribir"
      @blur="alSalir"
    />
    <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs font-semibold text-ink-muted" aria-hidden="true">{{ props.moneda }}</span>
  </div>
</template>
