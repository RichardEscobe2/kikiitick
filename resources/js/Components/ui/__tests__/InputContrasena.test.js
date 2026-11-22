import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import InputContrasena from '../InputContrasena.vue';

describe('InputContrasena', () => {
    it('empieza oculto y el botón alterna el tipo con aria-label y aria-pressed', async () => {
        const w = mount(InputContrasena);
        const boton = w.find('button');
        expect(w.find('input').attributes('type')).toBe('password');
        expect(boton.attributes('aria-label')).toBe('Mostrar contraseña');
        expect(boton.attributes('aria-pressed')).toBe('false');

        await boton.trigger('click');
        expect(w.find('input').attributes('type')).toBe('text');
        expect(boton.attributes('aria-label')).toBe('Ocultar contraseña');
        expect(boton.attributes('aria-pressed')).toBe('true');
    });

    it('el botón es type=button, alcanzable con Tab y no envía el formulario', () => {
        const w = mount({ components: { InputContrasena }, template: '<form @submit.prevent="$emit(\'enviado\')"><InputContrasena /></form>' });
        const boton = w.find('button');
        expect(boton.attributes('type')).toBe('button');
        expect(boton.attributes('tabindex')).toBeUndefined();
        boton.trigger('click');
        expect(w.emitted('enviado')).toBeUndefined();
    });

    it('v-model: refleja y emite el valor sin alterarlo al revelar', async () => {
        const w = mount(InputContrasena, { props: { modelValue: 'Secreta#1', 'onUpdate:modelValue': (v) => w.setProps({ modelValue: v }) } });
        expect(w.find('input').element.value).toBe('Secreta#1');
        await w.find('button').trigger('click');
        expect(w.find('input').element.value).toBe('Secreta#1');
        await w.find('input').setValue('Otra#2');
        expect(w.props('modelValue')).toBe('Otra#2');
    });

    it('pasa al input los atributos de FormField (id, autocomplete, aria-*) y respeta su clase', () => {
        const w = mount(InputContrasena, { attrs: { id: 'campo-x', autocomplete: 'new-password', 'aria-invalid': 'true', 'aria-describedby': 'campo-x-error', required: true } });
        const input = w.find('input');
        expect(input.attributes()).toMatchObject({ id: 'campo-x', autocomplete: 'new-password', 'aria-invalid': 'true', 'aria-describedby': 'campo-x-error' });
        expect(input.classes()).toContain('field');
        expect(input.classes()).toContain('pr-12');
        expect(w.find('div').attributes('id')).toBeUndefined();
    });

    it('dos instancias son independientes', async () => {
        const w = mount({ components: { InputContrasena }, template: '<div><InputContrasena /><InputContrasena /></div>' });
        await w.findAll('button')[0].trigger('click');
        expect(w.findAll('input').map((i) => i.attributes('type'))).toEqual(['text', 'password']);
    });
});
