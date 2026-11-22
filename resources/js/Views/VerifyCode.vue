<template>
  <div class="min-h-[75vh] flex items-center justify-center py-10 px-4">
    <VerificationCard
      v-model:code="codigo"
      title="Verifica tu cuenta"
      subtitle="Hemos enviado un código de 6 dígitos a"
      :email="correo"
      button-text="Validar y Crear Cuenta"
      icon-type="mail"
      action-type="verify_account"
      :loading="cargando"
      :error-msg="errorMsg"
      :disable-submit="codigo.length !== 6 || exito"
      @submit="verificarCodigo"
      @resend="reenviarCodigo"
    >
      <PanelRedireccion
        v-if="exito"
        titulo="¡Cuenta activada!"
        mensaje="Te llevamos a iniciar sesión en"
        :restante="restante"
        :duracion="SEGUNDOS_REDIRECCION"
        accion="Ir a iniciar sesión ahora"
        @ir="irYa"
      />
    </VerificationCard>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { axios } from '../composables/useAuth';
import VerificationCard from '../Components/VerificationCard.vue';
import PanelRedireccion from '../Components/ui/PanelRedireccion.vue';
import { useRedireccionDiferida } from '../composables/useRedireccionDiferida';

const route = useRoute();
const router = useRouter();

const correo = ref('');
const codigo = ref('');
const cargando = ref(false);
const errorMsg = ref('');
const exito = ref(false);

const SEGUNDOS_REDIRECCION = 3;
const { restante, iniciar: iniciarRedireccion, irYa } = useRedireccionDiferida(SEGUNDOS_REDIRECCION, () => router.push('/login'));

onMounted(() => {
  correo.value = route.query.correo || '';
});

const verificarCodigo = async () => {
  if (codigo.value.length !== 6 || exito.value) return;

  cargando.value = true;
  errorMsg.value = '';

  try {
    await axios.post('/api/verificar-codigo', { correo: correo.value, codigo: codigo.value });
    exito.value = true;
    iniciarRedireccion();
  } catch (e) {
    // 🐛 El backend siempre responde con la clave 'message' (nunca 'error') —
    // con e.response?.data?.error el texto real (código incorrecto vs.
    // expirado) nunca llegaba a mostrarse, siempre caía al genérico.
    errorMsg.value = e.response?.data?.message || 'Código inválido.';
  } finally {
    cargando.value = false;
  }
};

const reenviarCodigo = async () => {
  errorMsg.value = '';
  try {
    await axios.post('/api/enviar-codigo', { correo: correo.value });
  } catch (e) {
    errorMsg.value = e.response?.data?.message || 'No se pudo reenviar el código.';
  }
};
</script>
