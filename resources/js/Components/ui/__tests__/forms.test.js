import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import AuthCard from '../AuthCard.vue';
import FormField from '../FormField.vue';

describe('FormField', () => {
    const montar = (props = {}, slot = '<template #default="{ id, describedby, invalid }"><input :id="id" :aria-describedby="describedby" :aria-invalid="invalid" /></template>') =>
        mount(FormField, { props: { label: 'Correo electrónico', ...props }, slots: { default: slot } });

    it('asocia la etiqueta con el control mediante id', () => {
        const w = montar();
        const id = w.find('input').attributes('id');
        expect(id).toBeTruthy();
        expect(w.find('label').attributes('for')).toBe(id);
        expect(w.find('label').text()).toContain('Correo electrónico');
    });

    it('marca obligatorio con asterisco oculto a lectores y lo indica en texto', () => {
        const w = montar({ requerido: true });
        expect(w.find('label [aria-hidden="true"]').text()).toBe('*');
        expect(w.find('label .sr-only').text()).toMatch(/obligatorio/i);
    });

    it('un error se anuncia como alerta, el control queda inválido y apunta al mensaje', () => {
        const w = montar({ error: 'Escribe un correo válido.' });
        const alerta = w.find('[role="alert"]');
        expect(alerta.text()).toBe('Escribe un correo válido.');
        expect(w.find('input').attributes('aria-invalid')).toBe('true');
        expect(w.find('input').attributes('aria-describedby')).toContain(alerta.attributes('id'));
    });

    it('la ayuda se asocia al control y el error la reemplaza', () => {
        const w = montar({ ayuda: 'Usa el correo de tu constancia.' });
        expect(w.text()).toContain('Usa el correo de tu constancia.');
        expect(w.find('input').attributes('aria-describedby')).toBeTruthy();
        expect(w.find('input').attributes('aria-invalid')).toBeUndefined();
    });

    it('sin error ni ayuda no deja aria-describedby vacío', () => {
        expect(montar().find('input').attributes('aria-describedby')).toBeUndefined();
    });
});

describe('AuthCard', () => {
    it('muestra título, subtítulo, contenido y pie', () => {
        const w = mount(AuthCard, { props: { titulo: 'Iniciar sesión', subtitulo: 'Para ver tus boletos' }, slots: { default: '<form id="f" />', pie: '<p id="p">pie</p>' } });
        expect(w.find('h1').text()).toBe('Iniciar sesión');
        expect(w.text()).toContain('Para ver tus boletos');
        expect(w.find('#f').exists() && w.find('#p').exists()).toBe(true);
    });

    it('un aviso de error de formulario se anuncia como alerta', () => {
        const w = mount(AuthCard, { props: { titulo: 'x', error: 'Credenciales incorrectas.' } });
        expect(w.find('[role="alert"]').text()).toContain('Credenciales incorrectas.');
        expect(mount(AuthCard, { props: { titulo: 'x' } }).find('[role="alert"]').exists()).toBe(false);
    });
});
