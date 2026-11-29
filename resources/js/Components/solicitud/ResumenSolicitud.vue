<script setup>
import LienzoCeldas from '../LienzoCeldas.vue';
import StatusBadge from '../ui/StatusBadge.vue';

/**
 * Resumen de solo lectura de lo que el solicitante envió: datos fiscales, descripción, recintos (con vista previa
 * del plano plegada, para no pintar 10 mallas a la vez) y documentos. Pensado para reutilizarse en el expediente
 * del administrador (Fase 2.2).
 */
defineProps({
  /** Solicitud completa tal como la entrega `SolicitudResource` (con `recintos[].layout_json` si se pidió el plano). */
  solicitud: { type: Object, required: true },
});

const TIPOS_DOC = { constancia_fiscal: 'Constancia fiscal', identificacion_oficial: 'Identificación oficial', acta_constitutiva: 'Acta constitutiva', contrato: 'Contrato', comprobante_pago: 'Comprobante de pago', firma_digital: 'Firma digital' };
const ESTATUS_DOC = { verificado: ['Verificado', 'text-cta dark:text-emerald-300'], rechazado: ['Devuelto', 'text-danger dark:text-rose-300'], pendiente: ['En revisión', 'text-ink-muted'] };
const estatusDe = (d) => ESTATUS_DOC[d.estatus ?? (d.verificado_at ? 'verificado' : 'pendiente')] ?? ESTATUS_DOC.pendiente;
const ESTILO = { asiento: 'bg-brand text-white', pasillo: 'bg-surface text-ink-muted border border-dashed border-line', escenario: 'bg-night-1 text-white', vacio: 'bg-transparent' };
const TEXTO = { escenario: 'E', pasillo: '' };
const ESCENARIO = { frontal: 'Frontal 2D', centro: 'Arena 360°' };

const CAMPOS = [
  ['razon_social', 'Razón social'], ['rfc', 'RFC'], ['regimen_fiscal', 'Régimen fiscal'], ['domicilio_fiscal', 'Domicilio fiscal'],
  ['codigo_postal_fiscal', 'Código postal'], ['representante_legal', 'Representante legal'], ['telefono_contacto', 'Teléfono de contacto'], ['correo_facturacion', 'Correo de facturación'],
];
const tamanio = (b) => (b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);
</script>

<template>
  <section data-testid="resumen-solicitud" class="space-y-6" aria-labelledby="t-resumen-solicitud">
    <h2 id="t-resumen-solicitud" class="text-lg font-black text-ink">Lo que enviaste</h2>

    <div class="card p-6" aria-labelledby="t-resumen-fiscal">
      <h3 id="t-resumen-fiscal" class="text-sm font-bold text-ink">Datos fiscales</h3>
      <dl v-if="solicitud.rfc" class="mt-3 grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2 [&>div]:min-w-0 [&_dd]:break-words">
        <div v-for="[k, etiqueta] in CAMPOS" :key="k" class="min-w-0">
          <dt class="text-xs text-ink-muted">{{ etiqueta }}</dt>
          <dd class="break-words text-ink">{{ solicitud[k] || '—' }}</dd>
        </div>
      </dl>
      <p v-else class="mt-2 text-sm text-ink-muted">Se reutilizaron los datos fiscales de tu cuenta de organizador.</p>
    </div>

    <div class="card p-6" aria-labelledby="t-resumen-desc">
      <h3 id="t-resumen-desc" class="text-sm font-bold text-ink">Descripción</h3>
      <p data-testid="resumen-descripcion" class="mt-2 whitespace-pre-line text-sm text-ink-muted">{{ solicitud.descripcion || 'No agregaste una descripción.' }}</p>
    </div>

    <div class="space-y-3" aria-labelledby="t-resumen-recintos">
      <h3 id="t-resumen-recintos" class="text-sm font-bold text-ink">Recintos enviados ({{ solicitud.recintos?.length ?? 0 }})</h3>
      <article v-for="r in solicitud.recintos" :key="r.id" data-testid="resumen-recinto" class="card space-y-2 p-5">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div class="min-w-0">
            <p class="font-bold text-ink">{{ r.nombre }}</p>
            <p class="text-xs text-ink-muted">{{ r.ubicacion }}<template v-if="r.ciudad"> · {{ r.ciudad }}</template></p>
          </div>
          <StatusBadge dominio="revision" :valor="r.estatus_revision" />
        </div>
        <p class="text-xs text-ink-muted">Aforo {{ r.capacidad_declarada }} · {{ r.filas }} filas × {{ r.columnas }} columnas · {{ ESCENARIO[r.tipo_escenario] ?? r.tipo_escenario }}</p>
        <details v-if="r.layout_json?.length" class="group">
          <summary class="cursor-pointer text-xs font-bold text-brand-text hover:underline">Ver el plano</summary>
          <div class="mt-3">
            <LienzoCeldas :celdas="r.layout_json" :columnas="r.columnas" :tam="1.25" solo-lectura :etiqueta="`Plano de ${r.nombre}`"
              :clases="(c) => ESTILO[c.tipo]" :texto="(c) => TEXTO[c.tipo] ?? ''" :titulo="(c) => c.tipo" />
          </div>
        </details>
      </article>
    </div>

    <div class="card p-6" aria-labelledby="t-resumen-docs">
      <h3 id="t-resumen-docs" class="text-sm font-bold text-ink">Documentos</h3>
      <ul v-if="solicitud.documentos?.length" class="mt-3 divide-y divide-line/50 text-sm">
        <li v-for="d in solicitud.documentos" :key="d.id" data-testid="resumen-documento" class="flex flex-wrap items-center justify-between gap-2 py-2">
          <span class="min-w-0 flex-1 basis-40"><span class="font-semibold text-ink">{{ TIPOS_DOC[d.tipo] ?? d.tipo }}</span><span class="block truncate text-xs text-ink-muted" :title="d.nombre_original">{{ d.nombre_original }} · {{ tamanio(d.tamano_bytes) }}</span></span>
          <span class="text-xs font-semibold" :class="estatusDe(d)[1]">{{ estatusDe(d)[0] }}</span>
        </li>
      </ul>
      <p v-else class="mt-2 text-sm text-ink-muted">Aún no hay documentos cargados.</p>
    </div>
  </section>
</template>
