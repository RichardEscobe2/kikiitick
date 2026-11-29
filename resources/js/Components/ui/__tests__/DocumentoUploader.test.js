import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import DocumentoUploader from '../DocumentoUploader.vue';
import { validarArchivo } from '../../../utils/documentos';

const archivo = (nombre, tipo = 'application/pdf', bytes = 1000) => {
    const f = new File(['x'], nombre, { type: tipo });
    Object.defineProperty(f, 'size', { value: bytes });

    return f;
};

describe('validarArchivo (mismas reglas que el backend: PDF/JPG/PNG ≤ 10 MB)', () => {
    it('acepta pdf, jpg, jpeg y png en cualquier capitalización', () => {
        for (const n of ['a.pdf', 'b.JPG', 'c.jpeg', 'D.PNG']) expect(validarArchivo(archivo(n))).toBeNull();
    });

    it('rechaza otros formatos y archivos vacíos', () => {
        expect(validarArchivo(archivo('virus.exe'))).toMatch(/PDF, JPG o PNG/);
        expect(validarArchivo(archivo('doc.docx'))).toMatch(/PDF, JPG o PNG/);
        expect(validarArchivo(archivo('sin-extension'))).toMatch(/PDF, JPG o PNG/);
        expect(validarArchivo(archivo('a.pdf', 'application/pdf', 0))).toMatch(/vacío/i);
    });

    it('el límite es 10 MB inclusive', () => {
        expect(validarArchivo(archivo('a.pdf', 'application/pdf', 10 * 1024 * 1024))).toBeNull();
        expect(validarArchivo(archivo('a.pdf', 'application/pdf', 10 * 1024 * 1024 + 1))).toMatch(/10 MB/);
        expect(validarArchivo(archivo('a.pdf', 'application/pdf', 3 * 1024 * 1024), { maxMb: 2 })).toMatch(/2 MB/);
    });
});

describe('DocumentoUploader', () => {
    const montar = (props = {}) => mount(DocumentoUploader, { props: { etiqueta: 'Constancia de situación fiscal', ...props } });
    const elegir = async (w, f) => {
        const input = w.find('input[type="file"]');
        Object.defineProperty(input.element, 'files', { value: [f], configurable: true });
        await input.trigger('change');
    };

    it('tiene un campo de archivo asociado a su etiqueta y explica los formatos', () => {
        const w = montar({ descripcion: 'Actualizada, no mayor a 3 meses' });
        const input = w.find('input[type="file"]');
        expect(w.find(`label[for="${input.attributes('id')}"]`).exists()).toBe(true);
        expect(w.text()).toContain('Constancia de situación fiscal');
        expect(w.text()).toContain('PDF, JPG o PNG');
        expect(w.text()).toContain('10 MB');
        expect(input.attributes('accept')).toBe('.pdf,.jpg,.jpeg,.png');
    });

    it('un archivo válido se emite y se muestra con su nombre y tamaño', async () => {
        const w = montar();
        const f = archivo('csf.pdf', 'application/pdf', 1800000);
        await elegir(w, f);
        expect(w.emitted('update:modelValue')[0]).toEqual([f]);
        await w.setProps({ modelValue: f });
        expect(w.text()).toContain('csf.pdf');
        expect(w.text()).toContain('1.7 MB');
    });

    it('un archivo inválido no se emite: muestra el motivo como alerta y avisa por error', async () => {
        const w = montar();
        await elegir(w, archivo('malware.exe'));
        expect(w.emitted('update:modelValue')).toBeUndefined();
        expect(w.find('[role="alert"]').text()).toMatch(/PDF, JPG o PNG/);
        expect(w.emitted('error')[0][0]).toMatch(/PDF, JPG o PNG/);
        expect(w.find('input').attributes('aria-invalid')).toBe('true');
    });

    it('arrastrar y soltar valida igual que elegir', async () => {
        const w = montar();
        const zona = w.find('[data-testid="zona"]');
        const f = archivo('ine.png', 'image/png', 2000);
        await zona.trigger('drop', { dataTransfer: { files: [f] } });
        expect(w.emitted('update:modelValue')[0]).toEqual([f]);
        await zona.trigger('drop', { dataTransfer: { files: [archivo('x.zip')] } });
        expect(w.find('[role="alert"]').exists()).toBe(true);
    });

    it('quitar el archivo emite null y vuelve a la zona de carga', async () => {
        const f = archivo('csf.pdf');
        const w = montar({ modelValue: f });
        await w.find('[data-testid="quitar"]').trigger('click');
        expect(w.emitted('update:modelValue')[0]).toEqual([null]);
    });

    it('muestra el documento ya guardado, si está verificado y permite reemplazarlo', () => {
        const w = montar({ existente: { nombre_original: 'CSF_2024.pdf', tamano_bytes: 1800000, verificado_at: '2026-11-14T10:00:00Z' } });
        expect(w.text()).toContain('CSF_2024.pdf');
        expect(w.text()).toContain('Verificado');
        expect(w.text()).toMatch(/reemplazar/i);
    });

    it('un documento guardado sin verificar lo dice (no se asume validez)', () => {
        const w = montar({ existente: { nombre_original: 'a.pdf', tamano_bytes: 10, verificado_at: null } });
        expect(w.text()).toContain('Pendiente de verificación');
        expect(w.text()).not.toContain('Verificado');
    });

    it('un error del servidor se muestra aunque el archivo sea válido', () => {
        const w = montar({ error: 'El archivo no puede pesar más de 5 MB.' });
        expect(w.find('[role="alert"]').text()).toContain('5 MB');
    });

    it('deshabilitado no permite elegir ni quitar', () => {
        const w = montar({ deshabilitado: true, modelValue: archivo('a.pdf') });
        expect(w.find('input[type="file"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-testid="quitar"]').attributes('disabled')).toBeDefined();
    });

    it('al rechazar un archivo lo nombra con su tamaño y deja elegirlo de nuevo', async () => {
        const w = montar();
        await elegir(w, archivo('escaneo.pdf', 'application/pdf', 11 * 1024 * 1024));
        expect(w.find('[role="alert"]').text()).toBe('«escaneo.pdf» (11.0 MB): El archivo no puede pesar más de 10 MB.');
        expect(w.find('input[type="file"]').element.value).toBe('');
    });

    it.each([
        ['', 0, 'Listo para enviar'], ['pendiente', 0, 'En espera'], ['subiendo', 40, 'Subiendo… 40 %'],
        ['subiendo', 100, 'Guardando…'], ['error', 0, 'No se subió'],
    ])('muestra el estado «%s» del archivo elegido', (estado, progreso, texto) => {
        const w = montar({ modelValue: archivo('csf.pdf'), estado, progreso });
        expect(w.find('[data-testid="estado-archivo"]').text()).toBe(texto);
        expect(w.find('[role="progressbar"]').exists()).toBe(estado === 'subiendo');
    });
});
