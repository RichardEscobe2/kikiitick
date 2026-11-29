<script setup>
import { computed, ref, watch } from 'vue';
import { ChevronDown } from 'lucide-vue-next';
import { OTRO_PAIS, PAISES, paisPorIso, separarTelefono, unirTelefono } from '../../utils/telefono';

/** Teléfono en un solo grupo: país y lada a la izquierda, número local a la derecha. El modelo es «+lada número». */
const modelo = defineModel({ type: String, default: '' });
defineProps({
  id: { type: String, default: undefined },
  describedby: { type: String, default: undefined },
  invalid: { type: Boolean, default: false },
});

const iso = ref('MX');
const local = ref('');
const pais = computed(() => paisPorIso(iso.value));
const opciones = [...PAISES, OTRO_PAIS];

// Lo que llega de fuera se reparte entre los dos controles; con el campo vacío se conserva el país elegido.
watch(modelo, (v) => {
  if ((v || '') === unirTelefono(iso.value, local.value)) return;
  const partes = separarTelefono(v);
  if (v) iso.value = partes.iso;
  local.value = partes.local;
}, { immediate: true });

const publicar = () => { modelo.value = unirTelefono(iso.value, local.value); };

const escribir = (evento) => {
  const texto = evento.target.value.trim();
  // Pegar un número con «+» cambia también el país.
  if (texto.startsWith('+')) {
    const partes = separarTelefono(texto);
    iso.value = partes.iso;
    local.value = partes.local.slice(0, paisPorIso(partes.iso).maximo);
  } else {
    local.value = texto.replace(/\D/g, '').slice(0, pais.value.maximo);
  }
  evento.target.value = local.value;
  publicar();
};

const cambiarPais = (evento) => {
  iso.value = evento.target.value;
  local.value = local.value.slice(0, pais.value.maximo);
  publicar();
};
</script>

<template>
  <div data-testid="campo-telefono" class="flex w-full min-w-0 items-stretch overflow-hidden rounded-xl border bg-surface focus-within:ring-2"
    :class="invalid ? 'border-danger focus-within:ring-danger/20' : 'border-line focus-within:border-brand focus-within:ring-brand/30'">
    <div class="relative shrink-0 border-r border-line bg-surface-low">
      <select :value="iso" data-testid="pais-telefono" aria-label="País y lada"
        class="tabular h-full min-h-11 cursor-pointer appearance-none bg-transparent py-2.5 pr-8 pl-3 text-base font-semibold text-ink focus:outline-none focus-visible:bg-brand-soft escritorio:text-sm"
        @change="cambiarPais">
        <option v-for="p in opciones" :key="p.iso" :value="p.iso" :title="p.nombre" class="bg-surface text-ink">{{ p.bandera }} {{ p.iso === 'OTRO' ? 'Otro +' : `${p.iso} ${p.lada}` }}</option>
      </select>
      <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-ink-muted" aria-hidden="true" />
    </div>
    <input :id="id" :value="local" type="tel" inputmode="numeric" autocomplete="tel-national" data-testid="numero-telefono"
      :placeholder="iso === 'OTRO' ? 'Prefijo y número' : `${pais.maximo} dígitos`" :aria-invalid="invalid" :aria-describedby="describedby"
      class="tabular min-h-11 w-full min-w-0 flex-1 bg-transparent px-3.5 py-2.5 text-base tracking-wide text-ink placeholder:text-ink-muted focus:outline-none escritorio:text-sm"
      @input="escribir" />
  </div>
</template>
