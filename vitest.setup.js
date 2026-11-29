import { afterEach } from 'vitest';
import { config } from '@vue/test-utils';

// Los componentes se montan sin router ni red: cada prueba aporta sus propios mocks.
config.global.stubs = { RouterLink: { template: '<a><slot /></a>' }, RouterView: true, transition: true };

afterEach(() => {
    try { localStorage.clear(); } catch { /* jsdom sin storage */ }
});
