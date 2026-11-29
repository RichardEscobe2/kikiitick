<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { BadgeCheck, CircleCheck, Clock, LoaderCircle, Send } from 'lucide-vue-next';
import ModalBase from '../ui/ModalBase.vue';
import OTPCodeInput from '../OTPCodeInput.vue';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { useNativo } from '../../composables/useNativo';
import { errorTelefono, formatearTelefono, normalizarTelefono } from '../../utils/telefono';

/**
 * Estado del teléfono y su verificación: el bot envía un código de 6 dígitos a Telegram y se escribe aquí. La primera vez
 * (o con un número nuevo) antes hay que abrir el bot y compartir el contacto. Mientras la hoja está abierta se consulta
 * el avance cada 3 s y al volver a la página; el éxito solo lo declara el servidor.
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
const solicitud = ref(null); // respuesta de iniciar-verificacion
const directo = ref(false); // el código salió al pedirlo: no hay que abrir el bot
const paso = ref('abrir'); // abrir | contacto | codigo
const codigo = ref('');
const reenviarDesde = ref(0);
const verificadoAhora = ref(false);
const terminada = ref(''); // motivo por el que la solicitud ya no sirve
const error = ref('');
const aviso = ref('');
const trabajando = ref(false);
const confirmando = ref(false);
const reenviando = ref(false);
const ahora = ref(Date.now());
let sondeo = null;
let reloj = null;
let cierre = null;

const numero = computed(() => (errorTelefono(props.telefono) ? null : normalizarTelefono(props.telefono)));
const verificado = computed(() => Boolean(user.value?.telefono_verificado_at) && numero.value === normalizarTelefono(user.value?.telefono));
const porTelegram = computed(() => Boolean(user.value?.telefono_verificado_at));
const espera = computed(() => Math.max(0, Math.ceil((reenviarDesde.value - ahora.value) / 1000)));
const indicador = computed(() => ({
  abrir: 'Esperando a que abras el bot en Telegram…',
  contacto: 'Bot abierto: toca «Compartir mi número».',
  codigo: 'Código enviado. Revisa tu chat de Telegram.',
}[paso.value]));

onMounted(async () => {
  try { disponible.value = (await api.get('/api/perfil/telefono/estado', { silencioso: true })).telegram === 'disponible'; } catch { disponible.value = null; }
});

const parar = () => { clearInterval(sondeo); clearInterval(reloj); sondeo = reloj = null; };
const esperarReenvio = (segundos) => { ahora.value = Date.now(); reenviarDesde.value = Date.now() + segundos * 1000; };

const celebrar = async () => {
  verificadoAhora.value = true;
  parar();
  await fetchUser();
  cierre = setTimeout(() => { abierto.value = false; }, 2200);
};

const consultar = async () => {
  if (!abierto.value || !solicitud.value || verificadoAhora.value || terminada.value || confirmando.value) return;
  let e;
  try { e = await api.get('/api/perfil/telefono/estado', { silencioso: true }); } catch { return; } // se reintenta solo
  if (!abierto.value || verificadoAhora.value || confirmando.value) return;
  if (e.verificado && e.telefono === solicitud.value.telefono) {
    await celebrar();
  } else if (!e.pendiente) {
    terminada.value = 'La solicitud venció o ya no es válida. Empieza de nuevo.';
    parar();
  } else {
    if (e.pendiente.paso === 'codigo' && paso.value !== 'codigo') error.value = '';
    paso.value = e.pendiente.paso;
    if (paso.value === 'codigo') esperarReenvio(e.pendiente.reenviar_en);
  }
};

const empezarSondeo = () => {
  parar();
  sondeo = setInterval(consultar, CADA);
  reloj = setInterval(() => { ahora.value = Date.now(); }, 1000);
};

const iniciar = async () => {
  error.value = '';
  aviso.value = '';
  verificadoAhora.value = false;
  // La solicitud anterior de este número se vuelve a mostrar; el sondeo dirá si ya venció.
  const reutilizable = solicitud.value && !terminada.value && solicitud.value.telefono === numero.value;
  trabajando.value = true;
  try {
    if (!reutilizable) {
      const r = await api.post('/api/perfil/telefono/iniciar-verificacion', { telefono: numero.value }, { silencioso: true });
      solicitud.value = r;
      directo.value = r.modo === 'codigo';
      paso.value = r.modo;
      codigo.value = '';
      esperarReenvio(r.modo === 'codigo' ? r.reenviar_en : 0);
    }
    terminada.value = '';
    ahora.value = Date.now();
    abierto.value = true;
    empezarSondeo();
    if (reutilizable) consultar();
  } catch (e) {
    error.value = Object.values(e.errores ?? {})[0]?.[0] ?? e.message;
  } finally {
    trabajando.value = false;
  }
};

const renovar = () => { solicitud.value = null; iniciar(); };

const confirmar = async () => {
  if (codigo.value.length !== 6 || confirmando.value) return;
  error.value = '';
  aviso.value = '';
  confirmando.value = true;
  try {
    await api.post('/api/perfil/telefono/confirmar-codigo', { codigo: codigo.value }, { silencioso: true });
    await celebrar();
  } catch (e) {
    error.value = e.errores?.codigo?.[0] ?? e.message;
    codigo.value = '';
  } finally {
    confirmando.value = false;
  }
};

const reenviar = async () => {
  error.value = '';
  aviso.value = '';
  reenviando.value = true;
  try {
    const r = await api.post('/api/perfil/telefono/reenviar-codigo', {}, { silencioso: true });
    codigo.value = '';
    aviso.value = r.message;
    esperarReenvio(r.reenviar_en);
  } catch (e) {
    error.value = e.message;
    if (e.reintentarEn) esperarReenvio(Math.min(e.reintentarEn, 60));
  } finally {
    reenviando.value = false;
  }
};

const abrirBot = (evento) => { if (abrirEnOtraApp(solicitud.value.deep_link)) evento.preventDefault(); };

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

const alVolver = () => { if (document.visibilityState === 'visible') { ahora.value = Date.now(); consultar(); } };
document.addEventListener('visibilitychange', alVolver);
watch(abierto, (v) => { if (!v) { parar(); clearTimeout(cierre); error.value = ''; aviso.value = ''; } });
watch(() => props.telefono, () => { error.value = ''; });
onBeforeUnmount(() => { parar(); clearTimeout(cierre); document.removeEventListener('visibilitychange', alVolver); });
</script>

<template>
  <div data-testid="verificar-telefono" class="mt-2 space-y-2">
    <template v-if="numero">
      <p v-if="verificado" data-testid="estado-telefono" class="badge-ok"><BadgeCheck class="size-3.5" aria-hidden="true" /> Verificado<span v-if="user.telegram_username" class="font-normal"> · @{{ user.telegram_username }}</span></p>
      <p v-else data-testid="estado-telefono" class="badge-warn"><Clock class="size-3.5" aria-hidden="true" /> Pendiente de verificar</p>

      <p v-if="disponible === false && !verificado" class="text-sm text-ink-muted">La verificación por Telegram aún no está disponible.</p>
      <button v-else-if="disponible && !verificado" type="button" data-testid="enviar-codigo" class="btn-secondary min-h-12 w-full text-sm" :disabled="trabajando" @click="iniciar">
        <Send class="size-4" aria-hidden="true" /> {{ trabajando ? 'Preparando…' : 'Enviar código por Telegram' }}
      </button>
    </template>
    <p v-else class="text-xs text-ink-muted">Escribe tu número completo para verificarlo con Telegram.</p>

    <button v-if="porTelegram" type="button" data-testid="desvincular-telegram" class="min-h-11 cursor-pointer text-xs font-semibold text-ink-muted underline" @click="confirmarBaja = true">Desvincular Telegram</button>
    <p v-if="error && !abierto" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>

    <ModalBase v-model="abierto" titulo="Verificar tu teléfono" :cerrar-al-click-fuera="false">
      <div v-if="verificadoAhora" data-testid="verificacion-lista" role="status" class="aparece flex flex-col items-center gap-3 py-6 text-center">
        <span class="flex size-20 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 motion-safe:animate-bounce dark:bg-emerald-950 dark:text-emerald-300" style="animation-iteration-count: 2"><CircleCheck class="size-11" aria-hidden="true" /></span>
        <p class="text-lg font-extrabold text-ink">Número verificado</p>
        <p class="tabular text-sm text-ink-muted">{{ formatearTelefono(solicitud.telefono) }}</p>
      </div>
      <div v-else-if="terminada" role="alert" class="space-y-4 text-center">
        <p class="text-sm font-semibold text-ink">{{ terminada }}</p>
        <button type="button" data-testid="empezar-de-nuevo" class="btn-primary min-h-12 w-full text-sm" :disabled="trabajando" @click="renovar">Empezar de nuevo</button>
        <p v-if="error" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
      </div>
      <div v-else-if="solicitud" class="space-y-5">
        <p class="text-sm text-ink-muted">
          <template v-if="directo">Enviamos un código de 6 dígitos a tu Telegram para verificar </template>
          <template v-else>Vas a verificar </template>
          <strong class="tabular whitespace-nowrap text-ink">{{ formatearTelefono(solicitud.telefono) }}</strong>.
        </p>

        <section v-if="!directo" data-testid="paso-bot" class="space-y-3" aria-label="Paso 1: abrir el bot">
          <h3 class="flex items-center gap-2 text-sm font-bold text-ink"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand-soft text-xs text-brand-text">1</span> Recibe tu código en Telegram</h3>
          <a :href="solicitud.deep_link" target="_blank" rel="noopener noreferrer" data-testid="abrir-bot" class="btn-primary min-h-12 w-full text-sm" @click="abrirBot"><Send class="size-4" aria-hidden="true" /> Abrir @{{ solicitud.bot }} en Telegram</a>
          <p class="text-sm text-ink-muted">Toca <strong class="text-ink">Iniciar</strong> y después <strong class="text-ink">«Compartir mi número»</strong> (debe ser este mismo). El bot te enviará el código.</p>
        </section>

        <form data-testid="paso-codigo" class="space-y-3" :aria-label="directo ? 'Código de verificación' : 'Paso 2: escribir el código'" novalidate @submit.prevent="confirmar">
          <h3 v-if="!directo" class="flex items-center gap-2 text-sm font-bold text-ink"><span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand-soft text-xs text-brand-text">2</span> Escribe el código de 6 dígitos</h3>
          <OTPCodeInput v-model="codigo" :disabled="confirmando" />
          <p v-if="error" role="alert" data-testid="error-codigo" class="text-center text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
          <p v-else-if="aviso" role="status" class="text-center text-sm font-semibold text-cta dark:text-emerald-300">{{ aviso }}</p>
          <button type="submit" data-testid="confirmar-codigo" class="btn-primary min-h-12 w-full text-sm" :disabled="codigo.length !== 6 || confirmando">{{ confirmando ? 'Comprobando…' : directo ? 'Verificar código' : 'Confirmar código' }}</button>
          <button type="button" data-testid="reenviar-codigo" class="mx-auto flex min-h-11 cursor-pointer items-center px-3 text-sm font-semibold text-brand-text underline disabled:cursor-not-allowed disabled:text-ink-muted disabled:no-underline"
            :disabled="paso !== 'codigo' || espera > 0 || reenviando" @click="reenviar">
            Reenviar código<span v-if="paso === 'codigo' && espera > 0" class="tabular">&nbsp;({{ espera }} s)</span>
          </button>
        </form>

        <div data-testid="estado-envio" role="status" aria-live="polite" class="flex items-center gap-3 rounded-xl border border-line px-4 py-3">
          <CircleCheck v-if="paso === 'codigo'" class="size-5 shrink-0 text-cta dark:text-emerald-300" aria-hidden="true" />
          <LoaderCircle v-else class="size-5 shrink-0 text-brand motion-safe:animate-spin" aria-hidden="true" />
          <span class="min-w-0 flex-1 text-sm text-ink">{{ indicador }}</span>
        </div>
        <a v-if="directo" :href="solicitud.deep_link" target="_blank" rel="noopener noreferrer" data-testid="abrir-bot" class="mx-auto flex min-h-11 w-fit items-center px-3 text-sm font-semibold text-ink-muted underline" @click="abrirBot">¿No te llegó? Abrir @{{ solicitud.bot }}</a>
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
