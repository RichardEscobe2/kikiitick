<script setup>
import { ZONA } from '../../utils/zona';
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { MessageSquareText, Send } from 'lucide-vue-next';
import FormField from '../ui/FormField.vue';
import { useApi } from '../../composables/useApi';

/**
 * Hilo de aclaraciones entre el solicitante y un administrador (A-04). Mismo componente para los dos lados: `autor`
 * decide qué rutas usa y cómo se rotulan los mensajes. Solo se escribe mientras la solicitud está abierta.
 */
const props = defineProps({
  solicitudId: { type: Number, required: true },
  autor: { type: String, default: 'solicitante', validator: (v) => ['solicitante', 'admin'].includes(v) },
});

const api = useApi();
const base = computed(() => (props.autor === 'admin' ? `/api/admin/solicitudes-organizador/${props.solicitudId}/comentarios` : `/api/solicitudes-organizador/${props.solicitudId}/comentarios`));
const MAX = 1000;

const mensajes = ref([]);
const abierta = ref(true);
const texto = ref('');
const cargando = ref(true);
const enviando = ref(false);
const error = ref('');

const hora = (iso) => (iso ? new Date(iso).toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'medium', timeStyle: 'short' }) : '');
const esMio = (m) => m.rol_autor === props.autor;

async function cargar() {
  try {
    const r = await api.get(base.value, { silencioso: true });
    mensajes.value = r.data ?? [];
    abierta.value = r.abierta ?? true;
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
}

async function enviar() {
  error.value = '';
  if (texto.value.trim().length < 2) { error.value = 'Escribe tu mensaje.'; return; }
  enviando.value = true;
  try {
    await api.post(base.value, { cuerpo: texto.value.trim() }, { silencioso: true });
    texto.value = '';
    await cargar();
  } catch (e) {
    error.value = e.message;
  } finally {
    enviando.value = false;
  }
}

onMounted(cargar);
defineExpose({ recargar: cargar });
</script>

<template>
  <section data-testid="aclaraciones" class="card space-y-4 p-6" aria-labelledby="t-aclaraciones">
    <h2 id="t-aclaraciones" class="flex items-center gap-2 text-sm font-bold text-ink"><MessageSquareText class="size-4 text-brand-text" aria-hidden="true" /> Aclaraciones</h2>

    <Esqueleto v-if="cargando" texto="Cargando mensajes…" class="text-sm text-ink-muted" />
    <p v-else-if="!mensajes.length" data-testid="sin-mensajes" class="text-sm text-ink-muted">{{ autor === 'admin' ? 'El solicitante no ha escrito.' : 'Si tienes una duda sobre tu cotización, escríbela aquí y un administrador te responde.' }}</p>
    <ul v-else class="space-y-3" aria-live="polite">
      <li v-for="m in mensajes" :key="m.id" data-testid="mensaje" :data-autor="m.rol_autor" class="flex" :class="esMio(m) ? 'justify-end' : 'justify-start'">
        <div class="max-w-[85%] rounded-2xl px-4 py-2.5 text-sm" :class="esMio(m) ? 'bg-brand-soft text-ink' : 'border border-line bg-surface-low text-ink'">
          <p class="text-xs font-bold text-ink-muted">{{ esMio(m) ? 'Tú' : m.autor }} · <span class="font-normal">{{ hora(m.creado_en) }}</span></p>
          <p class="mt-0.5 whitespace-pre-line break-words">{{ m.cuerpo }}</p>
        </div>
      </li>
    </ul>

    <form v-if="abierta" class="space-y-2" novalidate @submit.prevent="enviar">
      <FormField v-slot="{ id, describedby }" :label="autor === 'admin' ? 'Responder al solicitante' : 'Solicitar aclaración o dejar un comentario'" :error="error">
        <textarea :id="id" v-model="texto" data-testid="mensaje-texto" class="field min-h-20" :maxlength="MAX" :aria-describedby="describedby" />
      </FormField>
      <div class="flex items-center justify-between gap-3">
        <span class="text-xs text-ink-muted tabular" :class="texto.length > MAX - 50 ? 'font-semibold text-amber-700 dark:text-amber-300' : ''">{{ texto.length }} / {{ MAX }}</span>
        <button type="submit" data-testid="enviar-mensaje" class="btn-primary px-4 py-2 text-sm" :disabled="enviando || !texto.trim()"><Send class="size-4" aria-hidden="true" /> {{ enviando ? 'Enviando…' : 'Enviar' }}</button>
      </div>
    </form>
    <p v-else class="text-xs text-ink-muted">La solicitud ya está cerrada: el hilo queda solo de consulta.</p>
  </section>
</template>
