import { axios } from '../composables/useAuth';

/**
 * Guardia compartida del alta B2B (RN-25): quien ya tiene una solicitud abierta no llega a un formulario vacío,
 * por ninguna entrada (menú, enlaces, marcadores, botón Atrás): se le lleva a «Mi solicitud». Un solo punto, sin
 * lógica repetida en cada enlace. Si la consulta falla (red caída) deja pasar: el servidor sigue bloqueando el envío.
 */
export async function sinSolicitudAbierta(to) {
    try {
        const { data } = await axios.get('/api/solicitudes-organizador/vigente');
        if (data?.data?.id) {
            // Desde «Mi perfil» se muestra en su propio panel.
            return { name: to?.meta?.enPerfil ? 'PerfilSolicitud' : 'MiSolicitud', params: { id: data.data.id }, query: { aviso: 'en-proceso' } };
        }
    } catch { /* sin red: el servidor decide al enviar */ }

    return true;
}
