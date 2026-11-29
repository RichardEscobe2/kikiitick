import { ref, watch } from 'vue';
import { permitePreferencias } from './useConsentimiento';

/** Vista elegida (Lista o Cuadrícula): se recuerda en el dispositivo salvo que se hayan rechazado las preferencias. */
export function useVistaGuardada(clave) {
    const leer = () => { try { return localStorage.getItem(clave) === 'cuadricula' ? 'cuadricula' : 'lista'; } catch { return 'lista'; } };
    const vista = ref(leer());
    watch(vista, (v) => { if (!permitePreferencias()) return; try { localStorage.setItem(clave, v); } catch { /* modo privado */ } });

    return vista;
}
