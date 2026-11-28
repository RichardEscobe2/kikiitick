<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import jsQR from 'jsqr';
import { Camera, CameraOff, CircleCheck, CircleX, ScanLine } from 'lucide-vue-next';
import { useApi } from '../../composables/useApi';
import { useNativo } from '../../composables/useNativo';
import { estadoAcceso } from '../../utils/accesoEstados';

const api = useApi();
const nativo = useNativo();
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
    codigo.value = '';
  } catch (e) {
    // El servidor responde con el motivo exacto (`resultado`) y los datos del boleto aun cuando rechaza.
    const d = e.original?.response?.data;
    resultado.value = d?.resultado ? d : { resultado: 'error', message: e.message };
    nativo.vibrar([120, 60, 120]);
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

    <div v-show="camaraActiva" class="relative overflow-hidden rounded-2xl bg-night-0">
      <video ref="video" playsinline muted class="aspect-video w-full object-cover" aria-label="Vista de la cámara" />
      <ScanLine class="pointer-events-none absolute inset-0 m-auto size-1/2 text-white/70" aria-hidden="true" />
      <canvas ref="canvas" class="hidden" />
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
  </div>
</template>
