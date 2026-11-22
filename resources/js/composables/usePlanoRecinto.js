import { computed, getCurrentScope, onScopeDispose, ref, watch } from 'vue';
import { contarCeldas, generarPlano, recortarAsientos, sugerirDimensiones } from '../utils/plano';

const DEBOUNCE_MS = 250;

/**
 * Plano reactivo de UN recinto: el dibujo sigue a sus parámetros (tipo de escenario, filas, asientos por fila y
 * pasillos) y se contrasta en vivo con el aforo máximo. Es el único dueño de la generación del plano; el
 * asistente B2B lo usa hoy y el editor del organizador (Fase 2.3) podrá reutilizarlo.
 *
 * Reglas:
 * - Redibuja solo con parámetros válidos (un `''` de `v-model.number` no lanza) y tras 250 ms de calma.
 * - Si el plano tiene ediciones manuales NO lo regenera en silencio: marca `pendienteRegenerar` para que la vista
 *   pida confirmar («Regenerar» / «Mantener plano actual»).
 * - Un error de parámetros (p. ej. arena con 2 filas) se muestra en línea sin vaciar el plano previo.
 * - El estado manual (`editadoAMano`, `dimensionesTocadas`) vive en el propio recinto: sobrevive al borrador.
 *
 * @param {object} recinto objeto reactivo (`useSolicitudWizard().estado.recintos[n]`)
 */
export function usePlanoRecinto(recinto) {
  const errorParametros = ref('');
  const pendienteRegenerar = ref(false);
  let temporizador = null;

  const aforo = computed(() => {
    const n = Number(recinto.capacidad_declarada);

    return Number.isInteger(n) && n >= 1 && n <= 100000 ? n : 0;
  });
  const asientos = computed(() => (recinto.plano ? contarCeldas(recinto.plano.celdas).asiento : 0));
  const excede = computed(() => aforo.value > 0 && asientos.value > aforo.value);
  const sobrantes = computed(() => Math.max(0, asientos.value - aforo.value));
  /** Fracción del aforo usada (0–1, tope 1) para la barra. */
  const ocupacion = computed(() => (aforo.value ? Math.min(1, asientos.value / aforo.value) : 0));
  /** neutro | aviso (≥ 90 %) | exceso */
  const nivel = computed(() => (excede.value ? 'exceso' : aforo.value && asientos.value / aforo.value >= 0.9 ? 'aviso' : 'neutro'));

  const pasillosDe = () => String(recinto.pasillos ?? '').split(',').map((s) => s.trim()).filter(Boolean).map(Number);
  const parametrosCompletos = () => Number.isInteger(Number(recinto.filas)) && Number(recinto.filas) > 0
    && Number.isInteger(Number(recinto.asientosPorFila)) && Number(recinto.asientosPorFila) > 0
    && recinto.filas !== '' && recinto.asientosPorFila !== '';

  /** Genera el plano con los parámetros actuales; true si lo logró. Nunca lanza. */
  function regenerar() {
    clearTimeout(temporizador);
    if (!parametrosCompletos()) { errorParametros.value = 'Indica cuántas filas y cuántos asientos por fila tiene el recinto.'; return false; }
    try {
      recinto.plano = generarPlano({ tipo: recinto.tipo ?? 'frontal', filas: Number(recinto.filas), asientosPorFila: Number(recinto.asientosPorFila), pasillos: pasillosDe() });
      recinto.editadoAMano = false;
      pendienteRegenerar.value = false;
      errorParametros.value = '';

      return true;
    } catch (e) {
      errorParametros.value = e.message;

      return false;
    }
  }

  /** El usuario eligió conservar su plano pese al cambio de dimensiones. */
  function mantenerPlano() { pendienteRegenerar.value = false; }

  /** Quita asientos sobrantes desde el final; no toca aforo declarado, filas, columnas ni pasillos. */
  function ajustarAlAforo() {
    if (!recinto.plano || !aforo.value) return;
    recinto.plano.celdas = recortarAsientos(recinto.plano.celdas, aforo.value);
    recinto.editadoAMano = true;
  }

  /** Propone filas × asientos por fila para el aforo (solo si el usuario aún no fijó dimensiones propias). */
  function sugerirParaAforo() {
    if (!aforo.value || recinto.dimensionesTocadas) return;
    if (recinto.plano && recinto.editadoAMano) return;
    Object.assign(recinto, sugerirDimensiones(aforo.value));
    regenerar();
  }

  /** La vista llama a esto al pintar una celda. */
  function marcarEditado() { recinto.editadoAMano = true; }
  /** La vista llama a esto cuando el usuario escribe filas/asientos/pasillos (no cuando cambian por sugerencia). */
  function marcarDimensiones() { recinto.dimensionesTocadas = true; }

  watch(() => [recinto.tipo, recinto.filas, recinto.asientosPorFila, recinto.pasillos], () => {
    clearTimeout(temporizador);
    temporizador = setTimeout(() => {
      if (!parametrosCompletos()) { errorParametros.value = ''; return; }
      if (recinto.plano && recinto.editadoAMano) { pendienteRegenerar.value = true; return; }
      regenerar();
    }, DEBOUNCE_MS);
  });

  if (getCurrentScope()) onScopeDispose(() => clearTimeout(temporizador));

  return { aforo, asientos, excede, sobrantes, ocupacion, nivel, errorParametros, pendienteRegenerar, regenerar, mantenerPlano, ajustarAlAforo, sugerirParaAforo, marcarEditado, marcarDimensiones };
}
