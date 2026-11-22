import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import ImagenEventoField from '../ImagenEventoField.vue';

const montar = (inicial = { modo: 'archivo', archivo: null, url: '' }) => {
    const modelo = ref(inicial);
    const w = mount(ImagenEventoField, { props: { modelValue: modelo.value, 'onUpdate:modelValue': (v) => { modelo.value = v; w.setProps({ modelValue: v }); } } });

    return { w, modelo };
};
const archivo = (nombre, tipo, bytes = 10) => new File([new Uint8Array(bytes)], nombre, { type: tipo });
const elegir = async (w, f) => {
    const input = w.find('[data-testid="archivo-imagen"]');
    Object.defineProperty(input.element, 'files', { value: [f], configurable: true });
    await input.trigger('change');
};

describe('ImagenEventoField (O-04 / RF-28)', () => {
    it('tiene dos pestañas accesibles y cambia de modo', async () => {
        const { w, modelo } = montar();
        expect(w.find('[role="tablist"]').exists()).toBe(true);
        expect(w.find('[data-testid="tab-archivo"]').attributes('aria-selected')).toBe('true');
        await w.find('[data-testid="tab-url"]').trigger('click');
        expect(modelo.value.modo).toBe('url');
        expect(w.find('[data-testid="url-imagen"]').exists()).toBe(true);
    });

    it('acepta PNG/JPG/WebP, muestra la vista previa y la revoca al desmontar', async () => {
        const crear = vi.fn(() => 'blob:previa');
        const revocar = vi.fn();
        globalThis.URL.createObjectURL = crear;
        globalThis.URL.revokeObjectURL = revocar;
        const { w, modelo } = montar();
        await elegir(w, archivo('a.png', 'image/png'));
        expect(modelo.value.archivo.name).toBe('a.png');
        await w.vm.$nextTick();
        expect(w.find('[data-testid="previa-imagen"]').attributes('src')).toBe('blob:previa');
        w.unmount();
        expect(revocar).toHaveBeenCalledWith('blob:previa');
    });

    it('rechaza un tipo no permitido y un archivo de más de 5 MB antes de enviar', async () => {
        const { w, modelo } = montar();
        await elegir(w, archivo('a.svg', 'image/svg+xml'));
        expect(w.find('[data-testid="error-imagen"]').text()).toContain('PNG, JPG o WebP');
        await elegir(w, archivo('grande.jpg', 'image/jpeg', 5 * 1024 * 1024 + 1));
        expect(w.find('[data-testid="error-imagen"]').text()).toContain('5 MB');
        expect(modelo.value.archivo).toBeNull();
    });

    it('en modo enlace muestra la previa y avisa si no carga', async () => {
        const { w } = montar({ modo: 'url', archivo: null, url: 'https://e.com/x.jpg' });
        const img = w.find('[data-testid="previa-imagen"]');
        expect(img.attributes('src')).toBe('https://e.com/x.jpg');
        await img.trigger('error');
        expect(w.text()).toContain('No pudimos cargar esa imagen');
    });
});
