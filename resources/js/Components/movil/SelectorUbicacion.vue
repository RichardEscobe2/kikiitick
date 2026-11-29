<script setup>
import { computed, ref, watch } from 'vue';
import { Check, ChevronRight, LoaderCircle, LocateFixed, MapPin } from 'lucide-vue-next';
import ModalBase from '../ui/ModalBase.vue';
import { useUbicacion } from '../../composables/useUbicacion';

/** Ubicación en la cabecera de la portada móvil: disparador compacto y hoja inferior con GPS y lista de ciudades. */
const { ciudad, ciudades, total, elegir, detectar, selectorPedido } = useUbicacion();

const abierta = ref(false);
const buscando = ref(false);
const aviso = ref(null);
watch(abierta, (v) => { if (v) aviso.value = null; });
watch(selectorPedido, (v) => { if (v) { selectorPedido.value = false; abierta.value = true; } }, { immediate: true });

const etiqueta = computed(() => ciudad.value || 'Todas las ciudades');
const opciones = computed(() => [{ valor: '', nombre: 'Todas las ciudades', total: total.value }, ...ciudades.value.map((c) => ({ valor: c.nombre, nombre: c.nombre, total: c.total }))]);

const usarUbicacion = async () => {
  buscando.value = true;
  aviso.value = null;
  aviso.value = await detectar();
  buscando.value = false;
};

const seleccionar = (valor) => {
  elegir(valor);
  abierta.value = false;
};
</script>

<template>
  <div class="flex min-w-0 flex-1">
    <button type="button" data-testid="selector-ubicacion" aria-haspopup="dialog" :aria-expanded="abierta" :aria-label="`Ubicación: ${etiqueta}. Cambiar`" class="-ml-1 flex min-h-11 min-w-0 max-w-full cursor-pointer items-center gap-1.5 rounded-xl px-1 text-left active:bg-surface-low" @click="abierta = true">
      <MapPin class="size-5 shrink-0 text-brand-text" aria-hidden="true" />
      <span class="truncate text-base font-bold text-ink" data-testid="ciudad-activa">{{ etiqueta }}</span>
      <ChevronRight class="size-4 shrink-0 text-ink-muted" aria-hidden="true" />
    </button>

    <ModalBase v-model="abierta" titulo="Elige tu ubicación" tamano="sm">
      <div class="space-y-4">
        <div>
          <button type="button" data-testid="usar-ubicacion" class="btn-primary flex min-h-12 w-full items-center justify-center gap-2 text-sm" :disabled="buscando" :aria-busy="buscando" @click="usarUbicacion">
            <LoaderCircle v-if="buscando" class="size-5 animate-spin" aria-hidden="true" />
            <LocateFixed v-else class="size-5" aria-hidden="true" />
            {{ buscando ? 'Buscando tu ubicación…' : 'Usar mi ubicación actual' }}
          </button>
          <p class="mt-1.5 text-center text-xs text-ink-muted">Se compara en tu dispositivo; no se envía ni se guarda.</p>
          <p v-if="aviso" role="status" data-testid="aviso-ubicacion" :data-ok="String(aviso.ok)" class="mt-2 rounded-xl p-3 text-sm" :class="aviso.ok ? 'bg-brand-soft text-brand-text' : 'bg-surface-low text-ink'">{{ aviso.mensaje }}</p>
        </div>

        <ul role="radiogroup" aria-label="Sedes disponibles" class="divide-y divide-line/50">
          <li v-for="o in opciones" :key="o.valor" role="none">
            <button type="button" role="radio" :data-ciudad="o.valor" :aria-checked="ciudad === o.valor" class="flex min-h-12 w-full cursor-pointer items-center gap-3 py-2 text-left active:bg-surface-low" @click="seleccionar(o.valor)">
              <span class="min-w-0 flex-1 truncate text-sm" :class="ciudad === o.valor ? 'font-bold text-brand-text' : 'font-medium text-ink'" :title="o.nombre">{{ o.nombre }}</span>
              <span class="shrink-0 text-xs text-ink-muted">{{ o.total }} {{ o.total === 1 ? 'evento' : 'eventos' }}</span>
              <Check class="size-5 shrink-0 text-brand-text" :class="ciudad === o.valor ? '' : 'invisible'" aria-hidden="true" />
            </button>
          </li>
        </ul>
      </div>
    </ModalBase>
  </div>
</template>
