<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { BadgeCheck, CircleCheck, Clock, Copy, LoaderCircle, Send } from 'lucide-vue-next';
import ModalBase from '../ui/ModalBase.vue';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { useNativo } from '../../composables/useNativo';
import { mostrarTelefono, normalizarTelefono } from '../../utils/telefono';

/**
 * Estado del teléfono y su verificación con el bot de Telegram. La confirmación la da el servidor: mientras la hoja está
 * abierta se consulta cada 3 s (y al volver a la página).
 */
const props = defineProps({
  /** Lo que hay escrito en el campo, guardado o no. */
  telefono: { type: String, default: '' },
});

const CADA = 3000;
const api = useApi();
const { user, fetchUser } = useAuth();
const { abrirEnOtraApp } = useNativo();

const disponible = ref(null); // null: consultando
const abierto = ref(false);
const confirmarBaja = ref(false);
const solicitud = ref(null); // respuesta de iniciar-verificacion + vence
const botAbierto = ref(false);
const verificadoAhora = ref(false);
const terminada = ref(''); // motivo por el que la solicitud ya no sirve
const error = ref('');
const trabajando = ref(false);
const copiado = ref(false);
const ahora = ref(Date.now());
let sondeo = null;
let reloj = null;
let cierre = null;

const numero = computed(() => normalizarTelefono(props.telefono));
const verificado = computed(() => Boolean(user.value?.telefono_verificado_at) && numero.value === normalizarTelefono(user.value?.telefono));
const porTelegram = computed(() => Boolean(user.value?.telefono_verificado_at));
const restante = computed(() => Math.max(0, Math.round(((solicitud.value?.vence ?? 0) - ahora.value) / 1000)));
const tiempo = computed(() => `${Math.floor(restante.value / 60)}:${String(restante.value % 60).padStart(2, '0')}`);

onMounted(async () => {
  try { disponible.value = (await api.get('/api/perfil/telefono/estado', { silencioso: true })).telegram === 'disponible'; } catch { disponible.value = null; }
});

const parar = () => { clearInterval(sondeo); clearInterval(reloj); sondeo = reloj = null; };

const consultar = async () => {
  if (!abierto.value || !solicitud.value || verificadoAhora.value || terminada.value) return;
  let e;
  try { e = await api.get('/api/perfil/telefono/estado', { silencioso: true }); } catch { return; } // se reintenta solo
  if (!abierto.value) return;
  if (e.verificado && e.telefono === solicitud.value.telefono) {
    verificadoAhora.value = true;
    parar();
    await fetchUser();
    cierre = setTimeout(() => { abierto.value = false; }, 2200);
  } else if (!e.pendiente) {
    terminada.value = restante.value > 0 ? 'La solicitud ya no es válida. Genera un enlace nuevo.' : 'El enlace venció. Genera uno nuevo.';
    parar();
  } else {
    botAbierto.value = e.pendiente.bot_abierto;
  }
};

const empezarSondeo = () => {
  parar();
  sondeo = setInterval(consultar, CADA);
  reloj = setInterval(() => {
    ahora.value = Date.now();
    if (restante.value === 0 && !verificadoAhora.value) consultar();
  }, 1000);
};

const iniciar = async () => {
  error.value = '';
  verificadoAhora.value = false;
  trabajando.value = true;
  // Si el enlace anterior de este número sigue vivo, se vuelve a mostrar.
  const reutilizable = solicitud.value && !terminada.value && solicitud.value.telefono === numero.value && solicitud.value.vence > Date.now();
  try {
    if (!reutilizable) {
      const r = await api.post('/api/perfil/telefono/iniciar-verificacion', { telefono: numero.value }, { silencioso: true });
      solicitud.value = { ...r, vence: Date.now() + r.expires_in * 1000 };
      botAbierto.value = false;
    }
    terminada.value = '';
    ahora.value = Date.now();
    abierto.value = true;
    empezarSondeo();
  } catch (e) {
    error.value = Object.values(e.errores ?? {})[0]?.[0] ?? e.message;
  } finally {
    trabajando.value = false;
  }
};

const renovar = () => { solicitud.value = null; iniciar(); };

const abrirBot = (evento) => { if (abrirEnOtraApp(solicitud.value.deep_link)) evento.preventDefault(); };

const copiar = async () => {
  try {
    await navigator.clipboard.writeText(`/verificar ${solicitud.value.codigo_manual}`);
    copiado.value = true;
  } catch { /* sin portapapeles: el texto queda a la vista */ }
};

const desvincular = async () => {
  trabajando.value = true;
  error.value = '';
  try {
    await api.del('/api/perfil/telefono', undefined, { silencioso: true });
    confirmarBaja.value = false;
    solicitud.value = null;
    await fetchUser();
  } catch (e) {
    error.value = e.message;
  } finally {
    trabajando.value = false;
  }
};

const alVolver = () => { if (document.visibilityState === 'visible') consultar(); };
document.addEventListener('visibilitychange', alVolver);
watch(abierto, (v) => { if (!v) { parar(); clearTimeout(cierre); copiado.value = false; } });
watch(() => props.telefono, () => { error.value = ''; });
onBeforeUnmount(() => { parar(); clearTimeout(cierre); document.removeEventListener('visibilitychange', alVolver); });
</script>

<template>
  <div data-testid="verificar-telefono" class="mt-2 space-y-2">
    <template v-if="numero">
      <p v-if="verificado" data-testid="estado-telefono" class="badge-ok"><BadgeCheck class="size-3.5" aria-hidden="true" /> Verificado por Telegram<span v-if="user.telegram_username" class="font-normal"> · @{{ user.telegram_username }}</span></p>
      <p v-else data-testid="estado-telefono" class="badge-warn"><Clock class="size-3.5" aria-hidden="true" /> Pendiente de verificar</p>

      <p v-if="disponible === false && !verificado" class="text-sm text-ink-muted">La verificación por Telegram aún no está disponible.</p>
      <button v-else-if="disponible && !verificado" type="button" data-testid="vincular-telegram" class="btn-secondary min-h-12 w-full text-sm" :disabled="trabajando" @click="iniciar">
        <Send class="size-4" aria-hidden="true" /> {{ trabajando ? 'Preparando…' : 'Verificar por Telegram' }}
      </button>
    </template>
    <p v-else class="text-xs text-ink-muted">Escribe tu teléfono para poder verificarlo con Telegram.</p>

    <button v-if="porTelegram" type="button" data-testid="desvincular-telegram" class="min-h-11 cursor-pointer text-xs font-semibold text-ink-muted underline" @click="confirmarBaja = true">Desvincular Telegram</button>
    <p v-if="error && !abierto" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>

    <ModalBase v-model="abierto" titulo="Verificar por Telegram" :cerrar-al-click-fuera="false">
      <div v-if="verificadoAhora" data-testid="verificacion-lista" role="status" class="aparece flex flex-col items-center gap-3 py-6 text-center">
        <span class="flex size-20 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 motion-safe:animate-bounce dark:bg-emerald-950 dark:text-emerald-300" style="animation-iteration-count: 2"><CircleCheck class="size-11" aria-hidden="true" /></span>
        <p class="text-lg font-extrabold text-ink">Teléfono verificado</p>
        <p class="tabular text-sm text-ink-muted">{{ mostrarTelefono(solicitud.telefono) }}</p>
      </div>
      <div v-else-if="terminada" role="alert" class="space-y-4 text-center">
        <p class="text-sm font-semibold text-ink">{{ terminada }}</p>
        <button type="button" data-testid="renovar-enlace" class="btn-primary min-h-12 w-full text-sm" :disabled="trabajando" @click="renovar">Generar otro enlace</button>
        <p v-if="error" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
      </div>
      <div v-else-if="solicitud" class="space-y-4">
        <p class="text-sm text-ink-muted">Vas a verificar <strong class="tabular text-ink">{{ mostrarTelefono(solicitud.telefono) }}</strong>. Debe ser el número de tu cuenta de Telegram.</p>
        <a :href="solicitud.deep_link" target="_blank" rel="noopener noreferrer" data-testid="abrir-bot" class="btn-primary min-h-12 w-full text-sm" @click="abrirBot"><Send class="size-4" aria-hidden="true" /> Abrir bot en Telegram</a>
        <ol class="space-y-2 text-sm text-ink">
          <li class="flex items-start gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand-soft text-xs font-bold text-brand-text">1</span><span>En Telegram, toca <strong>Iniciar</strong>.</span></li>
          <li class="flex items-start gap-3"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand-soft text-xs font-bold text-brand-text">2</span><span>Presiona <strong>«Compartir mi número»</strong>.</span></li>
        </ol>
        <details class="rounded-xl bg-surface-low px-4">
          <summary class="flex min-h-11 cursor-pointer items-center text-sm font-semibold text-ink">¿No funcionó el botón? Usa un código</summary>
          <div class="space-y-2 pb-4">
            <p class="text-sm text-ink-muted">Busca <strong>@{{ solicitud.bot }}</strong> en Telegram y envíale:</p>
            <div class="flex items-center gap-2">
              <code data-testid="codigo-manual" class="tabular min-w-0 flex-1 truncate rounded-lg bg-surface px-3 py-2 text-base font-bold text-ink">/verificar {{ solicitud.codigo_manual }}</code>
              <button type="button" aria-label="Copiar el comando" class="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-lg text-ink-muted hover:bg-surface" @click="copiar"><Copy class="size-5" aria-hidden="true" /></button>
            </div>
            <p v-if="copiado" role="status" class="text-xs font-semibold text-cta dark:text-emerald-300">Copiado.</p>
          </div>
        </details>
        <div data-testid="esperando" role="status" aria-live="polite" class="flex items-center gap-3 rounded-xl border border-line px-4 py-3">
          <LoaderCircle class="size-5 shrink-0 text-brand motion-safe:animate-spin" aria-hidden="true" />
          <span class="min-w-0 flex-1 text-sm text-ink">{{ botAbierto ? 'Bot abierto: ahora toca «Compartir mi número».' : 'Esperando confirmación de Telegram…' }}</span>
          <span class="tabular shrink-0 text-xs text-ink-muted" aria-label="Tiempo restante">{{ tiempo }}</span>
        </div>
      </div>
    </ModalBase>

    <ModalBase v-model="confirmarBaja" titulo="Desvincular Telegram" tamano="sm">
      <p class="text-sm text-ink-muted">Dejarás de recibir códigos por Telegram y tu teléfono quedará sin verificar. Puedes volver a verificarlo cuando quieras.</p>
      <p v-if="error" role="alert" class="mt-3 text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
      <template #footer>
        <button type="button" class="btn-secondary min-h-11 text-sm" @click="confirmarBaja = false">Cancelar</button>
        <button type="button" data-testid="confirmar-desvincular" class="btn-primary min-h-11 text-sm" :disabled="trabajando" @click="desvincular">Desvincular</button>
      </template>
    </ModalBase>
  </div>
</template>
