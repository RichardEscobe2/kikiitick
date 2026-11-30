<script setup>
import { computed, reactive, watch } from 'vue';
import { useRoute } from 'vue-router';
import { ShieldCheck } from 'lucide-vue-next';
import ModalBase from '../ui/ModalBase.vue';
import { useConsentimiento } from '../../composables/useConsentimiento';
import { useEsMovil } from '../../composables/useDispositivo';

/** Aviso de privacidad y cookies: tarjeta que no bloquea la página y ajustes detallados bajo demanda. */
const props = defineProps({
  /** Instancia que vive dentro de la tarjeta de acceso (la global de App.vue cede ahí su sitio). */
  enTarjeta: { type: Boolean, default: false },
});
const route = useRoute();
const esMovil = useEsMovil();
const { consentimiento, configurando, pendiente, guardar, aceptarTodas, soloEsenciales, configurar } = useConsentimiento();

const seleccion = reactive({ preferencias: false, analitica: false });
watch(configurando, (abierto) => {
  if (!abierto) return;
  seleccion.preferencias = consentimiento.value?.preferencias ?? false;
  seleccion.analitica = consentimiento.value?.analitica ?? false;
});
// Con una barra de acción propia (comprar, pagar, vender) la tarjeta va arriba para no taparla.
const arriba = computed(() => Boolean(route?.meta?.sinBarra || route?.meta?.compacto));
// En acceso y registro desde un teléfono, flotar tapaba el botón principal: ahí el aviso va debajo, dentro de la página.
const dentroDeTarjeta = computed(() => Boolean(esMovil.value && route?.meta?.avisoEnTarjeta));
const visible = computed(() => pendiente.value && !configurando.value && props.enTarjeta === dentroDeTarjeta.value);
const posicion = computed(() => {
  if (props.enTarjeta) return 'mt-4 w-full max-w-md';
  if (!esMovil.value) return 'fixed z-[45] bottom-4 right-4 w-[26rem]';

  return arriba.value ? 'fixed z-[45] inset-x-3 top-16' : 'fixed z-[45] inset-x-3 bottom-[calc(4.5rem+env(safe-area-inset-bottom))]';
});
const OPCIONES = [
  { id: 'preferencias', titulo: 'Preferencias y ubicación', detalle: 'Recordar en este dispositivo la ciudad y la vista que elijas. Tu ubicación se compara aquí y no se envía.' },
  { id: 'analitica', titulo: 'Analítica de uso', detalle: 'Hoy KikiiTick no usa herramientas de analítica. Si se incorporan, solo se activarán con este permiso.' },
];
</script>

<template>
  <section v-if="visible" data-testid="aviso-cookies" aria-labelledby="t-cookies" class="aparece rounded-2xl border border-line/70 bg-surface p-4 shadow-pop print:hidden" :class="posicion">
    <h2 id="t-cookies" class="flex items-center gap-2 text-sm font-extrabold text-ink"><ShieldCheck class="size-5 shrink-0 text-brand-text" aria-hidden="true" /> Aviso de privacidad y cookies</h2>
    <p class="mt-1.5 text-xs leading-relaxed text-ink-muted">Usamos cookies esenciales para tu sesión y la seguridad. Con tu permiso, recordamos preferencias como tu ciudad y, si algún día la hay, mediremos el uso. <router-link to="/privacidad" class="font-bold text-brand-text underline">Aviso de privacidad</router-link></p>
    <div class="mt-3 grid grid-cols-2 gap-2">
      <button type="button" data-testid="cookies-esenciales" class="btn-ghost min-h-11 px-3 text-sm" @click="soloEsenciales">Solo esenciales</button>
      <button type="button" data-testid="cookies-todas" class="btn-primary min-h-11 px-3 text-sm" @click="aceptarTodas">Aceptar todas</button>
    </div>
    <button type="button" data-testid="cookies-configurar" class="mt-1 min-h-11 w-full cursor-pointer text-sm font-bold text-brand-text hover:underline" @click="configurar">Configurar</button>
  </section>

  <ModalBase v-if="!enTarjeta" v-model="configurando" titulo="Preferencias de cookies" tamano="sm">
    <div class="space-y-3" data-testid="preferencias-cookies">
      <div class="flex items-start gap-3 rounded-2xl bg-surface-low p-3">
        <div class="min-w-0 flex-1">
          <p class="text-sm font-bold text-ink">Esenciales</p>
          <p class="text-xs text-ink-muted">Sesión, seguridad y esta misma elección.</p>
        </div>
        <span class="badge-ok shrink-0">Siempre activas</span>
      </div>
      <button v-for="o in OPCIONES" :key="o.id" type="button" role="switch" :data-opcion="o.id" :aria-checked="seleccion[o.id]" class="flex min-h-14 w-full cursor-pointer items-start gap-3 rounded-2xl bg-surface-low p-3 text-left" @click="seleccion[o.id] = !seleccion[o.id]">
        <span class="min-w-0 flex-1">
          <span class="block text-sm font-bold text-ink">{{ o.titulo }}</span>
          <span class="block text-xs text-ink-muted">{{ o.detalle }}</span>
        </span>
        <span class="mt-0.5 flex h-6 w-11 shrink-0 items-center rounded-full p-0.5 transition-colors" :class="seleccion[o.id] ? 'bg-brand' : 'bg-ink-muted/30'" aria-hidden="true"><span class="size-5 rounded-full bg-white shadow transition-transform" :class="seleccion[o.id] ? 'translate-x-5' : ''" /></span>
      </button>
      <button type="button" data-testid="cookies-guardar" class="btn-primary min-h-12 w-full text-sm" @click="guardar({ ...seleccion })">Guardar selección</button>
    </div>
  </ModalBase>
</template>
