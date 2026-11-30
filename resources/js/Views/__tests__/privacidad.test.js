import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));

import { AVISO_PRIVACIDAD } from '../../utils/textosLegales';
import PaginaLegal from '../PaginaLegal.vue';

const montar = async (privacidad) => {
    api.get.mockResolvedValue({ reglas: {}, privacidad });
    const w = mount(PaginaLegal, { props: { titulo: 'Aviso de privacidad integral', secciones: AVISO_PRIVACIDAD, conContacto: true }, global: { stubs: { RouterLink: true } } });
    await flushPromises();

    return w;
};

describe('Aviso de privacidad', () => {
    beforeEach(() => vi.clearAllMocks());

    it('cubre responsable, datos, finalidades, transferencias, ARCO y conservación', async () => {
        const w = await montar({ responsable: '', domicilio: '', correo: '' });
        for (const t of ['Responsable', 'Datos que recabamos', 'Finalidades necesarias', 'Transferencias', 'Derechos ARCO', 'Conservación']) expect(w.text()).toContain(t);
    });

    it('no inventa el contacto: dice que falta, o muestra el configurado', async () => {
        expect((await montar({ responsable: '', domicilio: '', correo: '' })).find('[data-testid="contacto-privacidad"]').text()).toContain('Pendiente de publicar');
        expect((await montar({ responsable: 'Persona X', domicilio: 'Calle 1', correo: 'privacidad@example.com' })).text()).toContain('privacidad@example.com');
    });
});
