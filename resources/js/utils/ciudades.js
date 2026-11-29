/**
 * Coordenadas aproximadas (centro urbano) para sugerir la ciudad con eventos más cercana sin enviar la posición a nadie.
 * Una sede cuya ciudad no esté aquí sigue apareciendo en la lista; solo no participa en la detección por GPS.
 */
const COORDENADAS = {
    'ciudad de mexico': [19.4326, -99.1332], texcoco: [19.5113, -98.8827], nezahualcoyotl: [19.4006, -99.0148], toluca: [19.2826, -99.6557],
    ecatepec: [19.6018, -99.0507], naucalpan: [19.4785, -99.2396], tlalnepantla: [19.54, -99.1951], chalco: [19.2647, -98.8975],
    chimalhuacan: [19.4217, -98.9503], 'cuautitlan izcalli': [19.6469, -99.2112], metepec: [19.2515, -99.6047], pachuca: [20.1011, -98.7591],
    puebla: [19.0414, -98.2063], queretaro: [20.5888, -100.3899], cuernavaca: [18.9242, -99.2216], tlaxcala: [19.3139, -98.2404],
    guadalajara: [20.6597, -103.3496], zapopan: [20.7214, -103.3918], monterrey: [25.6866, -100.3161], leon: [21.125, -101.686],
    guanajuato: [21.019, -101.2574], merida: [20.9674, -89.5926], cancun: [21.1619, -86.8515], tijuana: [32.5149, -117.0382],
    mexicali: [32.6245, -115.4523], 'san luis potosi': [22.1565, -100.9855], aguascalientes: [21.8853, -102.2916], morelia: [19.706, -101.195],
    veracruz: [19.1738, -96.1342], xalapa: [19.5438, -96.9102], oaxaca: [17.0732, -96.7266], villahermosa: [17.9892, -92.9475],
    'tuxtla gutierrez': [16.7516, -93.1029], chihuahua: [28.632, -106.0691], 'ciudad juarez': [31.6904, -106.4245], hermosillo: [29.0729, -110.9559],
    culiacan: [24.8091, -107.394], mazatlan: [23.2494, -106.4111], saltillo: [25.4383, -100.9737], torreon: [25.5428, -103.4068],
    durango: [24.0277, -104.6532], zacatecas: [22.7709, -102.5832], acapulco: [16.8531, -99.8237], chilpancingo: [17.5515, -99.5006],
    tampico: [22.2331, -97.8611], reynosa: [26.0508, -98.2979], 'ciudad victoria': [23.7369, -99.1411], 'la paz': [24.1426, -110.3128],
    tepic: [21.5042, -104.8945], colima: [19.2433, -103.725], campeche: [19.8301, -90.5349], chetumal: [18.5001, -88.2961],
};
const ALIAS = { cdmx: 'ciudad de mexico', 'mexico city': 'ciudad de mexico', 'ciudad nezahualcoyotl': 'nezahualcoyotl', neza: 'nezahualcoyotl', 'ecatepec de morelos': 'ecatepec' };

/** Distancia máxima para considerar que una sede está «cerca». */
export const RADIO_CERCANIA_KM = 100;

export function coordenadasDe(ciudad) {
    const clave = String(ciudad ?? '').split(',')[0].normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim();

    return COORDENADAS[ALIAS[clave] ?? clave] ?? null;
}

/** Fórmula del haversine. */
export function distanciaKm([lat1, lon1], [lat2, lon2]) {
    const rad = (g) => (g * Math.PI) / 180;
    const a = Math.sin(rad(lat2 - lat1) / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(rad(lon2 - lon1) / 2) ** 2;

    return 2 * 6371 * Math.asin(Math.sqrt(a));
}

/** De las ciudades dadas, la de coordenadas conocidas más próxima a `posicion` ([lat, lon]); null si ninguna se conoce. */
export function ciudadMasCercana(posicion, ciudades) {
    return ciudades
        .map((ciudad) => ({ ciudad, coords: coordenadasDe(ciudad) }))
        .filter((c) => c.coords)
        .map((c) => ({ ciudad: c.ciudad, km: distanciaKm(posicion, c.coords) }))
        .sort((a, b) => a.km - b.km)[0] ?? null;
}
