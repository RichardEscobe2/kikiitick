<template>
  <div class="flex-1 bg-ink-950 text-white">
    <div class="max-w-xl mx-auto px-4 py-6 space-y-4">
      <div class="flex items-center justify-between gap-3">
        <div>
          <h1 class="text-2xl font-black tracking-tight">🚪 Control de acceso</h1>
          <p class="text-xs text-gray-400">Escanea el QR o escribe el código manualmente.</p>
        </div>
        <span :class="['badge', camaraActiva ? 'bg-emerald-500 text-white' : 'bg-white/10 text-gray-300']">
          <span :class="['w-1.5 h-1.5 rounded-full', camaraActiva ? 'bg-white animate-pulse' : 'bg-gray-500']"></span>{{ camaraActiva ? 'Escaneando' : 'En espera' }}
        </span>
      </div>

      <label class="block text-xs font-semibold text-gray-300">Evento (recomendado)
        <select v-model="eventoId" class="mt-1 w-full px-3 py-2.5 bg-ink-800 border border-white/15 rounded-xl text-sm text-white">
          <option :value="null">Cualquiera de mis eventos</option>
          <option v-for="e in eventos" :key="e.id" :value="e.id">{{ e.titulo }}</option>
        </select>
      </label>

      <!-- Resultado: pantalla completa de color, legible a distancia -->
      <div v-if="resultado" role="status" aria-live="assertive"
        :class="['rounded-3xl p-7 text-center shadow-pop border-4', resultado.ok ? 'bg-emerald-500 border-emerald-300 text-white' : 'bg-rose-600 border-rose-300 text-white']">
        <p class="text-7xl leading-none mb-2" aria-hidden="true">{{ resultado.ok ? '✓' : '✕' }}</p>
        <h2 class="text-3xl font-black uppercase tracking-wide">{{ resultado.ok ? 'Acceso válido' : 'Acceso denegado' }}</h2>
        <p class="text-base font-semibold mt-2">{{ resultado.message }}</p>
        <dl v-if="resultado.boleto" class="grid grid-cols-3 gap-2 mt-5 bg-black/20 rounded-2xl p-3">
          <div><dt class="text-[10px] uppercase tracking-widest opacity-80">Zona</dt><dd class="font-black text-lg">{{ resultado.boleto.zona }}</dd></div>
          <div><dt class="text-[10px] uppercase tracking-widest opacity-80">Fila</dt><dd class="font-black text-lg">{{ resultado.boleto.fila }}</dd></div>
          <div><dt class="text-[10px] uppercase tracking-widest opacity-80">Asiento</dt><dd class="font-black text-lg">{{ resultado.boleto.asiento }}</dd></div>
        </dl>
      </div>
      <div v-else class="rounded-3xl p-7 text-center bg-ink-800 border-2 border-dashed border-white/15 text-gray-300">
        <p class="text-4xl mb-1" aria-hidden="true">▦</p>
        <p class="text-lg font-bold">Listo para escanear</p>
      </div>

      <!-- Cámara -->
      <section class="bg-ink-800 border border-white/10 rounded-3xl p-4 space-y-3">
        <div class="relative aspect-square bg-black rounded-2xl overflow-hidden">
          <video ref="video" class="w-full h-full object-cover" playsinline muted></video>
          <div v-if="!camaraActiva" class="absolute inset-0 flex items-center justify-center text-gray-400 text-sm px-6 text-center">
            {{ errorCamara || 'Cámara apagada' }}
          </div>
          <div v-else class="absolute inset-10 pointer-events-none">
            <span class="absolute top-0 left-0 w-8 h-8 border-t-4 border-l-4 border-emerald-400 rounded-tl-xl"></span>
            <span class="absolute top-0 right-0 w-8 h-8 border-t-4 border-r-4 border-emerald-400 rounded-tr-xl"></span>
            <span class="absolute bottom-0 left-0 w-8 h-8 border-b-4 border-l-4 border-emerald-400 rounded-bl-xl"></span>
            <span class="absolute bottom-0 right-0 w-8 h-8 border-b-4 border-r-4 border-emerald-400 rounded-br-xl"></span>
          </div>
        </div>
        <canvas ref="canvas" class="hidden"></canvas>
        <button type="button" @click="camaraActiva ? apagarCamara() : encenderCamara()"
          :class="['w-full py-3.5 text-base', camaraActiva ? 'btn bg-white/10 text-white hover:bg-white/15' : 'btn-cta']">
          {{ camaraActiva ? 'Apagar cámara' : '📷 Encender cámara' }}
        </button>
      </section>

      <!-- Manual -->
      <form @submit.prevent="validar(codigoManual)" class="bg-ink-800 border border-white/10 rounded-3xl p-4 flex gap-2">
        <input v-model="codigoManual" type="text" required maxlength="100" autocomplete="off" aria-label="Código manual" placeholder="Token del QR o número de control"
          class="flex-1 min-w-0 px-3 py-3 bg-ink-950 border border-white/15 rounded-xl text-sm font-mono text-white placeholder-gray-500" />
        <button type="submit" :disabled="validando" class="btn-primary px-5 py-3 text-sm">Validar</button>
      </form>
      <p class="text-[11px] text-gray-400">El número de control solo funciona si eliges un evento arriba.</p>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';
import jsQR from 'jsqr';
import { axios } from '../composables/useAuth';

const eventos = ref([]);
const eventoId = ref(null);
const resultado = ref(null);
const codigoManual = ref('');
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

const validar = async (codigo) => {
  const limpio = String(codigo || '').trim();
  if (!limpio || validando.value) return;
  validando.value = true;
  try {
    const res = await axios.post('/api/accesos/validar', { codigo: limpio, evento_id: eventoId.value || undefined });
    resultado.value = { ok: true, ...res.data };
    navigator.vibrate?.(80);
    codigoManual.value = '';
  } catch (e) {
    const d = e.response?.data;
    resultado.value = { ok: false, message: d?.message || 'No se pudo validar el boleto.', boleto: d?.boleto };
    navigator.vibrate?.([120, 60, 120]);
  } finally {
    validando.value = false;
  }
};

const bucle = (t) => {
  raf = requestAnimationFrame(bucle);
  const v = video.value;
  if (!v || v.readyState < 2 || t - ultimoFrame < 150) return; // ~6 lecturas/s
  ultimoFrame = t;
  const c = canvas.value;
  c.width = v.videoWidth;
  c.height = v.videoHeight;
  const ctx = c.getContext('2d', { willReadFrequently: true });
  ctx.drawImage(v, 0, 0, c.width, c.height);
  const img = ctx.getImageData(0, 0, c.width, c.height);
  const qr = jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
  // Anti-rebote: el mismo QR en pantalla no se reenvía durante 3 s.
  if (qr?.data && (qr.data !== ultimoCodigo || Date.now() - ultimoTiempo > 3000)) {
    ultimoCodigo = qr.data;
    ultimoTiempo = Date.now();
    validar(qr.data);
  }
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
    errorCamara.value = 'No se pudo abrir la cámara (permiso denegado o requiere HTTPS). Usa el código manual.';
    apagarCamara();
  }
};

const apagarCamara = () => {
  cancelAnimationFrame(raf);
  stream?.getTracks().forEach((t) => t.stop());
  stream = null;
  camaraActiva.value = false;
};

onMounted(async () => {
  try {
    eventos.value = (await axios.get('/api/eventos')).data;
  } catch { /* el escáner funciona sin lista de eventos */ }
});
onBeforeUnmount(apagarCamara);
</script>
