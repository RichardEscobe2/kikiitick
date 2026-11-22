<script setup>
import { ref } from 'vue';
import { Trash2, TriangleAlert } from 'lucide-vue-next';
import LienzoCeldas from '../LienzoCeldas.vue';
import FormField from '../ui/FormField.vue';
import { usePlanoRecinto } from '../../composables/usePlanoRecinto';
import { onKeydownNombre, sanearNombre } from '../../composables/useSaneoFormulario';

/**
 * Un recinto del asistente B2B: sus datos, el aforo máximo y el plano, que se redibuja solo al cambiar tipo,
 * filas, columnas o pasillos (`usePlanoRecinto`). El objeto `recinto` es el del asistente: se edita en su sitio y
 * el borrador se guarda con `guardar`.
 */
const props = defineProps({
  recinto: { type: Object, required: true },
  numero: { type: Number, required: true },
  /** Errores de validación del envío: { nombre, ubicacion, capacidad_declarada, plano } */
  errores: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['quitar', 'guardar']);

const p = usePlanoRecinto(props.recinto);
const herramienta = ref('asiento');

const HERRAMIENTAS = [
  { id: 'asiento', etiqueta: 'Asiento' },
  { id: 'pasillo', etiqueta: 'Pasillo' },
  { id: 'escenario', etiqueta: 'Escenario' },
  { id: 'vacio', etiqueta: 'Vacío' },
];
const ESTILO = { asiento: 'bg-brand text-white', pasillo: 'bg-surface text-ink-muted border border-dashed border-line', escenario: 'bg-night-1 text-white', vacio: 'bg-transparent' };
const TEXTO = { escenario: 'E', pasillo: '' };
const BARRA = { neutro: 'bg-brand', aviso: 'bg-amber-500', exceso: 'bg-danger' };
const TEXTO_CONTADOR = { neutro: 'text-ink-muted', aviso: 'text-amber-800 dark:text-amber-300', exceso: 'text-danger dark:text-rose-300' };

const pintar = (i) => {
  if (!props.recinto.plano) return;
  props.recinto.plano.celdas[i].tipo = herramienta.value;
  p.marcarEditado();
};
const alCambiarAforo = () => { p.sugerirParaAforo(); emit('guardar'); };
</script>

<template>
  <article data-testid="recinto" class="card space-y-4 p-6">
    <div class="flex items-center justify-between">
      <h2 class="text-sm font-bold text-ink">Recinto {{ numero }}</h2>
      <button type="button" class="btn-ghost px-2 py-1 text-xs" :aria-label="`Quitar recinto ${numero}`" @click="emit('quitar')"><Trash2 class="size-4" aria-hidden="true" /> Quitar</button>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
      <FormField v-slot="{ id, describedby, invalid }" label="Aforo máximo" requerido ayuda="Cuántas personas caben. Con él proponemos el plano; los asientos no pueden superarlo." :error="errores.capacidad_declarada" class="sm:col-span-2">
        <input :id="id" v-model="recinto.capacidad_declarada" data-testid="aforo-maximo" type="number" min="1" max="100000" class="field sm:max-w-xs" :aria-invalid="invalid" :aria-describedby="describedby" @change="alCambiarAforo" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Nombre del recinto" requerido :error="errores.nombre">
        <input :id="id" v-model="recinto.nombre" class="field" maxlength="250" :aria-invalid="invalid" :aria-describedby="describedby" @keydown="onKeydownNombre" @input="recinto.nombre = sanearNombre(recinto.nombre)" @change="emit('guardar')" />
      </FormField>
      <FormField v-slot="{ id, describedby, invalid }" label="Ubicación" requerido :error="errores.ubicacion">
        <input :id="id" v-model="recinto.ubicacion" class="field" maxlength="255" :aria-invalid="invalid" :aria-describedby="describedby" @change="emit('guardar')" />
      </FormField>
      <FormField v-slot="{ id, describedby }" label="Ciudad" ayuda="Opcional. Se usa para el filtro de ciudades de la cartelera." class="sm:col-span-2">
        <input :id="id" v-model="recinto.ciudad" class="field" maxlength="80" :aria-describedby="describedby" @change="emit('guardar')" />
      </FormField>
    </div>

    <fieldset class="grid gap-4 sm:grid-cols-2" :disabled="!p.aforo.value">
      <legend class="mb-2 text-sm font-bold text-ink">Plano del recinto</legend>
      <p v-if="!p.aforo.value" class="text-xs text-ink-muted sm:col-span-2">Indica primero el aforo máximo (1 a 100,000) para dibujar el plano.</p>
      <FormField v-slot="{ id, describedby }" label="Tipo de escenario">
        <select :id="id" v-model="recinto.tipo" class="field" :aria-describedby="describedby" @change="p.marcarDimensiones(); emit('guardar')">
          <option value="frontal">Frontal 2D</option>
          <option value="centro">Arena 360°</option>
        </select>
      </FormField>
      <FormField v-slot="{ id, describedby }" label="Filas de asientos">
        <input :id="id" v-model.number="recinto.filas" type="number" min="1" max="26" class="field" :aria-describedby="describedby" @input="p.marcarDimensiones()" @change="emit('guardar')" />
      </FormField>
      <FormField v-slot="{ id, describedby }" label="Asientos por fila">
        <input :id="id" v-model.number="recinto.asientosPorFila" type="number" min="1" max="40" class="field" :aria-describedby="describedby" @input="p.marcarDimensiones()" @change="emit('guardar')" />
      </FormField>
      <FormField v-slot="{ id, describedby }" label="Pasillos" ayuda="Opcional. Posiciones separadas por coma, por ejemplo 5,10.">
        <input :id="id" v-model="recinto.pasillos" class="field" :aria-describedby="describedby" @input="p.marcarDimensiones()" @change="emit('guardar')" />
      </FormField>
    </fieldset>

    <p v-if="p.errorParametros.value" data-testid="error-parametros" role="alert" class="text-xs font-semibold text-danger dark:text-rose-300">{{ p.errorParametros.value }}</p>

    <div v-if="p.pendienteRegenerar.value" data-testid="aviso-regenerar" role="alert" class="flex flex-wrap items-center gap-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
      <TriangleAlert class="size-5 shrink-0" aria-hidden="true" />
      <p class="min-w-0 flex-1">Cambiaste las dimensiones. Regenerar descartará los cambios manuales del plano.</p>
      <button type="button" data-testid="regenerar" class="btn-soft px-3 py-1.5 text-xs" @click="p.regenerar(); emit('guardar')">Regenerar</button>
      <button type="button" data-testid="mantener" class="btn-ghost px-3 py-1.5 text-xs" @click="p.mantenerPlano()">Mantener plano actual</button>
    </div>

    <div v-if="recinto.plano" class="space-y-3">
      <div class="flex flex-wrap items-center gap-2" role="radiogroup" aria-label="Herramienta de dibujo">
        <button v-for="h in HERRAMIENTAS" :key="h.id" type="button" role="radio" :aria-checked="herramienta === h.id"
          :class="['rounded-lg border-2 px-3 py-1.5 text-xs font-bold', herramienta === h.id ? 'border-brand bg-brand-soft text-brand-text' : 'border-line text-ink-muted']" @click="herramienta = h.id">{{ h.etiqueta }}</button>
        <button type="button" class="btn-ghost ml-auto px-3 py-1.5 text-xs" @click="p.regenerar(); emit('guardar')">Regenerar plano</button>
      </div>

      <div class="space-y-1.5" aria-live="polite">
        <p data-testid="aforo-recinto" class="text-xs font-semibold" :class="TEXTO_CONTADOR[p.nivel.value]">{{ p.asientos.value }} de {{ p.aforo.value || 0 }} asientos</p>
        <div class="h-1.5 overflow-hidden rounded-full bg-line/70" role="progressbar" aria-label="Asientos del plano respecto al aforo máximo" :aria-valuenow="p.asientos.value" aria-valuemin="0" :aria-valuemax="p.aforo.value || 0">
          <div class="h-full rounded-full transition-[width]" :class="BARRA[p.nivel.value]" :style="{ width: `${Math.round(p.ocupacion.value * 100)}%` }"></div>
        </div>
        <div v-if="p.excede.value" data-testid="aviso-excede" class="flex flex-wrap items-center gap-3 pt-1">
          <p class="min-w-0 flex-1 text-xs font-semibold text-danger dark:text-rose-300">Tu plano tiene {{ p.asientos.value }} asientos y el aforo máximo es {{ p.aforo.value }}. Sobran {{ p.sobrantes.value }}.</p>
          <button type="button" data-testid="ajustar-aforo" class="btn-secondary px-3 py-1.5 text-xs" @click="p.ajustarAlAforo(); emit('guardar')">Ajustar al aforo</button>
        </div>
      </div>

      <LienzoCeldas :celdas="recinto.plano.celdas" :columnas="recinto.plano.columnas" :tam="1.5" :etiqueta="`Plano del recinto ${numero}`"
        :clases="(c) => ESTILO[c.tipo]" :texto="(c) => TEXTO[c.tipo] ?? ''" :titulo="(c) => c.tipo"
        @pintar="pintar" @fin="emit('guardar')" />
    </div>
    <p v-if="errores.plano" role="alert" class="text-xs font-semibold text-danger dark:text-rose-300">{{ errores.plano }}</p>
  </article>
</template>
