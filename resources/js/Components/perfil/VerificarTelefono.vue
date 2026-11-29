<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { BadgeCheck, Send } from 'lucide-vue-next';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { useNativo } from '../../composables/useNativo';

/** Verificación del teléfono con el bot de Telegram (sin costo). Solo ofrece lo que el servidor puede cumplir. */
const api = useApi();
const { user, fetchUser } = useAuth();
const { abrirEnlaceExterno } = useNativo();
const estado = ref(null);
const paso = ref(null); // { modo, enlace, message }
const codigo = ref('');
const error = ref('');
const trabajando = ref(false);
const verificado = computed(() => Boolean(user.value?.telefono_verificado_at));

const cargar = async () => { try { estado.value = await api.get('/api/perfil/seguridad', { silencioso: true }); } catch { estado.value = null; } };
onMounted(cargar);
watch(() => user.value?.telefono, () => { paso.value = null; codigo.value = ''; });

const hacer = async (fn) => {
  trabajando.value = true;
  error.value = '';
  try { await fn(); } catch (e) { error.value = Object.values(e.errores ?? {})[0]?.[0] ?? e.message; } finally { trabajando.value = false; }
};
const vincular = () => hacer(async () => { paso.value = await api.post('/api/perfil/telegram/vincular', {}, { silencioso: true }); });
const confirmar = () => hacer(async () => { await api.post('/api/perfil/telegram/confirmar', { codigo: codigo.value }, { silencioso: true }); paso.value = null; await fetchUser(); await cargar(); });
const abrirBot = () => abrirEnlaceExterno(paso.value.enlace);
</script>

<template>
  <div v-if="estado?.telegram" data-testid="verificar-telefono" class="mt-4 border-t border-line/60 pt-4">
    <p v-if="verificado" class="flex items-center gap-2 text-sm font-semibold text-cta dark:text-emerald-300"><BadgeCheck class="size-5" aria-hidden="true" /> Teléfono verificado</p>
    <p v-else-if="estado.telegram === 'no_configurado'" class="text-sm text-ink-muted">La verificación del teléfono por Telegram aún no está disponible.</p>
    <template v-else>
      <button v-if="!paso" type="button" data-testid="vincular-telegram" class="btn-secondary min-h-12 w-full text-sm" :disabled="trabajando" @click="vincular"><Send class="size-4" aria-hidden="true" /> Verificar teléfono con Telegram</button>
      <form v-else class="space-y-3" @submit.prevent="confirmar">
        <p class="text-sm text-ink-muted">{{ paso.message }}</p>
        <button v-if="paso.enlace" type="button" class="btn-primary min-h-12 w-full text-sm" @click="abrirBot"><Send class="size-4" aria-hidden="true" /> Abrir el bot de Telegram</button>
        <label for="tg-cod" class="sr-only">Código recibido</label>
        <input id="tg-cod" v-model="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="Código de 6 dígitos" class="field text-center font-mono text-lg tracking-[0.3em]" />
        <button type="submit" data-testid="confirmar-telefono" class="btn-primary min-h-12 w-full text-sm" :disabled="trabajando || codigo.length !== 6">Confirmar código</button>
      </form>
    </template>
    <p v-if="error" role="alert" class="mt-2 text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
  </div>
</template>
