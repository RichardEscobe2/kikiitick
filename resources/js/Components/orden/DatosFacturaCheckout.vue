<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { CircleCheck, Pencil } from 'lucide-vue-next';
import FormField from '../ui/FormField.vue';
import { useApi } from '../../composables/useApi';

/** Datos fiscales en el propio pago: resumen precargado, editable aquí mismo; avisa cuando están completos y guardados. */
const emit = defineEmits(['listo', 'guardado']);
const api = useApi();

const f = reactive({ rfc: '', razon_social: '', regimen_fiscal: '', codigo_postal: '', uso_cfdi: '', correo_facturacion: null });
const regimenes = ref([]);
const usos = ref([]);
const guardados = ref(false);
const editando = ref(false);
// Hasta saber si ya hay datos guardados no se pinta el formulario (evita que aparezca y desaparezca).
const cargado = ref(false);
const guardando = ref(false);
const errores = reactive({});
const fallo = ref('');
const listo = computed(() => guardados.value && !editando.value);
watch(listo, (v) => emit('listo', v), { immediate: true });

onMounted(async () => {
  const [c, d] = await Promise.allSettled([api.get('/api/catalogos', { silencioso: true }), api.get('/api/perfil/datos-fiscales', { silencioso: true })]);
  if (c.status === 'fulfilled') { regimenes.value = c.value.regimenes_fiscales ?? []; usos.value = c.value.usos_cfdi ?? []; }
  if (d.status === 'fulfilled' && d.value.data) { Object.assign(f, d.value.data); guardados.value = true; }
  editando.value = !guardados.value;
  cargado.value = true;
});

const guardar = async () => {
  Object.keys(errores).forEach((k) => delete errores[k]);
  fallo.value = '';
  guardando.value = true;
  try {
    await api.put('/api/perfil/datos-fiscales', { ...f, correo_facturacion: f.correo_facturacion || null }, { silencioso: true });
    guardados.value = true;
    editando.value = false;
    emit('guardado', { ...f });
  } catch (e) {
    Object.entries(e.errores ?? {}).forEach(([campo, m]) => { errores[campo] = m[0]; });
    fallo.value = Object.keys(e.errores ?? {}).length ? 'Revisa los campos marcados.' : e.message;
  } finally {
    guardando.value = false;
  }
};
</script>

<template>
  <div data-testid="datos-factura" class="rounded-2xl bg-surface-low p-4">
    <p v-if="!cargado" role="status" class="animate-pulse py-4 text-sm text-ink-muted">Cargando tus datos fiscales…</p>
    <div v-else-if="listo" class="flex items-start gap-3">
      <CircleCheck class="mt-0.5 size-5 shrink-0 text-cta-accent" aria-hidden="true" />
      <div class="min-w-0 flex-1 text-sm">
        <p class="truncate font-bold text-ink">{{ f.razon_social }}</p>
        <p class="truncate font-mono text-xs text-ink-muted">{{ f.rfc }}</p>
        <p class="text-xs text-ink-muted">Régimen {{ f.regimen_fiscal }} · CP {{ f.codigo_postal }} · Uso {{ f.uso_cfdi }}</p>
      </div>
      <button type="button" data-testid="editar-fiscales" class="flex size-11 shrink-0 items-center justify-center rounded-full text-brand-text" aria-label="Editar datos fiscales" @click="editando = true"><Pencil class="size-4" aria-hidden="true" /></button>
    </div>
    <form v-else class="space-y-3" novalidate @submit.prevent="guardar">
      <FormField v-slot="{ id }" label="RFC" requerido :error="errores.rfc"><input :id="id" v-model="f.rfc" maxlength="13" autocapitalize="characters" autocomplete="off" class="field uppercase" @input="f.rfc = f.rfc.toUpperCase().replace(/[^A-ZÑ&0-9]/g, '')" /></FormField>
      <FormField v-slot="{ id }" label="Nombre o razón social" requerido :error="errores.razon_social"><input :id="id" v-model="f.razon_social" maxlength="255" class="field" /></FormField>
      <FormField v-slot="{ id }" label="Régimen fiscal" requerido :error="errores.regimen_fiscal"><select :id="id" v-model="f.regimen_fiscal" class="field"><option value="" disabled>Elige una opción</option><option v-for="r in regimenes" :key="r.clave" :value="r.clave">{{ r.clave }} · {{ r.descripcion }}</option></select></FormField>
      <FormField v-slot="{ id }" label="Código postal fiscal" requerido :error="errores.codigo_postal"><input :id="id" v-model="f.codigo_postal" inputmode="numeric" maxlength="5" autocomplete="postal-code" class="field" /></FormField>
      <FormField v-slot="{ id }" label="Uso de CFDI" requerido :error="errores.uso_cfdi"><select :id="id" v-model="f.uso_cfdi" class="field"><option value="" disabled>Elige una opción</option><option v-for="u in usos" :key="u.clave" :value="u.clave">{{ u.clave }} · {{ u.descripcion }}</option></select></FormField>
      <p v-if="fallo" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ fallo }}</p>
      <button type="submit" data-testid="guardar-fiscales" class="btn-primary min-h-12 w-full text-sm" :disabled="guardando">{{ guardando ? 'Guardando…' : 'Guardar datos de factura' }}</button>
    </form>
    <p class="mt-3 text-xs text-ink-muted">Al aprobarse el pago podrás descargar una <strong>pre-factura</strong> (sin validez fiscal) en Mis boletos. El CFDI no se emite automáticamente.</p>
  </div>
</template>
