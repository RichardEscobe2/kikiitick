import { useRoute } from 'vue-router';

const INDEPENDIENTES = { nueva: 'SolicitudNueva', recintos: 'SolicitudRecintos', lista: 'MisSolicitudes', detalle: 'MiSolicitud' };
const EN_PERFIL = { nueva: 'PerfilSolicitar', recintos: 'PerfilSolicitarRecintos', lista: 'PerfilSolicitudes', detalle: 'PerfilSolicitud' };

/**
 * Las pantallas del alta de organizador sirven sueltas o dentro del panel de «Mi perfil» (escritorio): cada una navega
 * sin salirse del contexto donde está. `enPerfil` también sirve para no repetir el encabezado que ya pone el panel.
 */
export function useRutasSolicitud() {
    const enPerfil = Boolean(useRoute()?.meta?.enPerfil);

    return { enPerfil, rutas: enPerfil ? EN_PERFIL : INDEPENDIENTES };
}
