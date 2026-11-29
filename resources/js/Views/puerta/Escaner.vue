<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import jsQR from 'jsqr';
import { Camera, CameraOff, CircleCheck, CircleX, ScanLine } from 'lucide-vue-next';
import { useApi } from '../../composables/useApi';
import { useNativo } from '../../composables/useNativo';
import { useEsMovil } from '../../composables/useDispositivo';
import { useSonido } from '../../composables/useSonido';
import { estadoAcceso } from '../../utils/accesoEstados';

const api = useApi();
const nativo = useNativo();
const esMovil = useEsMovil();
const sonido = useSonido();
// Lecturas de esta sesión (no se guardan en el dispositivo): las 20 más recientes.
const historial = ref([]);
const anotar = () => {
  const r = resultado.value;
  sonido.sonar(estadoAcceso(r.resultado).ok);
  historial.value = [{ clave: `${Date.now()}-${historial.value.length}`, hora: new Date().toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', second: '2-digit' }), resultado: r.resultado, boleto: r.boleto }, ...historial.value].slice(0, 20);
};
const escanerNativo = nativo.tieneEscanerNativo();

const eventos = ref([]);
const eventoId = ref('');
const codigo = ref('');
const resultado = ref(null); // { resultado, message, boleto }
const validando = ref(false);
const camaraActiva = ref(false);
const errorCamara = ref('');
const video = ref(null);
const canvas = ref(null);
let stream = null;
let raf = 0;
let ultimoCodigo = '';
let ultimoTiempo = 0;
let ultimoFrame = 0;

const validar = async (texto) => {
  const limpio = String(texto || '').trim();
  if (!limpio || validando.value) return;
  validando.value = true;
  try {
    const r = await api.post('/api/accesos/validar', { codigo: limpio, evento_id: eventoId.value ? Number(eventoId.value) : undefined }, { silencioso: true });
    resultado.value = r;
    nativo.vibrar(80);
    anotar();
    codigo.value = '';
  } catch (e) {
    // El servidor responde con el motivo exacto (`resultado`) y los datos del boleto aun cuando rechaza.
    const d = e.original?.response?.data;
    resultado.value = d?.resultado ? d : { resultado: 'error', message: e.message };
    nativo.vibrar([120, 60, 120]);
    anotar();
  } finally {
    validando.value = false;
  }
};

const bucle = (t) => {
  raf = requestAnimationFrame(bucle);
  const v = video.value;
  if (!v || v.readyState < 2 || t - ultimoFrame < 150) return; // ~6 lecturas por segundo
  ultimoFrame = t;
  const c = canvas.value;
  c.width = v.videoWidth;
  c.height = v.videoHeight;
  const ctx = c.getContext('2d', { willReadFrequently: true });
  ctx.drawImage(v, 0, 0, c.width, c.height);
  const img = ctx.getImageData(0, 0, c.width, c.height);
  const qr = jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
  // Anti-rebote: el mismo QR frente a la cámara no se reenvía durante 3 s.
  if (qr?.data && (qr.data !== ultimoCodigo || Date.now() - ultimoTiempo > 3000)) {
    ultimoCodigo = qr.data;
    ultimoTiempo = Date.now();
    validar(qr.data);
  }
};

const apagarCamara = () => {
  cancelAnimationFrame(raf);
  stream?.getTracks().forEach((t) => t.stop());
  stream = null;
  camaraActiva.value = false;
};
const encenderCamara = async () => {
  errorCamara.value = '';
  sonido.preparar();
  try {
    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
    video.value.srcObject = stream;
    await video.value.play();
    camaraActiva.value = true;
    raf = requestAnimationFrame(bucle);
  } catch {
    errorCamara.value = 'No pudimos abrir la cámara. Revisa el permiso del navegador o escribe el código a mano.';
    apagarCamara();
  }
};

onMounted(async () => {
  // La app Android devuelve aquí lo leído por su escáner nativo.
  window.KikiiTickEscaneo = (texto) => validar(texto);
  try { eventos.value = await api.get('/api/eventos', { silencioso: true }); } catch { /* sin lista se valida contra cualquier evento autorizado */ }
});
onBeforeUnmount(() => {
  delete window.KikiiTickEscaneo;
  apagarCamara();
});
</script>

<template>
  <div class="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-4 px-4 py-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div class="min-w-0 flex-1">
        <label for="ev" class="mb-1 block text-xs font-semibold text-ink">Evento</label>
        <select id="ev" v-model="eventoId" class="field"><option value="">Cualquiera de mis eventos</option><option v-for="e in eventos" :key="e.id" :value="e.id">{{ e.titulo }}</option></select>
      </div>
      <button type="button" data-testid="camara" class="btn-ghost px-4 py-3 text-sm" @click="camaraActiva ? apagarCamara() : encenderCamara()">
        <CameraOff v-if="camaraActiva" class="size-5" aria-hidden="true" /><Camera v-else class="size-5" aria-hidden="true" /> {{ camaraActiva ? 'Apagar cámara' : 'Usar cámara' }}
      </button>
      <button v-if="escanerNativo" type="button" data-testid="escaner-nativo" class="btn-primary min-h-14 w-full text-base" @click="nativo.abrirEscaner()">
        <ScanLine class="size-6" aria-hidden="true" /> Escanear boleto
      </button>
    </div>

    <p v-if="errorCamara" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ errorCamara }}</p>

    <div v-show="camaraActiva" data-testid="visor" class="overflow-hidden bg-night-0" :class="esMovil ? 'fixed inset-0 z-[55] flex flex-col' : 'relative rounded-2xl'">
      <video ref="video" playsinline muted class="w-full object-cover" :class="esMovil ? 'min-h-0 flex-1' : 'aspect-video'" aria-label="Vista de la cámara" />
      <ScanLine class="pointer-events-none absolute inset-0 m-auto size-1/2 text-white/70" aria-hidden="true" />
      <canvas ref="canvas" class="hidden" />
      <template v-if="esMovil">
        <button type="button" data-testid="cerrar-camara" class="absolute right-4 top-[calc(1rem+env(safe-area-inset-top))] min-h-12 rounded-full bg-black/70 px-5 text-sm font-bold text-white" @click="apagarCamara">Cerrar</button>
        <div aria-live="assertive" class="shrink-0 px-6 pb-[calc(1.25rem+env(safe-area-inset-bottom))] pt-5 text-center" :class="resultado ? estadoAcceso(resultado.resultado).clases : 'bg-night-0 text-white'">
          <template v-if="resultado">
            <p class="text-3xl font-black" data-testid="resultado-visor">{{ estadoAcceso(resultado.resultado).etiqueta }}</p>
            <p v-if="resultado.boleto" class="mt-1 truncate text-sm font-semibold">{{ resultado.boleto.zona }} · Fila {{ resultado.boleto.fila }} · Asiento {{ resultado.boleto.asiento }}</p>
            <p v-else class="mt-1 text-sm">{{ resultado.message }}</p>
          </template>
          <p v-else class="text-sm font-semibold">Apunta al código QR del boleto</p>
        </div>
      </template>
    </div>

    <form class="flex gap-2" @submit.prevent="validar(codigo)">
      <label for="cod" class="sr-only">Código del boleto</label>
      <input id="cod" v-model="codigo" class="field flex-1 py-3 font-mono" placeholder="Código del boleto o número de control" autocomplete="off" autocapitalize="characters" />
      <button type="submit" data-testid="validar" class="btn-primary px-5 py-3 text-sm" :disabled="validando || !codigo.trim()">{{ validando ? 'Validando…' : 'Validar' }}</button>
    </form>

    <section aria-live="assertive" class="flex-1">
      <div v-if="resultado" data-testid="resultado" :data-resultado="resultado.resultado" class="flex h-full min-h-48 flex-col items-center justify-center gap-2 rounded-2xl p-6 text-center" :class="estadoAcceso(resultado.resultado).clases">
        <CircleCheck v-if="estadoAcceso(resultado.resultado).ok" class="size-16" aria-hidden="true" />
        <CircleX v-else class="size-16" aria-hidden="true" />
        <p class="text-3xl font-black">{{ estadoAcceso(resultado.resultado).etiqueta }}</p>
        <p class="text-base">{{ resultado.message }}</p>
        <dl v-if="resultado.boleto" data-testid="boleto" class="mt-2 grid grid-cols-3 gap-4 text-sm">
          <div><dt class="opacity-90">Zona</dt><dd class="font-bold">{{ resultado.boleto.zona }}</dd></div>
          <div><dt class="opacity-90">Fila</dt><dd class="font-bold">{{ resultado.boleto.fila }}</dd></div>
          <div><dt class="opacity-90">Asiento</dt><dd class="font-bold">{{ resultado.boleto.asiento }}</dd></div>
          <div class="col-span-3"><dt class="opacity-90">Folio</dt><dd class="font-mono font-bold">{{ resultado.boleto.numero_control }}</dd></div>
        </dl>
      </div>
      <p v-else class="flex h-full min-h-48 items-center justify-center rounded-2xl border border-dashed border-line text-center text-sm text-ink-muted">El resultado de cada boleto aparecerá aquí.</p>
    </section>

    <section v-if="esMovil && historial.length" class="card divide-y divide-line/50" aria-labelledby="t-hist" data-testid="historial">
      <h2 id="t-hist" class="px-4 py-3 text-sm font-bold text-ink">Lecturas de esta sesión ({{ historial.length }})</h2>
      <div v-for="h in historial" :key="h.clave" class="flex min-w-0 items-center gap-3 px-4 py-3 text-sm">
        <CircleCheck v-if="estadoAcceso(h.resultado).ok" class="size-6 shrink-0 text-cta-accent" aria-hidden="true" />
        <CircleX v-else class="size-6 shrink-0 text-danger dark:text-rose-300" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <p class="truncate font-bold text-ink">{{ estadoAcceso(h.resultado).etiqueta }}</p>
          <p v-if="h.boleto" class="truncate text-xs text-ink-muted">{{ h.boleto.zona }} · {{ h.boleto.fila }}{{ h.boleto.asiento }} · {{ h.boleto.numero_control }}</p>
        </div>
        <time class="shrink-0 font-mono text-xs text-ink-muted">{{ h.hora }}</time>
      </div>
    </section>
  </div>
</template>
