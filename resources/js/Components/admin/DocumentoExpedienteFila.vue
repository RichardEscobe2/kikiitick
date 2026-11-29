<script setup>
import { computed } from 'vue';
import { Ban, CircleHelp, Download, ShieldCheck } from 'lucide-vue-next';

/** Una fila del expediente: tipo, archivo, estatus (con texto e icono) y acciones Verificar / Rechazar / Descargar. */
const props = defineProps({
  documento: { type: Object, required: true },
  trabajando: { type: Boolean, default: false },
  /** Si es false (solicitud cerrada) solo se puede descargar. */
  revisable: { type: Boolean, default: true },
});
const emit = defineEmits(['verificar', 'rechazar', 'descargar']);

const TIPOS = { constancia_fiscal: 'Constancia fiscal', identificacion_oficial: 'Identificación oficial', acta_constitutiva: 'Acta constitutiva', contrato: 'Contrato', comprobante_pago: 'Comprobante de pago', firma_digital: 'Firma digital' };
const nombre = computed(() => TIPOS[props.documento.tipo] ?? props.documento.tipo);
// El contrato lo sube el administrador: no se «revisa».
const esRevisable = computed(() => props.revisable && props.documento.tipo !== 'contrato');
const estatus = computed(() => props.documento.estatus ?? (props.documento.verificado_at ? 'verificado' : 'pendiente'));
</script>

<template>
  <li data-testid="documento" :data-estatus="estatus" class="min-w-0 space-y-2 py-3 text-sm">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <span class="flex min-w-0 max-w-full flex-1 basis-48 items-baseline gap-1"><span class="shrink-0 font-semibold text-ink">{{ nombre }}</span> <span class="min-w-0 truncate text-ink-muted" :title="documento.nombre_original">· {{ documento.nombre_original }}</span></span>
      <span class="inline-flex flex-wrap items-center gap-2">
        <span v-if="estatus === 'verificado'" class="badge-ok" data-testid="estatus-documento"><ShieldCheck class="size-3.5" aria-hidden="true" /> Verificado</span>
        <span v-else-if="estatus === 'rechazado'" class="badge-danger" data-testid="estatus-documento"><Ban class="size-3.5" aria-hidden="true" /> Devuelto / Rechazado</span>
        <span v-else class="badge-warn" data-testid="estatus-documento"><CircleHelp class="size-3.5" aria-hidden="true" /> Pendiente</span>
        <template v-if="esRevisable">
          <button v-if="estatus !== 'verificado'" type="button" data-testid="verificar" class="btn-ghost px-3 py-1 text-xs" :disabled="trabajando" :aria-label="`Verificar ${nombre}`" @click="emit('verificar', documento)">Verificar</button>
          <button v-if="estatus !== 'rechazado'" type="button" data-testid="rechazar" class="btn-ghost px-3 py-1 text-xs text-danger dark:text-rose-300" :disabled="trabajando" :aria-label="`Rechazar ${nombre}`" @click="emit('rechazar', documento)">Rechazar</button>
        </template>
        <button type="button" class="btn-ghost px-3 py-1 text-xs" :disabled="trabajando" :aria-label="`Descargar ${documento.nombre_original}`" @click="emit('descargar', documento)"><Download class="size-3.5" aria-hidden="true" /> Descargar</button>
      </span>
    </div>
    <p v-if="estatus === 'rechazado' && documento.motivo_rechazo" data-testid="motivo-documento" class="rounded-lg bg-danger-soft px-3 py-2 text-xs text-danger dark:text-rose-200"><strong>Motivo:</strong> {{ documento.motivo_rechazo }} <span class="block opacity-80">El solicitante debe volver a subir este documento.</span></p>
    <p v-else-if="estatus === 'rechazado'" data-testid="motivo-documento" class="rounded-lg bg-danger-soft px-3 py-2 text-xs text-danger dark:text-rose-200">El solicitante debe volver a subir este documento.</p>
  </li>
</template>
