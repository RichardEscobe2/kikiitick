<script setup>
import { onMounted, ref } from 'vue';
import { ArrowLeft } from 'lucide-vue-next';
import { useApi } from '../composables/useApi';

/** Términos y Condiciones y Contrato de Servicio para organizadores (RN-28): la versión vigente es la que se acepta al firmar. */
const version = ref('');
const api = useApi();
onMounted(async () => {
  try { version.value = (await api.get('/api/catalogos', { silencioso: true })).reglas?.terminos_version ?? ''; } catch { /* la versión es informativa */ }
});

const SECCIONES = [
  ['El servicio', 'KikiiTick pone a disposición del organizador una plataforma para publicar recintos y eventos, vender boletos en línea y en taquilla, y validar el acceso. El servicio se contrata por recinto y por el periodo en meses que indica la cotización aceptada.'],
  ['Renta, IVA y vigencia', 'La renta anual por recinto, el IVA y la duración del contrato son los de la cotización que firmas. Si el contrato dura menos de 12 meses se cobra la parte proporcional de la renta anual. Al terminar el periodo, los recintos dejan de aceptar eventos nuevos hasta renovar.'],
  ['Comisión por boleto', 'Por cada boleto vendido en línea, KikiiTick cobra al comprador un cargo por servicio equivalente al porcentaje pactado sobre el precio del boleto (nunca mayor al 12 %). La venta en taquilla física no genera comisión. El cargo de cada boleto queda fijo en el momento de la venta: un cambio posterior del porcentaje no afecta las ventas ya hechas.'],
  ['Pago', 'El pago de la suscripción se realiza por transferencia a la cuenta indicada en la cotización, con la referencia asignada. Los recintos se activan cuando un administrador confirma el pago y aprueba la solicitud.'],
  ['Firma y evidencia', 'Al aceptar, el representante legal declara tener facultades para obligar a la empresa, firma con trazo digital y adjunta su identificación oficial vigente. KikiiTick conserva como evidencia la firma, la fecha y hora, la dirección IP, la versión de estos términos y una huella del contenido aceptado. Es una firma electrónica simple.'],
  ['Datos personales', 'Los documentos del expediente se guardan en un almacenamiento privado y solo se muestran a los administradores que revisan la solicitud, mediante enlaces temporales.'],
  ['Cambios', 'Si estos términos cambian, la nueva versión se aplicará a las contrataciones que se firmen a partir de ese momento.'],
];
</script>

<template>
  <article class="mx-auto w-full max-w-3xl space-y-6 px-4 py-10">
    <router-link to="/" class="btn-secondary px-4 py-2 text-sm"><ArrowLeft class="size-4" aria-hidden="true" /> Volver al inicio</router-link>
    <header>
      <h1 class="text-3xl font-black text-ink">Términos y Condiciones y Contrato de Servicio</h1>
      <p class="mt-1 text-sm text-ink-muted">Para organizadores de eventos<span v-if="version"> · versión {{ version }}</span></p>
    </header>
    <section v-for="[titulo, texto] in SECCIONES" :key="titulo" class="card space-y-2 p-6">
      <h2 class="text-lg font-bold text-ink">{{ titulo }}</h2>
      <p class="text-sm leading-relaxed text-ink-muted">{{ texto }}</p>
    </section>
    <p class="rounded-xl bg-surface-low p-4 text-xs text-ink-muted">Este texto es la versión operativa de los términos. Antes de operar en producción debe ser revisado por un asesor legal.</p>
  </article>
</template>
