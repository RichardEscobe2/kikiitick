import { beforeEach, describe, expect, it } from 'vitest';
import { armarPayload, nuevoRecinto, useSolicitudWizard, validarDatos, validarRecinto, MAX_RECINTOS } from '../useSolicitudWizard';
import { generarPlano } from '../../utils/plano';

const FISCALES = { razon_social: 'Eventos SA', rfc: 'EVE010101AB1', regimen_fiscal: '601', domicilio_fiscal: 'Calle 1', codigo_postal_fiscal: '06000', representante_legal: 'Ana López', telefono_contacto: '5512345678', correo_facturacion: 'f@e.com', descripcion: '' };
const recinto = (extra = {}) => ({ ...nuevoRecinto(), nombre: 'Arena Norte', ubicacion: 'CDMX', capacidad_declarada: 100, plano: generarPlano({ tipo: 'frontal', filas: 5, asientosPorFila: 10 }), ...extra });

describe('validarDatos', () => {
    it('acepta datos completos', () => expect(validarDatos(FISCALES)).toEqual({}));
    it('señala cada campo con su propio mensaje', () => {
        const e = validarDatos({ ...FISCALES, rfc: 'abc', codigo_postal_fiscal: '123', telefono_contacto: '55', correo_facturacion: 'x', representante_legal: 'Ana 2', razon_social: ' ' });
        expect(Object.keys(e).sort()).toEqual(['codigo_postal_fiscal', 'correo_facturacion', 'razon_social', 'representante_legal', 'rfc', 'telefono_contacto']);
        expect(e.telefono_contacto).toBe('El teléfono debe tener exactamente 10 dígitos.');
    });
    it('un organizador que amplía no repite fiscales', () => expect(validarDatos({}, { exigirFiscales: false })).toEqual({}));
});

describe('validarRecinto', () => {
    it('un recinto con plano y aforo suficiente es válido', () => expect(validarRecinto(recinto())).toEqual({}));
    it('el plano no puede superar el aforo declarado ni faltar', () => {
        expect(validarRecinto(recinto({ capacidad_declarada: 20 })).plano).toMatch(/supera el aforo máximo/);
        expect(validarRecinto(recinto({ plano: null })).plano).toBe('Genera el plano del recinto.');
    });
    it('nombre sin números y aforo entero', () => {
        const e = validarRecinto(recinto({ nombre: 'Arena 2', capacidad_declarada: 0 }));
        expect(e.nombre).toMatch(/Solo letras/);
        expect(e.capacidad_declarada).toMatch(/entre 1 y 100,000/);
    });
});

describe('armarPayload y estado', () => {
    beforeEach(() => useSolicitudWizard().reiniciar());

    it('arma el JSON con el plano exacto de cada recinto', () => {
        const p = armarPayload(FISCALES, [recinto()]);
        expect(p.rfc).toBe('EVE010101AB1');
        expect(p.recintos[0]).toMatchObject({ nombre: 'Arena Norte', capacidad_declarada: 100, tipo_escenario: 'frontal', filas: 6, columnas: 10 });
        expect(p.recintos[0].layout_json).toHaveLength(60);
    });
    it('envía la ciudad del recinto (o null si se deja vacía)', () => {
        expect(armarPayload(FISCALES, [{ ...recinto(), ciudad: ' Texcoco ' }]).recintos[0].ciudad).toBe('Texcoco');
        expect(armarPayload(FISCALES, [{ ...recinto(), ciudad: '' }]).recintos[0].ciudad).toBeNull();
    });
    it('sin fiscales (organizador que amplía) solo envía recintos', () => expect(Object.keys(armarPayload(FISCALES, [recinto()], { incluirFiscales: false }))).toEqual(['recintos']));
    it('tope de 10 recintos, aforo total y borrador sin archivos', () => {
        const w = useSolicitudWizard();
        for (let i = 0; i < 12; i++) w.agregarRecinto();
        expect(w.estado.recintos).toHaveLength(MAX_RECINTOS);
        w.estado.recintos.forEach((r) => { r.plano = generarPlano({ tipo: 'frontal', filas: 10, asientosPorFila: 20 }); });
        expect(w.totalAforo.value).toBe(10 * 10 * 20);
        w.archivos.constancia_fiscal = new File(['x'], 'c.pdf');
        w.guardar();
        expect(sessionStorage.getItem('kikiitick_solicitud_borrador')).not.toContain('c.pdf');
        w.quitarRecinto(w.estado.recintos[0].uid);
        expect(w.estado.recintos).toHaveLength(9);
    });
});
