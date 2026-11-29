<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * ¿El dominio de un correo tiene servidor para recibirlo? Se exige un registro MX real: se rechazan los dominios que no
 * existen, los que no publican MX y los que declaran que no aceptan correo («null MX», RFC 7505).
 *
 * Si el DNS del servidor no responde (ni siquiera para un dominio de referencia) no se rechaza a nadie: se registra el
 * fallo y se deja pasar. Se activa con `kikitick.verificar_mx` (desactivado en las pruebas, que no usan red).
 */
class VerificadorDominioCorreo
{
    private const DOMINIO_DE_REFERENCIA = 'gmail.com';

    public function recibeCorreo(string $correo): bool
    {
        $dominio = mb_strtolower((string) substr((string) strrchr($correo, '@'), 1));
        $ascii = $dominio === '' ? false : idn_to_ascii($dominio, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        if ($ascii === false || $ascii === '') {
            return false;
        }

        $clave = 'mx:'.$ascii;
        if (($sabido = Cache::get($clave)) !== null) {
            return (bool) $sabido;
        }

        $destinos = $this->destinosMx($ascii);
        if ($destinos !== []) {
            $recibe = array_filter($destinos, fn (string $d) => $d !== '' && $d !== '.') !== [];
        } elseif ($this->destinosMx(self::DOMINIO_DE_REFERENCIA) !== []) {
            $recibe = false;
        } else {
            Log::warning('No se pudo consultar el DNS: se acepta el correo sin verificar su dominio.', ['dominio' => $ascii]);

            return true;
        }

        Cache::put($clave, $recibe ? 1 : 0, now()->addHour());

        return $recibe;
    }

    /** @return list<string> destinos de los registros MX; vacío si no hay ninguno o la consulta falla */
    protected function destinosMx(string $dominio): array
    {
        // El punto final evita que el servidor complete el nombre con sus dominios de búsqueda.
        $registros = @dns_get_record($dominio.'.', DNS_MX);

        return $registros === false ? [] : array_values(array_map(fn (array $r) => (string) ($r['target'] ?? ''), $registros));
    }
}
