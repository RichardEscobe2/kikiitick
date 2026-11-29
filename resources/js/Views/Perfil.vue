<script setup>
import { computed, onMounted, ref } from 'vue';
import { BadgeCheck, FileText, FolderOpen, KeyRound, LogOut, Receipt, ShoppingBag, UserRound } from 'lucide-vue-next';
import ModalBase from '../Components/ui/ModalBase.vue';
import OpcionPerfil from '../Components/perfil/OpcionPerfil.vue';
import DatosPersonales from '../Components/perfil/DatosPersonales.vue';
import DatosFiscales from '../Components/perfil/DatosFiscales.vue';
import CambiarContrasena from '../Components/perfil/CambiarContrasena.vue';
import ExpedienteOrganizador from '../Components/perfil/ExpedienteOrganizador.vue';
import ResumenCompras from '../Components/perfil/ResumenCompras.vue';
import { useApi } from '../composables/useApi';
import { useAuth } from '../composables/useAuth';
import { ROLES_ETIQUETA, accesosPerfilPara } from '../config/navConfig';
import { pestanasPara } from '../config/navMovil';
import { clasificarOrdenes } from '../utils/boletos';

/** «Mi perfil» como pantalla de ajustes: identidad, opciones agrupadas y cada sección bajo demanda (hoja o modal). */
const api = useApi();
const { user, logout } = useAuth();

const rol = computed(() => user.value?.rol ?? 'cliente');
const compra = computed(() => ['cliente', 'organizador'].includes(rol.value));
const iniciales = computed(() => (user.value?.nombre || 'U').trim().split(/\s+/).slice(0, 2).map((p) => p.charAt(0)).join('').toUpperCase());
const correoVerificado = computed(() => !!user.value?.correo_verificado_at);
const accesos = computed(() => accesosPerfilPara(rol.value, pestanasPara(true, rol.value).map((p) => p.to), user.value?.taquilla?.nombre));

// ───────── Estado que muestra cada fila (undefined: cargando; false: no se pudo consultar) ─────────
const fiscales = ref(undefined);
const expediente = ref(undefined);
const ordenes = ref(undefined);

const estadoPersonal = computed(() => {
  const u = user.value;
  if (!u) return 'Cargando…';
  const telefono = !u.telefono ? 'Agrega tu teléfono' : u.telefono_verificado_at ? 'Teléfono verificado ✓' : 'Teléfono sin verificar';

  return `${u.nombre} · ${telefono}`;
});
const segun = (valor, texto) => (valor === undefined ? 'Cargando…' : valor === false ? 'No se pudo consultar' : texto(valor));
const estadoFiscal = computed(() => segun(fiscales.value, (d) => (d?.rfc ? `RFC ${d.rfc}` : 'Sin configurar')));
const estadoExpediente = computed(() => segun(expediente.value, (e) => {
  if (!e) return 'Sin expediente registrado';

  return (e.cambios ?? []).some((c) => c.estatus === 'en_revision') ? 'En revisión' : 'Aprobado';
}));
const estadoCompras = computed(() => segun(ordenes.value, (o) => {
  const g = clasificarOrdenes(o);
  const n = g.proximas.length + g.pasadas.length;

  return n === 1 ? '1 orden pagada' : `${n} órdenes pagadas`;
}));

onMounted(() => {
  const consultar = (destino, url, leer) => api.get(url, { silencioso: true }).then((r) => { destino.value = leer(r); }).catch(() => { destino.value = false; });
  if (compra.value) {
    consultar(fiscales, '/api/perfil/datos-fiscales', (r) => r?.data ?? null);
    consultar(ordenes, '/api/mis-boletos', (r) => (Array.isArray(r) ? r : []));
  }
  if (rol.value === 'organizador') consultar(expediente, '/api/perfil/expediente', (r) => r?.data ?? null);
});

// ───────── Sección abierta ─────────
const seccion = ref(null);
const TITULOS = { datos: 'Datos personales', contrasena: 'Cambiar contraseña', fiscales: 'Datos fiscales (CFDI)', expediente: 'Expediente y contratos', compras: 'Resumen de compras' };
const titulo = computed(() => TITULOS[seccion.value] ?? '');
</script>

<template>
  <div class="mx-auto my-4 w-full max-w-2xl space-y-5 px-4 escritorio:my-10">
    <h1 class="titulo-pagina text-2xl font-extrabold text-ink">Mi perfil</h1>

    <header class="card flex items-center gap-4 p-4 escritorio:p-5" data-testid="identidad">
      <div class="flex size-14 shrink-0 items-center justify-center rounded-full bg-brand-soft text-lg font-black text-brand-text" aria-hidden="true" data-testid="iniciales">{{ iniciales }}</div>
      <div class="min-w-0 flex-1">
        <h2 class="truncate text-lg font-extrabold text-ink" :title="user?.nombre">{{ user?.nombre }}</h2>
        <p class="truncate text-sm text-ink-muted" :title="user?.correo">{{ user?.correo }}</p>
        <p class="mt-1.5 flex flex-wrap items-center gap-1.5">
          <span class="inline-flex items-center rounded-full bg-brand-soft px-2.5 py-0.5 text-xs font-bold text-brand-text" data-testid="rol">{{ ROLES_ETIQUETA[rol] ?? 'Cliente' }}</span>
          <span v-if="correoVerificado" data-testid="correo-verificado" class="badge-ok"><BadgeCheck class="size-3.5" aria-hidden="true" /> Correo verificado</span>
        </p>
      </div>
    </header>

    <section aria-labelledby="g-cuenta">
      <h2 id="g-cuenta" class="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-ink-muted">Cuenta y seguridad</h2>
      <div class="card divide-y divide-line/50 overflow-hidden">
        <OpcionPerfil data-testid="opcion-datos" :icono="UserRound" titulo="Datos personales y teléfono" :subtitulo="estadoPersonal" @click="seccion = 'datos'" />
        <OpcionPerfil data-testid="opcion-contrasena" :icono="KeyRound" titulo="Cambiar contraseña" subtitulo="Actualiza tu clave con verificación OTP" @click="seccion = 'contrasena'" />
      </div>
    </section>

    <section v-if="compra" aria-labelledby="g-factura">
      <h2 id="g-factura" class="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-ink-muted">Facturación y documentos</h2>
      <div class="card divide-y divide-line/50 overflow-hidden">
        <OpcionPerfil data-testid="opcion-fiscales" :icono="Receipt" titulo="Datos fiscales (CFDI)" :subtitulo="estadoFiscal" @click="seccion = 'fiscales'" />
        <OpcionPerfil v-if="rol === 'organizador'" data-testid="opcion-expediente" :icono="FolderOpen" titulo="Expediente y contratos" :subtitulo="estadoExpediente" @click="seccion = 'expediente'" />
        <OpcionPerfil data-testid="opcion-compras" :icono="ShoppingBag" titulo="Resumen de compras" :subtitulo="estadoCompras" @click="seccion = 'compras'" />
      </div>
    </section>

    <nav v-if="accesos.length" aria-labelledby="g-accesos" data-testid="mas-opciones">
      <h2 id="g-accesos" class="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-ink-muted">Accesos rápidos</h2>
      <div class="card divide-y divide-line/50 overflow-hidden">
        <OpcionPerfil v-for="a in accesos" :key="a.to" :to="a.to" :icono="a.icon ?? FileText" :titulo="a.label" :subtitulo="a.detalle" />
      </div>
    </nav>

    <button type="button" data-testid="cerrar-sesion" class="card flex min-h-[52px] w-full cursor-pointer items-center justify-center gap-2 text-sm font-bold text-danger active:bg-surface-low dark:text-rose-300" @click="logout">
      <LogOut class="size-5" aria-hidden="true" /> Cerrar sesión
    </button>

    <ModalBase :model-value="!!seccion" :titulo="titulo" tamano="md" @update:model-value="(v) => { if (!v) seccion = null; }">
      <DatosPersonales v-if="seccion === 'datos'" />
      <CambiarContrasena v-else-if="seccion === 'contrasena'" />
      <DatosFiscales v-else-if="seccion === 'fiscales'" :guardados="fiscales || null" @guardado="(d) => { fiscales = d; }" />
      <ExpedienteOrganizador v-else-if="seccion === 'expediente'" @cambio="(e) => { expediente = e; }" />
      <template v-else-if="seccion === 'compras'">
        <ResumenCompras :ordenes="ordenes || []" />
        <router-link to="/mis-boletos" class="btn-secondary mt-4 flex min-h-12 w-full items-center justify-center text-sm">Ver mis boletos</router-link>
      </template>
    </ModalBase>
  </div>
</template>
