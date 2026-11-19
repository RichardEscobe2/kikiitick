import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }));
vi.mock('../../router', () => ({ default: {} }));

import axios from 'axios';
import { useAuth } from '../useAuth';

describe('useAuth', () => {
    beforeEach(() => {
        vi.resetAllMocks();
        useAuth().user.value = null;
    });

    it('sin sesión: rol cliente y no autenticado', async () => {
        axios.get.mockRejectedValue({ response: { status: 401 } });
        const auth = useAuth();
        await auth.fetchUser();
        expect(auth.isAuthenticated.value).toBe(false);
        expect(auth.userRole.value).toBe('cliente');
        expect(auth.loading.value).toBe(false);
    });

    it('con sesión: expone el rol del usuario', async () => {
        axios.get.mockResolvedValue({ data: { id: 1, rol: 'organizador' } });
        const auth = useAuth();
        await auth.fetchUser();
        expect(auth.isAuthenticated.value).toBe(true);
        expect(auth.isOrganizador.value).toBe(true);
        expect(auth.isAdmin.value).toBe(false);
    });
});
