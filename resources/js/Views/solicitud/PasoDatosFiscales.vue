<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import DocumentoUploader from '../../Components/ui/DocumentoUploader.vue';
import FormField from '../../Components/ui/FormField.vue';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { onKeydownNombre, onKeydownRfc, onKeydownTelefono, sanearNombre, sanearRfc, sanearTelefono } from '../../composables/useSaneoFormulario';
import { useSolicitudWizard, validarDatos } from '../../composables/useSolicitudWizard';

const router = useRouter();
const api = useApi();
const { user } = useAuth();
const { estado, archivos, guardar } = useSolicitudWizard();

const regimenes = ref([]);
const errores = reactive({});
// Un organizador activo que amplía recintos reutiliza sus datos fiscales aprobados.
const amplia = computed(() => user.value?.rol === 'organizador');

const continuar = () => {
  for (const k of Object.keys(errores)) delete errores[k];
  Object.assign(errores, validarDatos(estado.datos, { exigirFiscales: !amplia.value }));
  if (Object.keys(errores).length) return;
  estado.datosListos = true;
  guardar();
  router.push({ name: 'SolicitudRecintos' });
};

onMounted(async () => {
  try {
    regimenes.value = (await api.get('/api/catalogos', { silencioso: true })).regimenes_fiscales ?? [];
  } catch { /* el select queda vacío y se avisa abajo */ }
});
</script>

<template>
  <form class="mx-auto w-full max-w-3xl space-y-6" novalidate @submit.prevent="continuar">
    <header>
      <h1 class="text-2xl font-black text-ink">Datos fiscales de tu empresa</h1>
      <p class="mt-1 text-sm text-ink-muted">Con estos datos un administrador prepara tu cotización y tu contrato.</p>
    </header>

    <p v-if="amplia" class="rounded-xl border border-line bg-surface-low p-3 text-sm text-ink-muted">
      Ya eres organizador: puedes continuar sin llenar esta sección y reutilizaremos tus datos fiscales aprobados.
    </p>

    <section class="card grid gap-4 p-6 sm:grid-cols-2" aria-labelledby="t-fiscal">
      <h2 id="t-fiscal" class="text-sm font-bold text-ink sm:col-span-2">Datos del contribuyente</h2>

      <FormField v-slot="{ id, describedby, invalid }" label="Razón social" :requerido="!amplia" :error="errores.razon_social" class="sm:col-span-2">
        <input :id="id" v-model="estado.datos.razon_social" class="field" maxlength="255" autocomplete="organization" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="RFC" :requerido="!amplia" ayuda="12 o 13 caracteres, sin guiones." :error="errores.rfc">
        <input :id="id" v-model="estado.datos.rfc" class="field uppercase" maxlength="13" autocomplete="off" :aria-invalid="invalid" :aria-describedby="describedby"
          @keydown="onKeydownRfc" @input="estado.datos.rfc = sanearRfc(estado.datos.rfc)" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Régimen fiscal" :requerido="!amplia" :error="errores.regimen_fiscal">
        <select :id="id" v-model="estado.datos.regimen_fiscal" class="field" :aria-invalid="invalid" :aria-describedby="describedby">
          <option value="">Elige uno</option>
          <option v-for="r in regimenes" :key="r.clave" :value="r.clave">{{ r.clave }} · {{ r.descripcion }}</option>
        </select>
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Domicilio fiscal" :requerido="!amplia" :error="errores.domicilio_fiscal">
        <input :id="id" v-model="estado.datos.domicilio_fiscal" class="field" maxlength="255" autocomplete="street-address" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Código postal fiscal" :requerido="!amplia" :error="errores.codigo_postal_fiscal">
        <input :id="id" v-model="estado.datos.codigo_postal_fiscal" class="field" maxlength="5" inputmode="numeric" autocomplete="postal-code" :aria-invalid="invalid" :aria-describedby="describedby"
          @input="estado.datos.codigo_postal_fiscal = estado.datos.codigo_postal_fiscal.replace(/\D/g, '')" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Representante legal" :requerido="!amplia" :error="errores.representante_legal">
        <input :id="id" v-model="estado.datos.representante_legal" class="field" maxlength="255" autocomplete="name" :aria-invalid="invalid" :aria-describedby="describedby"
          @keydown="onKeydownNombre" @input="estado.datos.representante_legal = sanearNombre(estado.datos.representante_legal)" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Teléfono de contacto" :requerido="!amplia" ayuda="10 dígitos." :error="errores.telefono_contacto">
        <input :id="id" v-model="estado.datos.telefono_contacto" class="field" maxlength="10" inputmode="numeric" autocomplete="tel-national" :aria-invalid="invalid" :aria-describedby="describedby"
          @keydown="onKeydownTelefono" @input="estado.datos.telefono_contacto = sanearTelefono(estado.datos.telefono_contacto)" />
      </FormField>

      <FormField v-slot="{ id, describedby, invalid }" label="Correo de facturación" :requerido="!amplia" :error="errores.correo_facturacion" class="sm:col-span-2">
        <input :id="id" v-model="estado.datos.correo_facturacion" type="email" class="field" maxlength="255" autocomplete="email" :aria-invalid="invalid" :aria-describedby="describedby" />
      </FormField>

      <FormField v-slot="{ id, describedby }" label="Sobre tu empresa" ayuda="Opcional. Hasta 1,000 caracteres." class="sm:col-span-2">
        <textarea :id="id" v-model="estado.datos.descripcion" class="field min-h-24" maxlength="1000" :aria-describedby="describedby" />
      </FormField>
    </section>

    <section class="card space-y-5 p-6" aria-labelledby="t-docs">
      <div>
        <h2 id="t-docs" class="text-sm font-bold text-ink">Documentos</h2>
        <p class="text-xs text-ink-muted">Opcionales por ahora. Se envían al terminar la solicitud y un administrador los verifica.</p>
      </div>
      <DocumentoUploader v-model="archivos.constancia_fiscal" etiqueta="Constancia de situación fiscal" />
      <DocumentoUploader v-model="archivos.identificacion_oficial" etiqueta="Identificación oficial del representante" />
      <DocumentoUploader v-model="archivos.acta_constitutiva" etiqueta="Acta constitutiva" descripcion="Si eres persona moral." />
    </section>

    <div class="flex justify-end">
      <button type="submit" class="btn-primary px-6 py-3 text-sm">Continuar a recintos</button>
    </div>
  </form>
</template>
