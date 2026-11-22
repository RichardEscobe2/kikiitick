import { computed, onBeforeUnmount, ref } from 'vue';

/**
 * Cuenta regresiva real antes de una redirección («Te llevamos a iniciar sesión en 3 s»). La cuenta empieza al
 * llamar a `iniciar()` (no al montar) y cada instancia limpia su propio intervalo al desmontarse.
 * `irYa()` adelanta la redirección sin dejar que se dispare una segunda vez al terminar el tiempo.
 *
 * @param {number} segundos duración total
 * @param {() => void} alTerminar acción de redirección; se ejecuta UNA sola vez
 */
export function useRedireccionDiferida(segundos, alTerminar) {
  const restante = ref(segundos);
  const activa = ref(false);
  let intervalo = null;
  let ejecutada = false;

  const detener = () => {
    if (intervalo !== null) clearInterval(intervalo);
    intervalo = null;
  };

  const ejecutar = () => {
    detener();
    activa.value = false;
    if (ejecutada) return;
    ejecutada = true;
    alTerminar();
  };

  const iniciar = () => {
    if (activa.value || ejecutada) return;
    restante.value = segundos;
    activa.value = true;
    intervalo = setInterval(() => {
      restante.value -= 1;
      if (restante.value <= 0) ejecutar();
    }, 1000);
  };

  onBeforeUnmount(detener);

  return {
    restante,
    activa,
    /** 0–100 de lo transcurrido; para `aria-valuenow`. */
    progreso: computed(() => Math.round(((segundos - restante.value) / segundos) * 100)),
    iniciar,
    irYa: ejecutar,
  };
}
