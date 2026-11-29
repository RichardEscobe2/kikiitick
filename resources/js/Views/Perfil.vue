<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { FileText, FolderOpen, Inbox, LogOut, Phone, QrCode, Receipt, ShoppingBag, Store, Ticket } from 'lucide-vue-next';
import OpcionPerfil from '../Components/perfil/OpcionPerfil.vue';
import HeroCuenta from '../Components/perfil/HeroCuenta.vue';
import MenuLateral from '../Components/perfil/MenuLateral.vue';
import DatosPersonales from '../Components/perfil/DatosPersonales.vue';
import DatosFiscales from '../Components/perfil/DatosFiscales.vue';
import CambiarContrasena from '../Components/perfil/CambiarContrasena.vue';
import ExpedienteOrganizador from '../Components/perfil/ExpedienteOrganizador.vue';
import ResumenCompras from '../Components/perfil/ResumenCompras.vue';
import { useApi } from '../composables/useApi';
import { useAuth } from '../composables/useAuth';
import { useEsMovil } from '../composables/useDispositivo';
import { ROLES_ETIQUETA, accesosPerfilPara } from '../config/navConfig';
import { pestanasPara } from '../config/navMovil';
import { seccionesPerfil } from '../config/perfil';
import { clasificarOrdenes, resumenBoletos } from '../utils/boletos';

/**
 * «Mi perfil». Escritorio: panel lateral y contenido de la sección activa (maestro-detalle). Móvil y app: pantalla de
 * cuenta y, al elegir una opción, una sub-pantalla a pantalla completa con «←» en la barra superior.
 */
const api = useApi();
const route = useRoute();
const { user, logout } = useAuth();
const esMovil = useEsMovil();

const rol = computed(() => user.value?.rol ?? 'cliente');
const etiquetaRol = computed(() => ROLES_ETIQUETA[rol.value] ?? 'Cliente');
const iniciales = computed(() => (user.value?.nombre || 'U').trim().split(/\s+/).slice(0, 2).map((p) => p.charAt(0)).join('').toUpperCase());
const secciones = computed(() => seccionesPerfil(rol.value));
const accesos = computed(() => accesosPerfilPara(rol.value, pestanasPara(true, rol.value).map((p) => p.to), user.value?.taquilla?.nombre));
const tiene = (slug) => secciones.value.some((s) => s.slug === slug);

// En móvil, «/perfil» es el menú; en escritorio siempre hay una sección abierta.
const activa = computed(() => {
  const pedida = route.meta.seccion;
  if (pedida && tiene(pedida)) return pedida;

  return esMovil.value ? null : 'datos';
});
const seccion = computed(() => secciones.value.find((s) => s.slug === activa.value) ?? null);

// ───────── Estado real de cada sección (undefined: cargando; false: no se pudo consultar) ─────────
const fiscales = ref(undefined);
const expediente = ref(undefined);
const ordenes = ref(undefined);

const telefono = computed(() => (!user.value?.telefono ? 'Falta' : user.value.telefono_verificado_at ? 'Verificado' : 'Sin verificar'));
const segun = (valor, texto, cargando = 'Cargando…', fallo = 'No se pudo consultar') => (valor === undefined ? cargando : valor === false ? fallo : texto(valor));
const estadoExpedienteDe = (e) => (!e ? 'Sin registro' : (e.cambios ?? []).some((c) => c.estatus === 'en_revision') ? 'En revisión' : 'Aprobado');
const grupos = computed(() => clasificarOrdenes(ordenes.value || []));
const pagadas = computed(() => grupos.value.proximas.length + grupos.value.pasadas.length);
const textoOrdenes = computed(() => (pagadas.value === 1 ? '1 orden pagada' : `${pagadas.value} órdenes pagadas`));

const subtitulos = computed(() => {
  const u = user.value;
  const estadoTelefono = { Falta: 'Agrega tu teléfono', Verificado: 'Teléfono verificado ✓', 'Sin verificar': 'Teléfono sin verificar' }[telefono.value];

  return {
    datos: u ? `${u.nombre} · ${estadoTelefono}` : 'Cargando…',
    seguridad: 'Actualiza tu clave con verificación OTP',
    fiscales: segun(fiscales.value, (d) => (d?.rfc ? `RFC ${d.rfc}` : 'Sin configurar')),
    expediente: segun(expediente.value, (e) => (e ? estadoExpedienteDe(e) : 'Sin expediente registrado')),
    compras: segun(ordenes.value, () => textoOrdenes.value),
  };
});

const metricas = computed(() => {
  const dato = (valor, texto) => segun(valor, texto, '…', '—');
  const boletos = { clave: 'boletos', etiqueta: 'Boletos', icono: Ticket, to: '/mis-boletos', valor: dato(ordenes.value, () => `${resumenBoletos(grupos.value.proximas).activos} activos`) };
  const fiscal = { clave: 'fiscales', etiqueta: 'Estado fiscal', icono: Receipt, to: '/perfil/fiscales', valor: dato(fiscales.value, (d) => (d?.rfc ? 'Listo' : 'Pendiente')) };
  const fono = { clave: 'telefono', etiqueta: 'Teléfono', icono: Phone, to: '/perfil/datos', valor: telefono.value };

  return {
    organizador: [boletos, fiscal, { clave: 'expediente', etiqueta: 'Expediente', icono: FolderOpen, to: '/perfil/expediente', valor: dato(expediente.value, estadoExpedienteDe) }],
    vendedor: [{ clave: 'caja', etiqueta: 'Mi caja', icono: Store, to: '/pos/mis-ventas', valor: user.value?.taquilla?.nombre || 'Sin asignar' }, fono],
    acceso: [{ clave: 'escaner', etiqueta: 'Control de acceso', icono: QrCode, to: '/puerta', valor: 'Escanear' }, fono],
    admin: [{ clave: 'solicitudes', etiqueta: 'Solicitudes', icono: Inbox, to: '/admin/solicitudes', valor: 'Revisar' }, fono],
  }[rol.value] ?? [boletos, { clave: 'compras', etiqueta: 'Compras', icono: ShoppingBag, to: '/perfil/compras', valor: dato(ordenes.value, () => `${pagadas.value} ${pagadas.value === 1 ? 'orden' : 'órdenes'}`) }, fiscal];
});

/** Insignias de estado en la cabecera de la sección. */
const insignias = computed(() => {
  const ok = (texto) => ({ texto, clase: 'badge-ok' });
  const aviso = (texto) => ({ texto, clase: 'badge-warn' });
  switch (activa.value) {
    case 'datos':
      return [user.value?.correo_verificado_at ? ok('Correo verificado') : aviso('Correo sin verificar'), telefono.value === 'Verificado' ? ok('Teléfono verificado') : aviso(telefono.value === 'Falta' ? 'Falta teléfono' : 'Teléfono sin verificar')];
    case 'seguridad':
      return [ok('Código OTP obligatorio')];
    case 'fiscales':
      return fiscales.value === undefined || fiscales.value === false ? [] : [fiscales.value?.rfc ? ok('RFC configurado') : aviso('RFC sin configurar')];
    case 'expediente':
      return expediente.value ? [estadoExpedienteDe(expediente.value) === 'Aprobado' ? ok('Expediente aprobado') : aviso('Expediente en revisión')] : [];
    default:
      return [];
  }
});

const GRUPOS = [['cuenta', 'Cuenta y seguridad'], ['documentos', 'Facturación y documentos']];
const filas = (grupo) => secciones.value.filter((s) => s.grupo === grupo);

onMounted(() => {
  const consultar = (destino, url, leer) => api.get(url, { silencioso: true }).then((r) => { destino.value = leer(r); }).catch(() => { destino.value = false; });
  if (tiene('fiscales')) {
    consultar(fiscales, '/api/perfil/datos-fiscales', (r) => r?.data ?? null);
    consultar(ordenes, '/api/mis-boletos', (r) => (Array.isArray(r) ? r : []));
  }
  if (tiene('expediente')) consultar(expediente, '/api/perfil/expediente', (r) => r?.data ?? null);
});
</script>

<template>
  <div :class="esMovil ? 'w-full overflow-x-clip' : 'mx-auto my-10 w-full max-w-5xl px-4'">
    <!-- Móvil: pantalla de cuenta -->
    <div v-if="esMovil && !seccion" class="mx-auto w-full max-w-2xl space-y-5 px-4 py-4" data-testid="perfil-raiz">
      <h1 class="titulo-pagina">Mi perfil</h1>
      <HeroCuenta :usuario="user" :iniciales="iniciales" :rol="etiquetaRol" :metricas="metricas" />

      <template v-for="[grupo, nombre] in GRUPOS" :key="grupo">
        <section v-if="filas(grupo).length" :aria-labelledby="`g-${grupo}`">
          <h2 :id="`g-${grupo}`" class="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-ink-muted">{{ nombre }}</h2>
          <div class="card divide-y divide-line/50 overflow-hidden">
            <OpcionPerfil v-for="s in filas(grupo)" :key="s.slug" :data-testid="`opcion-${s.slug}`" :to="`/perfil/${s.slug}`" :icono="s.icono" :tono="s.tono"
              :titulo="s.fila ?? s.menu" :subtitulo="subtitulos[s.slug]" />
          </div>
        </section>
      </template>

      <nav v-if="accesos.length" aria-labelledby="g-accesos" data-testid="mas-opciones">
        <h2 id="g-accesos" class="mb-2 px-1 text-xs font-bold uppercase tracking-wide text-ink-muted">Accesos rápidos</h2>
        <div class="card divide-y divide-line/50 overflow-hidden">
          <OpcionPerfil v-for="a in accesos" :key="a.to" :to="a.to" :icono="a.icon ?? FileText" :titulo="a.label" :subtitulo="a.detalle" />
        </div>
      </nav>

      <button type="button" data-testid="cerrar-sesion" class="card flex min-h-[56px] w-full cursor-pointer items-center justify-center gap-2 text-sm font-bold text-danger active:bg-surface-low dark:text-rose-300" @click="logout">
        <LogOut class="size-5" aria-hidden="true" /> Cerrar sesión
      </button>
    </div>

    <!-- Sección activa: sub-pantalla (móvil) o panel derecho (escritorio) -->
    <div v-else :class="esMovil ? '' : 'flex items-start gap-6'">
      <h1 v-if="!esMovil" class="sr-only">Mi perfil</h1>
      <MenuLateral v-if="!esMovil" :usuario="user" :iniciales="iniciales" :rol="etiquetaRol" :secciones="secciones" :activa="activa" :accesos="accesos" @salir="logout" />

      <section v-if="seccion" :key="seccion.slug" :data-testid="esMovil ? 'sub-pantalla' : 'panel-seccion'" :data-seccion="seccion.slug" aria-labelledby="t-seccion"
        :class="esMovil ? 'entrada-lateral mx-auto w-full max-w-2xl px-4 pt-4 [&_input]:scroll-mb-28 [&_select]:scroll-mb-28' : 'card min-w-0 flex-1 p-6'">
        <header :class="esMovil ? 'mb-4' : 'mb-5 border-b border-line/60 pb-4'">
          <h2 id="t-seccion" :class="esMovil ? 'sr-only' : 'text-xl font-extrabold text-ink'">{{ seccion.menu }}</h2>
          <p v-if="seccion.descripcion" class="text-sm text-ink-muted" :class="esMovil ? '' : 'mt-1'">{{ seccion.descripcion }}</p>
          <p v-if="insignias.length" class="mt-2 flex flex-wrap gap-1.5" data-testid="insignias-seccion">
            <span v-for="i in insignias" :key="i.texto" :class="i.clase">{{ i.texto }}</span>
          </p>
        </header>

        <div :class="esMovil ? 'pb-4' : ''">
          <DatosPersonales v-if="seccion.slug === 'datos'" />
          <CambiarContrasena v-else-if="seccion.slug === 'seguridad'" />
          <DatosFiscales v-else-if="seccion.slug === 'fiscales'" :guardados="fiscales || null" @guardado="(d) => { fiscales = d; }" />
          <ExpedienteOrganizador v-else-if="seccion.slug === 'expediente'" @cambio="(e) => { expediente = e; }" />
          <template v-else-if="seccion.slug === 'compras'">
            <ResumenCompras :ordenes="ordenes || []" />
            <router-link to="/mis-boletos" class="btn-secondary mt-4 flex min-h-12 w-full items-center justify-center text-sm escritorio:w-auto escritorio:px-6">Ver mis boletos</router-link>
          </template>
        </div>
      </section>
    </div>
  </div>
</template>
