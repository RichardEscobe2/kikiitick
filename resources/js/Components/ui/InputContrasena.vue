<script setup>
import { ref } from 'vue';
import { Eye, EyeOff } from 'lucide-vue-next';

/**
 * Campo de contraseña con botón «mostrar/ocultar». Cada instancia lleva su propio estado: revelar la contraseña
 * no revela su confirmación. Los atributos (`id`, `autocomplete`, `aria-*`, `required`…) pasan al `<input>`,
 * así que encaja tal cual en el slot de `FormField`.
 */
defineOptions({ inheritAttrs: false });
defineProps({
  /** Clases del input (por defecto el estilo `field` del sistema de diseño). */
  claseInput: { type: String, default: 'field' },
});
const modelo = defineModel({ type: String, default: '' });
const visible = ref(false);
</script>

<template>
  <div class="relative">
    <input v-bind="$attrs" v-model="modelo" :type="visible ? 'text' : 'password'" :class="[claseInput, 'pr-12']" />
    <button
      type="button"
      data-testid="alternar-contrasena"
      class="absolute inset-y-0 right-0 flex w-11 cursor-pointer items-center justify-center rounded-r-xl text-ink-muted transition-colors hover:text-brand-text focus-visible:text-brand-text"
      :aria-label="visible ? 'Ocultar contraseña' : 'Mostrar contraseña'"
      :aria-pressed="visible"
      @click="visible = !visible"
    >
      <component :is="visible ? EyeOff : Eye" class="size-5" aria-hidden="true" />
    </button>
  </div>
</template>
