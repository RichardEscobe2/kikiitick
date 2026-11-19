import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';
import { useOnline } from '../useOnline';

const montar = () => {
    let api;
    const w = mount(defineComponent({ setup() { api = useOnline(); return () => null; } }));

    return { api, w };
};

describe('useOnline', () => {
    it('refleja navigator.onLine y reacciona a los eventos online/offline', () => {
        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(true);
        const { api } = montar();
        expect(api.enLinea.value).toBe(true);
        window.dispatchEvent(new Event('offline'));
        expect(api.enLinea.value).toBe(false);
        window.dispatchEvent(new Event('online'));
        expect(api.enLinea.value).toBe(true);
    });

    it('deja de escuchar al desmontar', () => {
        const { api, w } = montar();
        w.unmount();
        window.dispatchEvent(new Event('offline'));
        expect(api.enLinea.value).toBe(true);
    });
});
