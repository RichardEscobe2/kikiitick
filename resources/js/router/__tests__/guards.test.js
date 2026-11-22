import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('axios', () => ({ default: { get: vi.fn() } }));
vi.mock('../index', () => ({ default: { push: vi.fn(), currentRoute: { value: { fullPath: '/' } } } }));

import axios from 'axios';
import { sinSolicitudAbierta } from '../guards';

describe('sinSolicitudAbierta (RN-25)', () => {
    beforeEach(() => { axios.get.mockReset(); });

    it('con una solicitud abierta redirige a «Mi solicitud» con el aviso', async () => {
        axios.get.mockResolvedValue({ data: { data: { id: 12, estatus: 'cotizada' } } });
        expect(await sinSolicitudAbierta()).toEqual({ name: 'MiSolicitud', params: { id: 12 }, query: { aviso: 'en-proceso' } });
        expect(axios.get).toHaveBeenCalledWith('/api/solicitudes-organizador/vigente');
    });

    it('sin solicitud abierta deja pasar', async () => {
        axios.get.mockResolvedValue({ data: { data: null } });
        expect(await sinSolicitudAbierta()).toBe(true);
    });

    it('con la red caída deja pasar (el servidor sigue bloqueando el envío)', async () => {
        axios.get.mockImplementation(async () => { throw new Error('Network Error'); });
        expect(await sinSolicitudAbierta()).toBe(true);
    });
});
