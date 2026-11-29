<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Info } from 'lucide-vue-next';
import DocumentoUploader from '../../Components/ui/DocumentoUploader.vue';
import FormField from '../../Components/ui/FormField.vue';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { onKeydownNombre, onKeydownRfc, onKeydownTelefono, sanearNombre, sanearRfc, sanearTelefono } from '../../composables/useSaneoFormulario';
import { useSolicitudWizard, validarDatos } from '../../composables/useSolicitudWizard';
import { useRutasSolicitud } from '../../composables/useRutasSolicitud';

const { enPerfil, rutas } = useRutasSolicitud();
const router = useRouter();
const route = useRoute();
const api = useApi();
const { user } = useAuth();
const { estado, archivos, guardar } = useSolicitudWizard();

const regimenes = ref([]);
const errores = reactive({});
// Un organizador activo que amplía recintos hereda sus datos fiscales VIGENTES (RN-26): el servidor dice si los tiene.
const amplia = computed(() => user.value?.rol === 'organizador');
const vigentes = ref(null);          // { datos, origen } | null
const consultando = ref(false);
const hereda = computed(() => amplia.value && !!vigentes.value);
const sinDatos = computed(() => amplia.value && !consultando.value && !vigentes.value);
const faltan = computed(() => String(route.query.faltan ?? '').split(',').filter(Boolean));
const RESUMEN = [['razon_social', 'Razón social'], ['rfc', 'RFC'], ['regimen_fiscal', 'Régimen fiscal'], ['domicilio_fiscal', 'Domicilio fiscal'], ['codigo_postal_fiscal', 'Código postal'], ['representante_legal', 'Representante legal'], ['telefono_contacto', 'Teléfono'], ['correo_facturacion', 'Correo de facturación']];

const continuar = () => {
  for (const k of Object.keys(errores)) delete errores[k];
  estado.hereda = hereda.value;
  Object.assign(errores, validarDatos(estado.datos, { exigirFiscales: !hereda.value }));
  if (Object.keys(errores).length) return;
  estado.datosListos = true;
  guardar();
  router.push({ name: rutas.recintos });
};

onMounted(async () => {
  if (amplia.value) {
    consultando.value = true;
    try { vigentes.value = (await api.get('/api/solicitudes-organizador/datos-fiscales-vigentes', { silencioso: true })).data; } catch { vigentes.value = null; }
    consultando.value = false;
  }
  try {
    regimenes.value = (await api.get('/api/catalogos', { silencioso: true })).regimenes_fiscales ?? [];
  } catch { /* el select queda vacío y se avisa abajo */ }
});
</script>

<template>
  <form class="mx-auto w-full max-w-3xl space-y-6" novalidate @submit.prevent="continuar">
    <header v-if="!enPerfil">
      <h1 class="titulo-pagina text-2xl font-black text-ink">Datos fiscales de tu empresa</h1>
      <p class="titulo-pagina mt-1 text-sm text-ink-muted">Con estos datos un administrador prepara tu cotización y tu contrato.</p>
    </header>

    <Esqueleto v-if="consultando" texto="Buscando tus datos fiscales…" class="text-sm text-ink-muted" />

    <!-- RN-26: la ampliación es una adenda; no se vuelven a capturar los datos fiscales ya vigentes. -->
    <section v-if="hereda" class="card space-y-4 p-6" aria-labelledby="t-vigentes" data-testid="datos-vigentes">
      <div class="flex flex-wrap items-start justify-between gap-2">
        <h2 id="t-vigentes" class="text-sm font-bold text-ink">Datos fiscales vigentes</h2>
        <span class="badge-ok">Datos aprobados</span>
      </div>
      <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        <template v-for="[k, etiqueta] in RESUMEN" :key="k">
          <div v-if="vigentes.datos[k]" class="min-w-0"><dt class="text-xs text-ink-muted">{{ etiqueta }}</dt><dd class="break-words text-ink">{{ vigentes.datos[k] }}</dd></div>
        </template>
      </dl>
      <p class="text-xs text-ink-muted">Los usaremos tal cual en tu ampliación. ¿Cambió algo? <router-link to="/perfil/fiscales" class="font-bold text-brand-text underline">Actualízalo en Mi perfil</router-link> antes de continuar.</p>
    </section>

    <p v-if="sinDatos" data-testid="sin-datos-fiscales" role="status" class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
      <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <span>No encontramos tus datos fiscales; captúralos una vez y quedarán guardados.<template v-if="faltan.length"> Faltan: {{ faltan.join(', ').replaceAll('_', ' ') }}.</template></span>
    </p>

    <section v-if="!hereda && !consultando" class="card grid gap-4 p-6 sm:grid-cols-2" aria-labelledby="t-fiscal">
      <h2 id="t-fiscal" class="text-sm font-bold text-ink sm:col-span-2">Datos del contribuyente</h2>

      <FormField v-slot="{ id, describedby, invalid }" label="Razón social" :requerido="true" :error="errores.razon_social" class="sm:col-span-2">
        <input :id="id" v-model="estado.datos.razon_social" class="field" maxlength="255" autocomplete="organization" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="RFC" :requerido="true" ayuda="12 o 13 caracteres, sin guiones." :error="errores.rfc">
        <input :id="id" v-model="estado.datos.rfc" class="field uppercase" maxlength="13" autocomplete="off" :aria-invalid="invalid" :aria-describedby="describedby"
          @keydown="onKeydownRfc" @input="estado.datos.rfc = sanearRfc(estado.datos.rfc)" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Régimen fiscal" :requerido="true" :error="errores.regimen_fiscal">
        <select :id="id" v-model="estado.datos.regimen_fiscal" class="field" :aria-invalid="invalid" :aria-describedby="describedby">
          <option value="">Elige uno</option>
          <option v-for="r in regimenes" :key="r.clave" :value="r.clave">{{ r.clave }} · {{ r.descripcion }}</option>
        </select>
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Domicilio fiscal" :requerido="true" :error="errores.domicilio_fiscal">
        <input :id="id" v-model="estado.datos.domicilio_fiscal" class="field" maxlength="255" autocomplete="street-address" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Código postal fiscal" :requerido="true" :error="errores.codigo_postal_fiscal">
        <input :id="id" v-model="estado.datos.codigo_postal_fiscal" class="field" maxlength="5" inputmode="numeric" autocomplete="postal-code" :aria-invalid="invalid" :aria-describedby="describedby"
          @input="estado.datos.codigo_postal_fiscal = estado.datos.codigo_postal_fiscal.replace(/\D/g, '')" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Representante legal" :requerido="true" :error="errores.representante_legal">
        <input :id="id" v-model="estado.datos.representante_legal" class="field" maxlength="255" autocomplete="name" :aria-invalid="invalid" :aria-describedby="describedby"
          @keydown="onKeydownNombre" @input="estado.datos.representante_legal = sanearNombre(estado.datos.representante_legal)" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Teléfono de contacto" :requerido="true" ayuda="10 dígitos." :error="errores.telefono_contacto">
        <input :id="id" v-model="estado.datos.telefono_contacto" class="field" maxlength="10" inputmode="numeric" autocomplete="tel-national" :aria-invalid="invalid" :aria-describedby="describedby"
          @keydown="onKeydownTelefono" @input="estado.datos.telefono_contacto = sanearTelefono(estado.datos.telefono_contacto)" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Correo de facturación" :requerido="true" :error="errores.correo_facturacion" class="sm:col-span-2">
        <input :id="id" v-model="estado.datos.correo_facturacion" type="email" class="field" maxlength="255" autocomplete="email" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>

      <FormField v-slot="{ id, describedby }" label="Sobre tu empresa" ayuda="Opcional. Hasta 1,000 caracteres." class="sm:col-span-2">
        <textarea :id="id" v-model="estado.datos.descripcion" class="field min-h-24" maxlength="1000" :aria-describedby="describedby" />
      </FormField>
    </section>

    <p v-if="hereda" data-testid="docs-heredados" class="flex items-start gap-2 rounded-xl border border-line bg-surface-low p-3 text-sm text-ink-muted">
      <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <span>Documentos legales cubiertos por tu alta de organizador aprobada: no necesitas volver a subirlos.</span>
    </p>
    <section v-else-if="!consultando" class="card space-y-5 p-6" aria-labelledby="t-docs">
      <div>
        <h2 id="t-docs" class="text-sm font-bold text-ink">Documentos</h2>
        <p class="text-xs text-ink-muted">Opcionales por ahora. Se envían al terminar la solicitud y un administrador los verifica.</p>
      </div>
      <DocumentoUploader v-model="archivos.constancia_fiscal" etiqueta="Constancia de situación fiscal" />
      <DocumentoUploader v-model="archivos.identificacion_oficial" etiqueta="Identificación oficial del representante" />
      <DocumentoUploader v-model="archivos.acta_constitutiva" etiqueta="Acta constitutiva" descripcion="Si eres persona moral." />
    </section>

    <div class="flex justify-end">
      <button type="submit" class="btn-primary px-6 py-3 text-sm" :disabled="consultando">Continuar a recintos</button>
    </div>
  </form>
</template>
