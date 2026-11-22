<script setup>
/** Texto de los Términos y Condiciones y del Contrato de Servicio para organizadores (RN-28): una sola fuente para la página pública y para la aceptación. */
defineProps({ compacto: { type: Boolean, default: false } });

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
  <div class="space-y-4">
    <section v-for="[titulo, texto] in SECCIONES" :key="titulo" :class="compacto ? 'space-y-1' : 'card space-y-2 p-6'">
      <h2 :class="compacto ? 'text-sm font-bold text-ink' : 'text-lg font-bold text-ink'">{{ titulo }}</h2>
      <p :class="compacto ? 'text-xs leading-relaxed text-ink-muted' : 'text-sm leading-relaxed text-ink-muted'">{{ texto }}</p>
    </section>
  </div>
</template>
